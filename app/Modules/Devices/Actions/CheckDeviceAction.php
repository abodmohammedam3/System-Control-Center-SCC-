<?php

namespace App\Modules\Devices\Actions;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Services\DeviceLimitsService;
use App\Modules\Installations\Models\Installation;

/**
 * فحص خادمي لجهاز قبل السماح بالاستخدام — POST /devices/check
 * (خطة التنفيذ §4.11 «فحص الجهاز قبل العمليات المحمية»، §8-M7، مواصفات البناء §7.3):
 * - غير موجود أو unregistered → NOT_FOUND (الجهاز غير مسجل — الفحص لا يسجل تلقائياً).
 * - blocked → DEVICE_BLOCKED والمحاولة تُسجّل في Audit (سجل عمليات مرفوضة).
 * - active → تحديث last_seen_at فقط (أخف أثر كتابة — بلا مساس بالتعريف) وإرجاع الحالة.
 * - ترخيص صادر غير فعّال → LICENSE_EXPIRED قبل أي قرار (ADR-022).
 * الفحص قراءة قرار خالصة للحالة — لا إنشاء ولا انتقالات حالة.
 */
final class CheckDeviceAction
{
    public function __construct(private readonly DeviceLimitsService $limits) {}

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function __invoke(Installation $installation, string $deviceUid, string $keyId): array
    {
        $this->limits->assertOperationalLicense($installation);

        /** @var Device|null $device */
        $device = Device::query()
            ->where('installation_id', (string) $installation->getKey())
            ->where('device_uid', $deviceUid)
            ->first();

        if ($device === null || $device->status === 'unregistered') {
            // فرق الإجابات غير مطلوب أمنياً هنا — القناة مصادقة بالكامل؛
            // NOT_FOUND موحدة للحالتين (المسجل سابقاً والمجهد) بلا تفاصيل داخلية
            throw new ConnectorException(
                ConnectorError::NotFound,
                'الجهاز غير مسجل لهذا التثبيت — سجلّه عبر /devices/register قبل الفحص.',
            );
        }

        if ($device->status === 'blocked') {
            AuditLogger::logConnector('devices.check_denied', Device::class, (string) $device->getKey(), null, null, [
                'installation_uid' => $installation->uid,
                'device_uid' => $device->device_uid,
                'key_id' => $keyId,
                'reason' => 'device_blocked',
            ]);

            throw new ConnectorException(
                ConnectorError::DeviceBlocked,
                'الجهاز محظور إدارياً — الاستخدام مرفوض خادمياً.',
                ['device_uid' => $device->device_uid, 'blocked_at' => $device->blocked_at?->utc()->toIso8601String()],
            );
        }

        $device->forceFill(['last_seen_at' => now()])->save();

        return [
            'device' => [
                'device_uid' => $device->device_uid,
                'type' => $device->type,
                'status' => $device->status,
                'last_seen_at' => $device->last_seen_at->clone()->utc()->toIso8601String(),
            ],
        ];
    }
}
