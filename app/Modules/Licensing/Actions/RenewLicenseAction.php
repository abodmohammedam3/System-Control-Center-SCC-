<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Licensing\Services\LicenseSigner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تجديد الترخيص (خطة التنفيذ §M4: «اختبار التجديد»، §4.5، مواصفات البناء §6.2):
 * - من أي حالة غير نهائية — expired → active بعد التجديد تحديدًا (§7).
 * - الفترة الجديدة تبدأ من نهاية الفترة الحالية (بدون فجوة) ما لم يُمرر بداية صريحة.
 * - التعليق لا يرفعه التجديد: ترخيص suspended يبقى suspended بفترة موسعة —
 *   الاستئناف مسار صريح (ResumeLicenseAction).
 * - يزيد version ويعيد التوقيع بلقطة الميزات الحالية (FR-FEAT-002).
 * - نشر أثر التجديد على التثبيت: تثبيت expired يعود active (§7: expired → active بعد التجديد).
 * - تجديد ترخيص مبطول مرفوض — الإبطال نهائي؛ رفض المحاولة يُسجل خارج المعاملة.
 */
final class RenewLicenseAction
{
    public function __invoke(
        ?User $actor,
        License $license,
        int $durationDays,
        ?Carbon $startsAt = null,
        ?string $reason = null,
    ): License {
        if ($durationDays < 1 || $durationDays > 3650) {
            throw ValidationException::withMessages([
                'duration_days' => __('licensing.duration_out_of_range'),
            ]);
        }

        $old = $license->status;

        if ($old === 'revoked') {
            AuditLogger::log('licenses.status_rejected', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'attempted' => 'renew',
            ], [
                'reason' => 'renewal_of_revoked_license',
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'status_rejected',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => ['from' => $old, 'attempted' => 'renew', 'reason' => 'renewal_of_revoked_license'],
                'occurred_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'status' => __('licensing.renew_revoked'),
            ]);
        }

        return DB::transaction(function () use ($actor, $license, $durationDays, $startsAt, $reason, $old): License {
            $oldEndsAt = $license->ends_at->copy();

            $newStartsAt = $startsAt ?? $oldEndsAt;
            $newEndsAt = $newStartsAt->copy()->addDays($durationDays);

            // بعد التجديد: الترخيص يعود نشطًا ما لم يكن معلقًا — التعليق يبقى قائمًا
            $newStatus = $old === 'suspended' ? 'suspended' : 'active';

            $license->forceFill([
                'status' => $newStatus,
                'starts_at' => $newStartsAt->copy()->utc(),
                'ends_at' => $newEndsAt->utc(),
                'version' => $license->version + 1,
                'grace_started_at' => null,
                'expired_at' => null,
                'activated_at' => $license->activated_at ?? now(),
            ])->save();

            // إعادة التوقيع بلقطة الميزات الفعالة الحالية
            LicenseSigner::sign($license);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'renewed',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'from_status' => $old,
                    'to_status' => $newStatus,
                    'previous_ends_at' => $oldEndsAt->utc()->toIso8601String(),
                    'new_starts_at' => $license->starts_at->utc()->toIso8601String(),
                    'new_ends_at' => $license->ends_at->utc()->toIso8601String(),
                    'duration_days' => $durationDays,
                    'version' => $license->version,
                    'kid' => $license->last_issued_token_kid,
                    'features' => EffectiveFeatures::enabledKeys($license->installation),
                    'reason' => $reason,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.renewed', License::class, (string) $license->id, [
                'status' => $old,
                'ends_at' => $oldEndsAt->utc()->toIso8601String(),
            ], [
                'status' => $newStatus,
                'ends_at' => $license->ends_at->utc()->toIso8601String(),
                'version' => $license->version,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            // أثر التجديد على التثبيت المنتهي: expired → active (خطة التنفيذ §7)
            $installation = $license->installation;

            if ($installation->status === 'expired') {
                $installation->forceFill([
                    'status' => 'active',
                ])->save();

                AuditLogger::log('installations.status_changed', Installation::class, (string) $installation->id, [
                    'status' => 'expired',
                ], [
                    'status' => 'active',
                ], [
                    'reason' => 'license_renewed',
                    'license_id' => $license->id,
                ], request()?->ip(), request()?->userAgent(), null, $actor);
            }

            return $license;
        });
    }
}
