<?php

namespace Database\Factories\Billing;

use App\Modules\Billing\Models\ServicePlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServicePlan>
 */
class ServicePlanFactory extends Factory
{
    protected $model = ServicePlan::class;

    public function definition(): array
    {
        return [
            'code' => 'PLAN-'.fake()->unique()->lexify('????'),
            'name' => 'خطة '.fake()->company(),
            'product_id' => null,
            'description' => null,
            'unit_price' => '1000.00',
            'currency' => 'SAR',
            'billing_period' => 'monthly',
            'status' => 'active',
            'notes' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => 'draft']);
    }

    public function retired(): static
    {
        return $this->state(fn (): array => ['status' => 'retired']);
    }

    public function priced(string $price, string $currency = 'SAR'): static
    {
        return $this->state(fn (): array => ['unit_price' => $price, 'currency' => $currency]);
    }
}
