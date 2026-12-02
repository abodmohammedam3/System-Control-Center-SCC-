<?php

namespace App\Modules\Subscriptions\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء اشتراك — سجل فترة الخدمة التجارية للتثبيت (خطة التنفيذ §4.5).
 * القواعد:
 * - نهاية الفترة يجب أن تتجاوز بدايتها.
 * - ربط الترخيص اختياري ويشترط أن يكون لنفس التثبيت (لا تخلط تاريخ الاشتراك بتاريخ الترخيص).
 * - كل حدث داخل معاملة واحدة مع Audit (قاعدة 0.1-11).
 */
final class CreateSubscriptionAction
{
    public function __invoke(
        ?User $actor,
        Installation $installation,
        Carbon $periodStart,
        Carbon $periodEnd,
        ?License $license = null,
        ?string $externalRef = null,
        ?string $notes = null,
    ): Subscription {
        if ($periodEnd->lte($periodStart)) {
            throw ValidationException::withMessages([
                'period_end' => __('licensing.subscription_period_invalid'),
            ]);
        }

        if ($license !== null && (string) $license->installation_id !== (string) $installation->id) {
            throw ValidationException::withMessages([
                'license_id' => __('licensing.subscription_license_mismatch'),
            ]);
        }

        return DB::transaction(function () use ($actor, $installation, $periodStart, $periodEnd, $license, $externalRef, $notes): Subscription {
            $subscription = Subscription::query()->forceCreate([
                'installation_id' => $installation->id,
                'license_id' => $license?->id,
                'status' => 'active',
                'period_start' => $periodStart->copy()->utc(),
                'period_end' => $periodEnd->copy()->utc(),
                'external_ref' => $externalRef,
                'notes' => $notes,
            ]);

            SubscriptionEvent::query()->create([
                'subscription_id' => $subscription->id,
                'type' => 'created',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'period_start' => $subscription->period_start->utc()->toIso8601String(),
                    'period_end' => $subscription->period_end->utc()->toIso8601String(),
                    'license_id' => $license?->id,
                    'external_ref' => $externalRef,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('subscriptions.created', Subscription::class, (string) $subscription->id, null, [
                'status' => 'active',
                'period_start' => $subscription->period_start->utc()->toIso8601String(),
                'period_end' => $subscription->period_end->utc()->toIso8601String(),
            ], [
                'installation_uid' => $installation->uid,
                'license_id' => $license?->id,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $subscription;
        });
    }
}
