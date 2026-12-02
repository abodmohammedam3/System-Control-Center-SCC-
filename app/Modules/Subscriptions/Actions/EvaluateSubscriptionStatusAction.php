<?php

namespace App\Modules\Subscriptions\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * تقييم حالة الاشتراك زمنيًا (خطة التنفيذ §11: فحص يومي):
 * active → expired عند تجاوز نهاية الفترة — انتقال آلي يُسجل بأحداث الاشتراك وAudit.
 * الاشتراكات الملغاة لا تنتقل زمنيًا.
 */
final class EvaluateSubscriptionStatusAction
{
    public function __invoke(?User $actor, Subscription $subscription, ?Carbon $now = null): Subscription
    {
        $now ??= Carbon::now();

        return DB::transaction(function () use ($actor, $subscription, $now): Subscription {
            $old = $subscription->status;

            if ($old !== 'active') {
                return $subscription;
            }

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

            return $subscription;
        });
    }
}
