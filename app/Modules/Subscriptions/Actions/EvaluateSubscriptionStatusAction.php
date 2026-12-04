<?php

namespace App\Modules\Subscriptions\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Monitoring\Actions\RaiseAlertAction;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * تقييم حالة الاشتراك زمنيًا (خطة التنفيذ §11: فحص يومي):
 * active → expired عند تجاوز نهاية الفترة — انتقال آلي يُسجل بأحداث الاشتراك وAudit.
 * الاشتراكات الملغاة لا تنتقل زمنيًا.
 * M10 — التنبيهات (خطة التنفيذ §8-M10، مواصفات البناء §Dashboard: «تنبيهات قبل
 * الانتهاء بـ 30/14/7/1 أيام» للتراخيص والاشتراكات): عتبات expiry_alert_days
 * مع حدث واحد لكل عتبة بلا تكرار (نمط تراخيص M4: SCC-ADR-019 §5) + تنبيه
 * الانتهاء ذاته — كلاهما في مركز التنبيهات وبريد المستلمين المعدّين (SCC-ADR-025).
 */
final class EvaluateSubscriptionStatusAction
{
    public function __construct(private readonly RaiseAlertAction $raiseAlert) {}

    public function __invoke(?User $actor, Subscription $subscription, ?Carbon $now = null): Subscription
    {
        $now ??= Carbon::now();

        return DB::transaction(function () use ($actor, $subscription, $now): Subscription {
            $old = $subscription->status;

            if ($old !== 'active') {
                return $subscription;
            }

            $this->recordWarnings($subscription, $now);

            if (! $now->gt($subscription->period_end)) {
                return $subscription;
            }

            $subscription->forceFill([
                'status' => 'expired',
            ])->save();

            SubscriptionEvent::query()->create([
                'subscription_id' => $subscription->id,
                'type' => 'expired',
                'actor_id' => $actor?->id,
                'actor_type' => 'system',
                'payload' => [
                    'from' => $old,
                    'to' => 'expired',
                    'period_end' => $subscription->period_end->utc()->toIso8601String(),
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('subscriptions.status_changed', Subscription::class, (string) $subscription->id, [
                'status' => $old,
            ], [
                'status' => 'expired',
            ], [
                'reason' => 'subscription_period_elapsed',
            ], null, null, null, $actor);

            // M10: تنبيه انتهاء الاشتراك — انتقال يحدث مرة واحدة (SCC-ADR-025)
            ($this->raiseAlert)(
                Alert::TYPE_SUBSCRIPTION_EXPIRED,
                __('monitoring.title_subscription_expired'),
                __('monitoring.body_subscription_expired', ['installation' => $subscription->installation?->name ?? $subscription->installation_id]),
                $subscription,
                [
                    'period_end' => $subscription->period_end->utc()->toIso8601String(),
                ],
                (string) $subscription->installation_id,
            );

            return $subscription;
        });
    }

    /**
     * تنبيهات قرب الانتهاء — عتبات إعداد expiry_alert_days (§11: [30,14,7,1])
     * حدث واحد لكل عتبة بلا تكرار (نمط recordWarnings للتراخيص M4).
     */
    private function recordWarnings(Subscription $subscription, Carbon $now): void
    {
        if ($now->gte($subscription->period_end)) {
            return;
        }

        $thresholds = array_map(
            fn ($value): int => (int) $value,
            (array) SettingsRepository::get('expiry_alert_days', [30, 14, 7, 1]),
        );

        $daysRemaining = (int) ceil($now->diffInHours($subscription->period_end, false) / 24);
        $due = array_filter($thresholds, fn (int $t): bool => $daysRemaining <= $t);

        if ($due === []) {
            return;
        }

        $alreadyWarned = SubscriptionEvent::query()
            ->where('subscription_id', (string) $subscription->id)
            ->where('type', 'expiry_warning')
            ->pluck('payload')
            ->map(fn ($payload) => $payload['threshold_days'] ?? null)
            ->filter()
            ->all();

        foreach ($due as $threshold) {
            if (in_array($threshold, $alreadyWarned, true)) {
                continue;
            }

            SubscriptionEvent::query()->create([
                'subscription_id' => $subscription->id,
                'type' => 'expiry_warning',
                'actor_id' => null,
                'actor_type' => 'system',
                'payload' => [
                    'threshold_days' => $threshold,
                    'days_remaining' => $daysRemaining,
                    'period_end' => $subscription->period_end->utc()->toIso8601String(),
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('subscriptions.expiry_warning', Subscription::class, (string) $subscription->id, null, null, [
                'threshold_days' => $threshold,
                'days_remaining' => $daysRemaining,
            ]);

            ($this->raiseAlert)(
                Alert::TYPE_SUBSCRIPTION_EXPIRY_WARNING,
                __('monitoring.title_subscription_expiry', ['days' => $daysRemaining]),
                __('monitoring.body_subscription_expiry', ['threshold' => $threshold, 'ends' => $subscription->period_end->utc()->toDateTimeString()]),
                $subscription,
                [
                    'threshold_days' => $threshold,
                    'days_remaining' => $daysRemaining,
                    'period_end' => $subscription->period_end->utc()->toIso8601String(),
                ],
                (string) $subscription->installation_id,
            );
        }
    }
}
