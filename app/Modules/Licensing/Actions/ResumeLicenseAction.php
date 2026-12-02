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
 * استئناف الترخيص المعلق (خطة التنفيذ §7: suspended → active).
 * بعد الاستئناف يعاد التوقيع بلقطة الميزات الحالية؛ إن كانت الفترة منتهية
 * فالتقييم اللاحق ينقل الترخيص إلى grace/expired وفق الوقت (EvaluateLicenseStatusAction).
 * رفض الانتقال غير المسجل يُسجل خارج المعاملة ليبقى الأثر.
 */
final class ResumeLicenseAction
{
    public function __invoke(?User $actor, License $license, ?string $reason = null): License
    {
        $old = $license->status;

        if (! in_array('active', License::TRANSITIONS[$old], true)) {
            AuditLogger::log('licenses.status_rejected', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'attempted' => 'active',
            ], [
                'reason' => 'resume_not_allowed_from_status',
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'status_rejected',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => ['from' => $old, 'attempted' => 'active', 'reason' => 'resume_not_allowed_from_status'],
                'occurred_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'status' => __('licensing.invalid_transition', [
                    'from' => __('licensing.status_'.$old),
                    'to' => __('licensing.status_active'),
                ]),
            ]);
        }

        return DB::transaction(function () use ($actor, $license, $reason, $old): License {
            $license->forceFill([
                'status' => 'active',
                'suspended_at' => null,
                'suspend_reason' => null,
                'version' => $license->version + 1,
            ])->save();

            LicenseSigner::sign($license);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'resumed',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'from' => $old,
                    'reason' => $reason,
                    'version' => $license->version,
                    'kid' => $license->last_issued_token_kid,
                    'features' => EffectiveFeatures::enabledKeys($license->installation),
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.status_changed', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'status' => 'active',
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $license;
        });
    }
}
