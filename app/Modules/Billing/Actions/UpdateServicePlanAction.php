<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\ServicePlan;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\MoneyMath;
use App\Modules\Products\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعديل خطة خدمة — السعر لقطة عند إنشاء بند الفاتورة، فتعديله هنا لا يمس
 * البنود الصادرة سابقاً (خطة التنفيذ §4.6-1). التعديل مسموح على draft/active،
 * وretired نهائي (SCC-ADR-016 آلة المنتجات).
 */
final class UpdateServicePlanAction
{
    public function __invoke(
        ?User $actor,
        ServicePlan $plan,
        string $name,
        string $unitPrice,
        ?string $currency = null,
        string $billingPeriod = 'monthly',
        ?Product $product = null,
        ?string $description = null,
        ?string $notes = null,
    ): ServicePlan {
        if ($plan->status === 'retired') {
            throw ValidationException::withMessages([
                'status' => __('billing.plan_immutable_retired'),
            ]);
        }

        return DB::transaction(function () use ($actor, $plan, $name, $unitPrice, $currency, $billingPeriod, $product, $description, $notes): ServicePlan {
            $old = $plan->only(['name', 'unit_price', 'currency', 'billing_period', 'product_id', 'description', 'notes']);

            $plan->forceFill([
                'name' => $name,
                'product_id' => $product?->id,
                'description' => $description,
                'unit_price' => MoneyMath::normalize($unitPrice),
                'currency' => strtoupper((string) ($currency ?? $plan->currency)),
                'billing_period' => $billingPeriod,
                'notes' => $notes,
            ])->save();

            FinancialEventLogger::log('service_plan', (string) $plan->id, 'plan_updated', $actor, [
                'old' => $old,
                'new' => $plan->only(['name', 'unit_price', 'currency', 'billing_period', 'product_id', 'description', 'notes']),
            ]);

            AuditLogger::log('billing.plans.updated', ServicePlan::class, (string) $plan->id, $old, $plan->only(['name', 'unit_price', 'currency', 'billing_period', 'product_id', 'description', 'notes']), null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $plan;
        });
    }
}
