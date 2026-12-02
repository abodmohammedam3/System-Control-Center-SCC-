<?php

namespace App\Modules\Subscriptions\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Licensing\Models\License;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تجديد الاشتراك — إنشاء فترة الخدمة التالية (خطة التنفيذ §4.5، §M4):
 * - الفترة الجديدة تبدأ من نهاية الفترة الحالية (بلا تداخل أو فجوة).
 * - الاشتراك الحالي يبقى active حتى نهاية فترته ثم ينتقل expired آليًا
 *   (EvaluateSubscriptionStatusAction)؛ التجديد لا يقصّر ولا يعدّل فترته.
 * - يمكن ربط ترخيص محدث للفترة الجديدة (يشترط لنفس التثبيت).
 */
final class RenewSubscriptionAction
{
    public function __invoke(
        ?User $actor,
        Subscription $subscription,
        int $durationDays,
        ?License $license = null,
        ?string $externalRef = null,
        ?string $notes = null,
    ): Subscription {
        if ($durationDays < 1 || $durationDays > 3650) {
            throw ValidationException::withMessages([
                'duration_days' => __('licensing.duration_out_of_range'),
            ]);
        }

        if ($license !== null && (string) $license->installation_id !== (string) $subscription->installation_id) {
            throw ValidationException::withMessages([
                'license_id' => __('licensing.subscription_license_mismatch'),
            ]);
        }

        return DB::transaction(function () use ($actor, $subscription, $durationDays, $license, $externalRef, $notes): Subscription {
            if ($subscription->status !== 'active') {
                AuditLogger::log('subscriptions.status_rejected', Subscription::class, (string) $subscription->id, [
                    'status' => $subscription->status,
                ], [
                    'attempted' => 'renew',
                ], [
                    'reason' => 'renewal_of_inactive_subscription',
                ], request()?->ip(), request()?->userAgent(), null, $actor);

                throw ValidationException::withMessages([
                    'status' => __('licensing.subscription_renew_inactive', ['status' => __('licensing.subscription_'.$subscription->status)]),
                ]);
            }

            $newStart = $subscription->period_end->copy();
            $newEnd = $newStart->copy()->addDays($durationDays);

            $renewed = Subscription::query()->forceCreate([
                'installation_id' => $subscription->installation_id,
                'license_id' => $license?->id,
                'status' => 'active',
                'period_start' => $newStart->utc(),
                'period_end' => $newEnd->utc(),
                'external_ref' => $externalRef,
                'notes' => $notes,
            ]);

            SubscriptionEvent::query()->create([
                'subscription_id' => $renewed->id,
                'type' => 'created',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'period_start' => $renewed->period_start->utc()->toIso8601String(),
                    'period_end' => $renewed->period_end->utc()->toIso8601String(),
                    'license_id' => $license?->id,
                    'previous_subscription_id' => $subscription->id,
                    'operation' => 'renewal',
                ],
                'occurred_at' => now(),
            ]);

            SubscriptionEvent::query()->create([
                'subscription_id' => $subscription->id,
                'type' => 'renewed',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'successor_id' => $renewed->id,
                    'new_period_start' => $newStart->utc()->toIso8601String(),
                    'new_period_end' => $newEnd->utc()->toIso8601String(),
                    'duration_days' => $durationDays,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('subscriptions.renewed', Subscription::class, (string) $renewed->id, null, [
                'status' => 'active',
                'period_start' => $renewed->period_start->utc()->toIso8601String(),
                'period_end' => $renewed->period_end->utc()->toIso8601String(),
            ], [
                'previous_subscription_id' => $subscription->id,
                'installation_uid' => $subscription->installation->uid,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $renewed;
        });
    }
}
