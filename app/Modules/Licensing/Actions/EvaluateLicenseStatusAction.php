<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Monitoring\Actions\RaiseAlertAction;
use App\Modules\Monitoring\Models\Alert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * محرك تقييم حالة الترخيص — الانتقالات الزمنية الآلية (خطة التنفيذ §4.5، §7، §11):
 * - active → grace عند تجاوز ends_at (السماح 7×24 ساعة UTC افتراضيًا، مع تحذير).
 * - active/grace → expired بعد نهاية السماح — والانتهاء يمنع التشغيل محليًا
 *   (LicenseVerifier يحسبها من الرمز دون اتصال — شرط قبول M4).
 * - grace_period_days = 0 → active → expired مباشرة عند ends_at.
 * - عند الانتهاء: تثبيت active يعود بلا ترخيص صالح → ينتقل expired آليًا (§7).
 * - التنبيهات: عتبات 30/14/7/1 يومًا قبل الانتهاء — حدث واحد لكل عتبة
 *   (مواصفات البناء §9.1) — تعمل عبر الجدولة اليومية (§11) وعند الطلب.
 * - لا انتقالات زمنية لـ draft/suspended/revoked — الحالة الإدارية صمّام الخدمة.
 * التراخيص المعلقة لا تنتقل زمنيًا؛ القرار المحلي في LicenseVerifier يفرض الانتهاء بالوقت.
 */
final class EvaluateLicenseStatusAction
{
    public function __construct(private readonly RaiseAlertAction $raiseAlert) {}

    public function __invoke(?User $actor, License $license, ?Carbon $now = null): License
    {
        $now ??= Carbon::now();

        return DB::transaction(function () use ($actor, $license, $now): License {
            $old = $license->status;

            $this->recordWarnings($actor, $license, $now);

            if (in_array($old, ['draft', 'suspended', 'revoked'], true)) {
                // لا انتقالات زمنية من الحالات الإدارية/المسودة
                return $license;
            }

            $graceEndsAt = $license->graceEndsAt();

            // 1) انتهاء كامل: بعد نهاية السماح (أو فورًا إن لم توجد سماح)
            if ($now->gt($graceEndsAt)) {
                return $this->expire($actor, $license, $now, $old);
            }

            // 2) دخول السماح: تجاوز ends_at وما زال ضمن فترة السماح
            if ($now->gt($license->ends_at) && $old === 'active') {
                $license->forceFill([
                    'status' => 'grace',
                    'grace_started_at' => $license->ends_at,
                ])->save();

                LicenseEvent::query()->create([
                    'license_id' => $license->id,
                    'type' => 'grace_entered',
                    'actor_id' => $actor?->id,
                    'actor_type' => 'system',
                    'payload' => [
                        'from' => 'active',
                        'to' => 'grace',
                        'ends_at' => $license->ends_at->utc()->toIso8601String(),
                        'grace_ends_at' => $graceEndsAt->utc()->toIso8601String(),
                        'grace_period_days' => $license->grace_period_days,
                    ],
                    'occurred_at' => now(),
                ]);

                AuditLogger::log('licenses.status_changed', License::class, (string) $license->id, [
                    'status' => 'active',
                ], [
                    'status' => 'grace',
                ], [
                    'reason' => 'grace_period_entered',
                    'grace_ends_at' => $graceEndsAt->utc()->toIso8601String(),
                ], null, null, null, $actor);

                // M10: تنبيه دخول فترة السماح — تحوّل يحدث مرة واحدة (SCC-ADR-025)
                ($this->raiseAlert)(
                    Alert::TYPE_LICENSE_GRACE_ENTERED,
                    __('monitoring.title_license_grace', ['id' => $license->id]),
                    __('monitoring.body_license_grace', ['grace' => $graceEndsAt->utc()->toDateTimeString()]),
                    $license,
                    [
                        'grace_ends_at' => $graceEndsAt->utc()->toIso8601String(),
                        'grace_period_days' => $license->grace_period_days,
                    ],
                    (string) $license->installation_id,
                );
            }

            return $license;
        });
    }

    /** انتقال الانتهاء مع نشر الأثر على التثبيت النشط (خطة التنفيذ §7). */
    private function expire(?User $actor, License $license, Carbon $now, string $old): License
    {
        $license->forceFill([
            'status' => 'expired',
            'expired_at' => $now->copy(),
        ])->save();

        LicenseEvent::query()->create([
            'license_id' => $license->id,
            'type' => 'expired',
            'actor_id' => $actor?->id,
            'actor_type' => 'system',
            'payload' => [
                'from' => $old,
                'to' => 'expired',
                'ends_at' => $license->ends_at->utc()->toIso8601String(),
                'grace_period_days' => $license->grace_period_days,
            ],
            'occurred_at' => now(),
        ]);

        AuditLogger::log('licenses.status_changed', License::class, (string) $license->id, [
            'status' => $old,
        ], [
            'status' => 'expired',
        ], [
            'reason' => 'license_period_and_grace_elapsed',
        ], null, null, null, $actor);

        // التثبيت النشط بلا ترخيص صالح ينتقل expired آليًا (§7: active → expired آلي)
        $installation = $license->installation;

        // M10: تنبيه انتهاء الترخيص — انتقال يحدث مرة واحدة (SCC-ADR-025)
        if ($old !== 'expired') {
            ($this->raiseAlert)(
                Alert::TYPE_LICENSE_EXPIRED,
                __('monitoring.title_license_expired', ['id' => $license->id]),
                __('monitoring.body_license_expired', ['installation' => $installation->name]),
                $license,
                [
                    'ended_at' => $license->ends_at->utc()->toIso8601String(),
                    'grace_period_days' => $license->grace_period_days,
                    'installation_status_after' => $installation->status,
                ],
                (string) $license->installation_id,
            );
        }

        if ($installation->status === 'active') {
            $installation->forceFill([
                'status' => 'expired',
            ])->save();

            AuditLogger::log('installations.status_changed', Installation::class, (string) $installation->id, [
                'status' => 'active',
            ], [
                'status' => 'expired',
            ], [
                'reason' => 'license_expired',
                'license_id' => $license->id,
            ], null, null, null, $actor);
        }

        return $license;
    }

    /**
     * تنبيهات قرب الانتهاء — عتبة واحدة لكل مستوى (30/14/7/1)
     * بلا تكرار: يفحص أحداث expiry_warning السابقة لنفس العتبة.
     */
    private function recordWarnings(?User $actor, License $license, Carbon $now): void
    {
        if (! in_array($license->status, ['active', 'grace'], true)) {
            return;
        }

        if ($now->gte($license->ends_at)) {
            return;
        }

        $daysRemaining = (int) ceil($now->diffInHours($license->ends_at, false) / 24);
        $thresholds = array_filter(License::EXPIRY_WARNING_DAYS, fn (int $t): bool => $daysRemaining <= $t);

        if ($thresholds === []) {
            return;
        }

        $alreadyWarned = LicenseEvent::query()
            ->where('license_id', (string) $license->id)
            ->where('type', 'expiry_warning')
            ->pluck('payload')
            ->map(fn ($payload) => $payload['threshold_days'] ?? null)
            ->filter()
            ->all();

        foreach ($thresholds as $threshold) {
            if (in_array($threshold, $alreadyWarned, true)) {
                continue;
            }

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'expiry_warning',
                'actor_id' => $actor?->id,
                'actor_type' => 'system',
                'payload' => [
                    'threshold_days' => $threshold,
                    'days_remaining' => $daysRemaining,
                    'ends_at' => $license->ends_at->utc()->toIso8601String(),
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.expiry_warning', License::class, (string) $license->id, null, null, [
                'threshold_days' => $threshold,
                'days_remaining' => $daysRemaining,
            ], null, null, null, $actor);

            // M10: التنبيه يظهر في مركز التنبيهات بجانب الحدث والـ Audit (§8-M10) —
            // عتبة واحدة لكل مستوى فلا تكرار (الفحص أعلاه بالفعل يستبعد المحذّرة سابقًا)
            ($this->raiseAlert)(
                Alert::TYPE_LICENSE_EXPIRY_WARNING,
                __('monitoring.title_license_expiry', ['days' => $daysRemaining]),
                __('monitoring.body_license_expiry', ['threshold' => $threshold, 'ends' => $license->ends_at->utc()->toDateTimeString()]),
                $license,
                [
                    'threshold_days' => $threshold,
                    'days_remaining' => $daysRemaining,
                    'ends_at' => $license->ends_at->utc()->toIso8601String(),
                ],
                (string) $license->installation_id,
            );
        }
    }
}
