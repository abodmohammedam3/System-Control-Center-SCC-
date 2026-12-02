<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Licensing\Services\LicenseSigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تمديد الترخيص (خطة التنفيذ §M4: «تمديد»، §4.5):
 * - يجري على ترخيص active أو grace — التمديد داخل grace يعيد الترخيص active
 *   (انتقال grace → active موثق في SCC-ADR-019؛ التمديد جزء مهام M4).
 * - الفترة الجديدة تبدأ من نهاية الفترة الحالية (ends_at) — دون فجوة.
 * - يزيد version ويعيد التوقيع بلقطة الميزات الفعالة الحالية.
 * - رفض التمديد من حالة غير مسموحة يُسجل خارج المعاملة ليبقى الأثر.
 */
final class ExtendLicenseAction
{
    public function __invoke(?User $actor, License $license, int $durationDays, ?string $reason = null): License
    {
        if ($durationDays < 1 || $durationDays > 3650) {
            throw ValidationException::withMessages([
                'duration_days' => __('licensing.duration_out_of_range'),
            ]);
        }

        $old = $license->status;

        if (! in_array($old, ['active', 'grace'], true)) {
            AuditLogger::log('licenses.status_rejected', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'attempted' => 'extend',
            ], [
                'reason' => 'extend_not_allowed_from_status',
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'status_rejected',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => ['from' => $old, 'attempted' => 'extend', 'reason' => 'extend_not_allowed_from_status'],
                'occurred_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'status' => __('licensing.extend_not_allowed', ['status' => __('licensing.status_'.$old)]),
            ]);
        }

        return DB::transaction(function () use ($actor, $license, $durationDays, $reason, $old): License {
            $oldEndsAt = $license->ends_at->copy();

            $license->forceFill([
                'ends_at' => $oldEndsAt->copy()->addDays($durationDays)->utc(),
                // التمديد داخل السماح يعيد الترخيص active
                'status' => 'active',
                'grace_started_at' => null,
                'version' => $license->version + 1,
            ])->save();

            LicenseSigner::sign($license);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'extended',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'from_status' => $old,
                    'to_status' => $license->status,
                    'previous_ends_at' => $oldEndsAt->utc()->toIso8601String(),
                    'new_ends_at' => $license->ends_at->utc()->toIso8601String(),
                    'duration_days' => $durationDays,
                    'version' => $license->version,
                    'kid' => $license->last_issued_token_kid,
                    'features' => EffectiveFeatures::enabledKeys($license->installation),
                    'reason' => $reason,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.extended', License::class, (string) $license->id, [
                'status' => $old,
                'ends_at' => $oldEndsAt->utc()->toIso8601String(),
            ], [
                'status' => $license->status,
                'ends_at' => $license->ends_at->utc()->toIso8601String(),
                'version' => $license->version,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $license;
        });
    }
}
