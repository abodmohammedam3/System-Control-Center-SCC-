<?php

namespace App\Modules\Devices\Services;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Devices\Models\Device;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use Illuminate\Support\Carbon;

/**
 * حدود الأجهزة وقرار صلاحية الترخيص لنقاط /devices/* (خطة التنفيذ §4.11،
 * مواصفات البناء §5/§7.3، FR-LIC-008).
 *
 * قرار الصلاحية (SCC-ADR-022):
 * - ترخيص غير موجود أو draft (لم يُصرف) → المسموح بدون حد max_devices —
 *   الحد مشتق من الترخيص حصراً وبوابة التشغيل بلا ترخيص صادر هي بوابة
 *   التفعيل نفسها (نفس سلوك Handshake/Heartbeat على pending_activation).
 * - ترخيص صادر بحالة suspended/expired/revoked → LICENSE_EXPIRED (403) —
   الأجهزة جزء من التشغيل، والتشغيل بترخيص معلّق/منتهٍ/مبطول مرفوض خادمياً.
 * - active/grace مع تجاوز نهاية السماح زمنياً → expired حتى لو لم يمر
   المقيّم اليومي بعد (حارس زمني يلغي فجوة الجدولة اليومية §11).
 *
 * إنفاذ الحد: عدد الأجهزة active على التثبيت فقط هو المقيس؛ إعادة تسجيل
 * جهاز unregistered تحتل مقعداً من جديد فتخضع للحد، وإعادة إرسال بيانات
 * جهاز active لا تغيّر العدد فلا تفحص. الحد null/مفقود = بلا حد.
 */
final class DeviceLimitsService
{
    /** حالات الترخيص الصادرة غير القابلة للتشغيل (ADR-022). */
    private const NON_OPERATIONAL_STATUSES = ['suspended', 'expired', 'revoked'];

    /** الترخيص الأخير غير المحذوف للتثبيت بأي حالة (لقراءة الحد وللقرار). */
    public function currentLicense(Installation $installation): ?License
    {
        /** @var License|null */
        return License::query()
            ->where('installation_id', (string) $installation->getKey())
            ->orderByDesc('version')
            ->first();
    }

    /**
     * حارس صلاحية الترخيص لنقاط الأجهزة — يعيد الترخيص الفعّال أو null
     * إن لم يوجد ترخيص مصروف فعّال (بلا حد)، ويرمي LICENSE_EXPIRED لترخيص
     * صادر غير قابل للتشغيل. القرار من الحالة المخزنة + حارس زمني للسماح.
     *
     * @throws ConnectorException LICENSE_EXPIRED عند ترخيص صادر غير فعّال
     */
    public function assertOperationalLicense(Installation $installation): ?License
    {
        $license = $this->currentLicense($installation);

        if ($license === null || $license->status === 'draft') {
            return null; // بلا ترخيص صادر — مسار ما قبل الترخيص (بلا حد)
        }

        if (in_array($license->status, self::NON_OPERATIONAL_STATUSES, true)) {
            throw new ConnectorException(
                ConnectorError::LicenseExpired,
                'الترخيص غير فعّال للحالة "'.$license->status.'" — عمليات الأجهزة مرفوضة.',
                ['license_status' => $license->status],
            );
        }

        // active/grace — الحارس الزمني: تجاوز نهاية السماح = منتهٍ حتى قبل المقيّم اليومي
        if (Carbon::now()->gt($license->graceEndsAt())) {
            throw new ConnectorException(
                ConnectorError::LicenseExpired,
                'الترخيص تجاوز نهايته وفترة السماح — عمليات الأجهزة مرفوضة.',
                ['license_status' => 'expired'],
            );
        }

        return $license;
    }

    /** حد max_devices من limits JSON — null = بلا حد (§5 جدول licenses). */
    public function maxDevices(?License $license): ?int
    {
        if ($license === null) {
            return null;
        }

        $maxDevices = $license->limits['max_devices'] ?? null;

        return is_int($maxDevices) && $maxDevices > 0 ? $maxDevices : null;
    }

    /** عدد الأجهزة active الحالية على التثبيت — المقيس الوحيد للحد. */
    public function activeDevicesCount(string $installationId): int
    {
        return Device::query()
            ->where('installation_id', $installationId)
            ->where('status', 'active')
            ->count();
    }

    /**
     * إنفاذ الحد خادمياً عند تسجيل جهاز سيحتل مقعداً (جديد أو unregistered
     * يعود) — FR-LIC-008: التطبيق في الخادم لا في الواجهة.
     *
     * @throws ConnectorException DEVICE_LIMIT_REACHED عند تجاوز الحد
     */
    public function assertCapacity(Installation $installation, ?License $license): void
    {
        $maxDevices = $this->maxDevices($license);

        if ($maxDevices === null) {
            return;
        }

        $activeCount = $this->activeDevicesCount((string) $installation->getKey());

        if ($activeCount >= $maxDevices) {
            throw new ConnectorException(
                ConnectorError::DeviceLimitReached,
                'تجاوز حد الأجهزة المسموح ('.$maxDevices.') لهذا التثبيت.',
                ['max_devices' => $maxDevices, 'active_devices' => $activeCount],
            );
        }
    }
}
