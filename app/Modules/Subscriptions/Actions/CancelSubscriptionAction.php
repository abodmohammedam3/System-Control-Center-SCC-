<?php

namespace App\Modules\Subscriptions\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء اشتراك (خطة التنفيذ §7: منع التعديل المباشر للحالة؛ السبب إلزامي).
 * الإلغاء نهائي — من active فقط؛ المنتهي لا يُلغى (لا انتقال منه).
 */
final class CancelSubscriptionAction
{
    public function __invoke(?User $actor, Subscription $subscription, string $reason): Subscription
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => __('licensing.reason_required'),
            ]);
        }

        return DB::transaction(function () use ($actor, $subscription, $reason): Subscription {
            $old = $subscription->status;

            if (! in_array('cancelled', Subscription::TRANSITIONS[$old], true)) {
                AuditLogger::log('subscriptions.status_rejected', Subscription::class, (string) $subscription->id, [
                    'status' => $old,
                ], [
                    'attempted' => 'cancelled',
                ], null, request()?->ip(), request()?->userAgent(), null, $actor);

                throw ValidationException::withMessages([
                    'status' => __('licensing.subscription_invalid_transition', [
                        'from' => __('licensing.subscription_'.$old),
                        'to' => __('licensing.subscription_cancelled'),
                    ]),
                ]);
            }

            $subscription->forceFill([
                'status' => 'cancelled',
            ])->save();

            SubscriptionEvent::query()->create([
                'subscription_id' => $subscription->id,
                'type' => 'cancelled',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'from' => $old,
                    'reason' => $reason,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('subscriptions.status_changed', Subscription::class, (string) $subscription->id, [
                'status' => $old,
            ], [
                'status' => 'cancelled',
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $subscription;
        });
    }
}
