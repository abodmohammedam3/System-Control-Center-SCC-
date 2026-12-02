<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * انتقال حالة التثبيت عبر آلة الحالة فقط (مواصفات البناء §6.1، خطة التنفيذ §7).
 * السبب إلزامي لكل انتقال. التأثير معزول لكل تثبيت — تعليق واحد لا يلمس غيره.
 * الانتقالات إلى/من expired آلية عبر محرك التراخيص (M4) وتُرفض يدوياً.
 * الأثر الجانبي: تفعيل يضبط activated_at، تعليق يضبط suspended_at والسبب،
 * صيانة تضبط حقول الصيانة مع مهلة اختيارية؛ ومغادرة أي حالة تنظّف حقولها.
 */
final class SetInstallationStatusAction
{
    public function __invoke(User $actor, Installation $installation, string $status, string $reason, ?string $maintenanceUntil = null): Installation
    {
        if (! in_array($status, Installation::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => __('installations.invalid_status'),
            ]);
        }

        // expired تديرها آلياً آلة التراخيص (M4) — لا انتقال يدوي إليها
        if ($status === 'expired') {
            throw ValidationException::withMessages([
                'status' => __('installations.expired_auto_only'),
            ]);
        }

        $old = $installation->status;

        if (! in_array($status, Installation::TRANSITIONS[$old], true)) {
            // انتقال غير مسجل — يرفض ويُسجل كمحاولة
            AuditLogger::log('installations.status_rejected', Installation::class, (string) $installation->id, [
                'status' => $old,
            ], [
                'attempted' => $status,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent());

            throw ValidationException::withMessages([
                'status' => __('installations.invalid_transition', ['from' => $old, 'to' => $status]),
            ]);
        }

        $attributes = ['status' => $status];

        switch ($status) {
            case 'active':
                // أول تفعيل يضبط activated_at دائمًا؛ مغادرة التعليق/الصيانة تنظف حقولها
                if ($installation->activated_at === null) {
                    $attributes['activated_at'] = now();
                }
                $attributes['suspended_at'] = null;
                $attributes['suspend_reason'] = null;
                $attributes['maintenance_started_at'] = null;
                $attributes['maintenance_until'] = null;
                $attributes['maintenance_reason'] = null;
                break;
            case 'suspended':
                $attributes['suspended_at'] = now();
                $attributes['suspend_reason'] = $reason;
                $attributes['maintenance_started_at'] = null;
                $attributes['maintenance_until'] = null;
                $attributes['maintenance_reason'] = null;
                break;
            case 'maintenance':
                $attributes['maintenance_started_at'] = now();
                $attributes['maintenance_reason'] = $reason;
                $attributes['maintenance_until'] = $maintenanceUntil !== null && trim($maintenanceUntil) !== ''
                    ? Carbon::parse($maintenanceUntil)
                    : null;
                $attributes['suspended_at'] = null;
                $attributes['suspend_reason'] = null;
                break;
            case 'archived':
                // الأرشفة نهائية — تنظيف حقول الانتقال المؤقتة
                $attributes['suspended_at'] = null;
                $attributes['suspend_reason'] = null;
                $attributes['maintenance_started_at'] = null;
                $attributes['maintenance_until'] = null;
                $attributes['maintenance_reason'] = null;
                break;
        }

        $installation->forceFill($attributes)->save();

        AuditLogger::log('installations.status_changed', Installation::class, (string) $installation->id, [
            'status' => $old,
        ], [
            'status' => $status,
        ], [
            'reason' => $reason,
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $installation;
    }
}
