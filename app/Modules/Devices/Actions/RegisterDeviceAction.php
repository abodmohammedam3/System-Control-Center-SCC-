<?php

namespace App\Modules\Devices\Actions;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Services\DeviceLimitsService;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use Illuminate\Support\Facades\DB;

/**
 * تسجيل جهاز — POST /devices/register (خطة التنفيذ §4.11، مواصفات البناء §6.3/§7.3):
 * - جهاز جديد → فحص الحد خادمياً (FR-LIC-008) ثم إنشاء بحالة active.
 * - جهاز active → تحديث بيانات التعريف وlast_seen فقط (لا فحص حد — المقعد مشغول أصلاً).
 * - جهاز unregistered → فحص الحد ثم إعادة التسجيل (unregistered → active §6.3).
 * - جهاز blocked → DEVICE_BLOCKED: الجهاز المحظور لا يعيد تسجيل نفسه تلقائياً
 *   (§4.11) — والمحاولة تُسجّل في Audit كسجل عمليات مرفوض.
 * - ترخيص صادر غير فعّال → LICENSE_EXPIRED قبل أي كتابة (ADR-022).
 * إلغاء التسجيل لاحقاً لا يمسح بيانات الجهاز — first_seen_at لا يتغير أبداً.
 */
final class RegisterDeviceAction
{
    public function __construct(private readonly DeviceLimitsService $limits) {}

    /**
     * @param  array{device_uid: string, type: string, os_name?: string|null, os_version?: string|null, app_version?: string|null, app_user_ref?: string|null}  $payload
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function __invoke(Installation $installation, string $keyId, array $payload, ?string $ip): array
    {
        $license = $this->limits->assertOperationalLicense($installation);

        $device = Device::query()
            ->where('installation_id', (string) $installation->getKey())
            ->where('device_uid', $payload['device_uid'])
            ->first();

        // الجهاز المحظور يُرفض قبل أي فحص حد — لا إعادة تسجيل ذاتية (§6.3)
        if ($device !== null && $device->status === 'blocked') {
            AuditLogger::logConnector('devices.register_denied', Device::class, (string) $device->getKey(), null, null, [
                'installation_uid' => $installation->uid,
                'device_uid' => $device->device_uid,
                'key_id' => $keyId,
                'reason' => 'device_blocked',
            ]);

            throw new ConnectorException(
                ConnectorError::DeviceBlocked,
                'الجهاز محظور إدارياً — لا يمكن إعادة تسجيله تلقائياً.',
                ['device_uid' => $device->device_uid, 'blocked_at' => $device->blocked_at?->utc()->toIso8601String()],
            );
        }

        // فحص الحد قبل أي كتابة — فقط لجهاز سيحتل مقعداً جديداً أو يستعيد مقعده
        if ($device === null || $device->status === 'unregistered') {
            $this->limits->assertCapacity($installation, $license);
        }

        $attributes = [
            'type' => $payload['type'],
            'os_name' => $payload['os_name'] ?? null,
            'os_version' => $payload['os_version'] ?? null,
            'app_version' => $payload['app_version'] ?? null,
            'app_user_ref' => $payload['app_user_ref'] ?? null,
            'last_seen_at' => now(),
        ];

        $wasActive = false;

        $device = DB::transaction(function () use ($installation, $payload, $device, $attributes, &$wasActive): Device {
            if ($device === null) {
                // forceFill حصراً: الحالة والأطوار الزمنية محسوبة خادمياً لا من العميل
                /** @var Device $created */
                $created = $installation->devices()->make()
                    ->forceFill($attributes + [
                        'device_uid' => $payload['device_uid'],
                        'status' => 'active',
                        'first_seen_at' => now(),
                    ]);
                $created->save();

                AuditLogger::logConnector('devices.registered', Device::class, (string) $created->getKey(), null, [
                    'device_uid' => $created->device_uid,
                    'type' => $created->type,
                    'status' => $created->status,
                ], [
                    'installation_uid' => $installation->uid,
                    'registration' => 'new',
                ]);

                return $created;
            }

            $wasActive = $device->status === 'active';
            $oldStatus = $device->status;

            $device->forceFill($attributes);

            if (! $wasActive) {
                // unregistered → active — الانتقال الوحيد المدرج من unregistered (§6.3)
                if (! $device->canTransitionTo('active')) {
                    throw new ConnectorException(ConnectorError::DeviceBlocked, 'انتقال حالة الجهاز غير مسموح.');
                }

                $device->status = 'active';
            }

            $device->save();

            AuditLogger::logConnector('devices.registered', Device::class, (string) $device->getKey(), [
                'status' => $oldStatus,
            ], [
                'device_uid' => $device->device_uid,
                'type' => $device->type,
                'status' => $device->status,
            ], [
                'installation_uid' => $installation->uid,
                'registration' => $wasActive ? 'refresh' : 're_registration',
            ]);

            return $device;
        });

        return [
            'device' => [
                'device_uid' => $device->device_uid,
                'type' => $device->type,
                'status' => $device->status,
                'first_seen_at' => $device->first_seen_at->clone()->utc()->toIso8601String(),
                'last_seen_at' => $device->last_seen_at->clone()->utc()->toIso8601String(),
                'registration' => $wasActive ? 'refresh' : ($device->wasRecentlyCreated ? 'new' : 're_registration'),
            ],
            'limits' => $this->limitsSection($installation, $license),
        ];
    }

    /**
     * قسم الحدود في الاستجابة — شفافية للـ Connector عن السعة المتبقية.
     *
     * @return array{max_devices: int|null, active_devices: int}
     */
    private function limitsSection(Installation $installation, ?License $license): array
    {
        return [
            'max_devices' => $this->limits->maxDevices($license),
            'active_devices' => $this->limits->activeDevicesCount((string) $installation->getKey()),
        ];
    }
}
