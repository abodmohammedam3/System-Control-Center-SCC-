<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\ServicePlan;
use App\Modules\Billing\Services\FinancialEventLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * انتقال حالة خطة الخدمة وفق آلة الحالة (SCC-ADR-016):
 * draft → active/retired؛ active → retired؛ retired نهائي.
 * أي انتقال غير مسجل يُرفض ويُسجل خارج معاملة العملية الرافضة (نمط SCC-ADR-019-10).
 */
final class SetServicePlanStatusAction
{
    public function __invoke(?User $actor, ServicePlan $plan, string $to, ?string $reason = null): ServicePlan
    {
        $from = $plan->status;

        if (! in_array($to, ServicePlan::TRANSITIONS[$from] ?? [], true)) {
            FinancialEventLogger::log('service_plan', (string) $plan->id, 'plan_status_rejected', $actor, [
                'from' => $from,
                'to' => $to,
                'reason' => 'انتقال غير مسجل في آلة الحالة',
            ]);

            AuditLogger::log('billing.plans.status_rejected', ServicePlan::class, (string) $plan->id, null, [
                'from' => $from,
                'to' => $to,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('billing.status_transition_rejected', ['from' => $from, 'to' => $to]),
            ]);
        }

        return DB::transaction(function () use ($actor, $plan, $from, $to, $reason): ServicePlan {
            $plan->forceFill(['status' => $to])->save();

            FinancialEventLogger::log('service_plan', (string) $plan->id, 'plan_status_changed', $actor, [
                'from' => $from,
                'to' => $to,
                'reason' => $reason,
            ]);

            AuditLogger::log('billing.plans.status_changed', ServicePlan::class, (string) $plan->id, ['status' => $from], ['status' => $to, 'reason' => $reason], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $plan;
        });
    }
}
