<?php

namespace App\Modules\Devices\Actions;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Devices\Models\Device;
use App\Modules\Installations\Models\Installation;
use Illuminate\Support\Facades\DB;

/**
 * إلغاء تسجيل جهاز من قناة Connector — POST /devices/unregister
 * (خطة التنفيذ §4.11/§8-M7، مواصفات البناء §6.3/§7.3):
 * - active → unregistered: الانتقال المدرج (§6.3) — لا مسح لأي بيانات جهاز
 *   عن بُعد (§4.11 إلغاء التسجيل لا يمسح بيانات الجهاز).
 * - unregistered أصلاً → نجاح idempotent بلا انتقال ولا ازدواج Audit
 *   (نفس مبدأ M6 في تقرير نتائج الأوامر — إعادة الإرسال لا تفشل).
 * - blocked → DEVICE_BLOCKED: إلغاء تسجيل جهاز محظور من القناة مرفوض —
 *   فك الحظر إداري بصلاحية خاصة حصراً (§6.3)؛ المحاولة تُسجّل في Audit.
 * - غير موجود → NOT_FOUND.
 * لا يحتاج فحص ترخيص/حد: العملية تُخفّض الموارد ولا تمنح صلاحيات جديدة.
 */
final class UnregisterDeviceAction
{
    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function __invoke(Installation $installation, string $deviceUid, string $keyId): array
    {
        /** @var Device|null $device */
        $device = Device::query()
            ->where('installation_id', (string) $installation->getKey())
            ->where('device_uid', $deviceUid)
            ->first();

        if ($device === null) {
            throw new ConnectorException(ConnectorError::NotFound, 'الجهاز غير مسجل لهذا التثبيت.');
        }

        if ($device->status === 'blocked') {
            AuditLogger::logConnector('devices.unregister_denied', Device::class, (string) $device->getKey(), null, null, [
                'installation_uid' => $installation->uid,
                'device_uid' => $device->device_uid,
                'key_id' => $keyId,
                'reason' => 'device_blocked',
            ]);

            throw new ConnectorException(
                ConnectorError::DeviceBlocked,
                'الجهاز محظور إدارياً — إلغاء تسجيله من القناة مرفوض؛ فك الحظر إداري.',
                ['device_uid' => $device->device_uid],
            );
        }

        if ($device->status === 'unregistered') {
            // إعادة إرسال — idempotent: نفس الحالة بلا انتقال ولا ازدواج سجل
            return [
                'device' => [
                    'device_uid' => $device->device_uid,
                    'status' => $device->status,
                    'last_seen_at' => $device->last_seen_at->clone()->utc()->toIso8601String(),
                ],
                'unregistered' => false,
            ];
        }

        $device = DB::transaction(function () use ($installation, $device, $keyId): Device {
            // حارس صفّي: انتقال متزامن (حظر إداري أثناء الطلب) يُكتشف قبل الحفظ
            $fresh = Device::query()->findOrFail($device->getKey());

            if (! $fresh->canTransitionTo('unregistered')) {
                throw new ConnectorException(
                    ConnectorError::DeviceBlocked,
                    'حالة الجهاز تغيّرت — انتقال الإلغاء غير مسموح الآن.',
                    ['device_status' => $fresh->status],
                );
            }

            $fresh->forceFill(['status' => 'unregistered'])->save();

            AuditLogger::logConnector('devices.unregistered', Device::class, (string) $fresh->getKey(), [
                'status' => 'active',
            ], [
                'status' => 'unregistered',
            ], [
                'installation_uid' => $installation->uid,
                'device_uid' => $fresh->device_uid,
                'key_id' => $keyId,
                'source' => 'connector',
            ]);

            return $fresh;
        });

        return [
            'device' => [
                'device_uid' => $device->device_uid,
                'status' => $device->status,
                'last_seen_at' => $device->last_seen_at->clone()->utc()->toIso8601String(),
            ],
            'unregistered' => true,
        ];
    }
}
