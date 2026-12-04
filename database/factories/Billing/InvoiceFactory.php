<?php

namespace Database\Factories\Billing;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Invoice>
 * أرقام الفواتير هنا اختبارية مستقلة عن عدّاد InvoiceNumberService الفعلي
 * لتفادي أي تصادم مع فواتير تُنشأ عبر الـ Action في الاختبار نفسه.
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'number' => 'TEST-'.fake()->unique()->numerify('##########'),
            'customer_id' => Customer::factory(),
            'subscription_id' => null,
            'status' => 'draft',
            'currency' => 'SAR',
            'issued_at' => null,
            'due_date' => Carbon::now()->utc()->addDays(30),
            'subtotal' => '1000.00',
            'tax_total' => '0.00',
            'total' => '1000.00',
            'paid_amount' => '0.00',
            'notes' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['status' => 'draft']);
    }

    public function issued(): static
    {
        return $this->state(fn (): array => [
            'status' => 'issued',
            'issued_at' => now()->utc(),
        ]);
    }

    public function partiallyPaid(string $paid = '300.00'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'partially_paid',
            'issued_at' => now()->utc(),
            'paid_amount' => $paid,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'paid',
            'issued_at' => now()->utc(),
            'paid_amount' => $attributes['total'],
        ]);
    }

    public function void(): static
    {
        return $this->state(fn (): array => [
            'status' => 'void',
            'voided_at' => now()->utc(),
            'void_reason' => 'إلغاء للاختبار',
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => [
            'status' => 'issued',
            'issued_at' => now()->utc()->subDays(40),
            'due_date' => now()->utc()->subDays(10)->startOfDay(),
        ]);
    }

    public function priced(string $total, string $currency = 'SAR'): static
    {
        return $this->state(fn (): array => [
            'subtotal' => $total,
            'tax_total' => '0.00',
            'total' => $total,
            'currency' => $currency,
        ]);
    }
}
