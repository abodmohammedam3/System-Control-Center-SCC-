<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\ServicePlan;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\MoneyMath;
use App\Modules\Products\Models\Product;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء خطة خدمة — تسعير المنتجات والخدمات (خطة التنفيذ §4.6-1).
 * الابتدائي draft؛ التفعيل عبر SetServicePlanStatusAction. الكود فريد.
 */
final class CreateServicePlanAction
{
    public function __invoke(
        ?User $actor,
        string $code,
        string $name,
        string $unitPrice,
        ?string $currency = null,
        string $billingPeriod = 'monthly',
        ?Product $product = null,
        ?string $description = null,
        ?string $notes = null,
    ): ServicePlan {
        if (ServicePlan::query()->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'code' => __('billing.plan_code_taken'),
            ]);
        }

        $currency ??= (string) SettingsRepository::get('billing_default_currency', 'SAR');

        return DB::transaction(function () use ($actor, $code, $name, $unitPrice, $currency, $billingPeriod, $product, $description, $notes): ServicePlan {
            $plan = ServicePlan::query()->forceCreate([
                'code' => $code,
                'name' => $name,
                'product_id' => $product?->id,
                'description' => $description,
                'unit_price' => MoneyMath::normalize($unitPrice),
                'currency' => strtoupper($currency),
                'billing_period' => $billingPeriod,
                'status' => 'draft',
                'notes' => $notes,
            ]);

            FinancialEventLogger::log('service_plan', (string) $plan->id, 'plan_created', $actor, [
                'code' => $plan->code,
                'unit_price' => $plan->unit_price,
                'currency' => $plan->currency,
                'billing_period' => $plan->billing_period,
            ]);

            AuditLogger::log('billing.plans.created', ServicePlan::class, (string) $plan->id, null, [
                'code' => $plan->code,
                'name' => $plan->name,
                'unit_price' => $plan->unit_price,
                'currency' => $plan->currency,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $plan;
        });
    }
}
