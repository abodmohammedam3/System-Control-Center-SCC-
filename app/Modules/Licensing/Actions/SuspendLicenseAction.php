<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Licensing\Services\LicenseSigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعليق الترخيص (خطة التنفيذ §M4، §7: active ↔ suspended):
 * - يسمح فقط من active أو grace — التعليق يجمّد التشغيل حتى الاستئناف
 *   أو انتهاء الفترة (محسوب في LicenseVerifier).
 * - السبب إلزامي (خطة التنفيذ §7: «سبب التعليق مطلوب» لكل انتقال).
 * - إعادة التوقيع بحالة suspended — الرمز المحدّث يمنع التشغيل عند أول اتصال
 *   (التعليق الفوري على نظام منقطع لا يُدّعى — قيد موثق §4.5).
 * - رفض الانتقال غير المسجل يُسجل خارج المعاملة ليبقى الأثر.
 */
final class SuspendLicenseAction
{
    public function __invoke(?User $actor, License $license, string $reason): License
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => __('licensing.reason_required'),
            ]);
        }

        $old = $license->status;

        if (! in_array('suspended', License::TRANSITIONS[$old], true)) {
            $this->logRejection($actor, $license, $old, 'invalid_transition');

            throw ValidationException::withMessages([
                'status' => __('licensing.invalid_transition', [
                    'from' => __('licensing.status_'.$old),
                    'to' => __('licensing.status_suspended'),
                ]),
            ]);
        }

        return DB::transaction(function () use ($actor, $license, $reason, $old): License {
            $license->forceFill([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspend_reason' => $reason,
                'version' => $license->version + 1,
            ])->save();

            LicenseSigner::sign($license);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'suspended',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'from' => $old,
                    'reason' => $reason,
                    'version' => $license->version,
                    'kid' => $license->last_issued_token_kid,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.status_changed', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'status' => 'suspended',
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $license;
        });
    }

    private function logRejection(?User $actor, License $license, string $old, string $reason): void
    {
        AuditLogger::log('licenses.status_rejected', License::class, (string) $license->id, [
            'status' => $old,
        ], [
            'attempted' => 'suspended',
        ], [
            'reason' => $reason,
        ], request()?->ip(), request()?->userAgent(), null, $actor);

        LicenseEvent::query()->create([
            'license_id' => $license->id,
            'type' => 'status_rejected',
            'actor_id' => $actor?->id,
            'actor_type' => $actor instanceof User ? 'user' : 'system',
            'payload' => ['from' => $old, 'attempted' => 'suspended', 'reason' => $reason],
            'occurred_at' => now(),
        ]);
    }
}
