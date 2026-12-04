<?php

namespace Database\Factories\Billing;

use App\Modules\Billing\Models\Payment;
use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'status' => 'pending',
            'amount' => '500.00',
            'currency' => 'SAR',
            'method' => 'bank_transfer',
            'external_ref' => fake()->unique()->lexify('PAY-??????'),
            'paid_at' => now()->utc(),
            'notes' => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'confirmed',
            'confirmed_at' => now()->utc(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'failed',
            'failed_at' => now()->utc(),
            'fail_reason' => 'فشل تحويل بنكي للاختبار',
        ]);
    }

    public function reversed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'reversed',
            'confirmed_at' => now()->utc()->subDay(),
            'reversed_at' => now()->utc(),
            'reversal_reason' => 'عكس للاختبار',
        ]);
    }

    public function priced(string $amount, string $currency = 'SAR'): static
    {
        return $this->state(fn (): array => ['amount' => $amount, 'currency' => $currency]);
    }
}
