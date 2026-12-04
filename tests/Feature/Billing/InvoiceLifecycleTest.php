<?php

namespace Tests\Feature\Billing;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Billing\Models\FinancialEvent;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use App\Modules\Subscriptions\Models\Subscription;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M5 — الفواتير وبنودها (خطة التنفيذ §4.6، §8-M5، آلة الحالة §7):
 * حساب خادمي للبنود، رقم فاتورة فريد ضمن نطاقه السنوي، الصرف يجعل الوثيقة
 * غير قابلة للتعديل، void بضوابط، Deny-by-default، Audit والسجل المالي.
 */
final class InvoiceLifecycleTest extends TestCase
{
    private function invoicePayload(string $customerId, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customerId,
            'due_date' => now()->utc()->addDays(30)->toDateString(),
            'items' => [
                ['description' => 'رخصة تشغيل سنوية', 'quantity' => '2', 'unit_price' => '1000.00', 'discount' => '0', 'tax_rate' => '0'],
                ['description' => 'ساعات دعم إضافية', 'quantity' => '2.5', 'unit_price' => '19.99', 'discount' => '4.98', 'tax_rate' => '15'],
            ],
        ], $overrides);
    }

    #[Test]
    public function finance_creates_draft_with_server_computed_totals(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))
            ->assertRedirect();

        $invoice = Invoice::query()->where('customer_id', (string) $customer->id)->firstOrFail();
        $this->assertSame('draft', $invoice->status);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $invoice->number);

        // البند الأول: 2×1000 = 2000؛ البند الثاني: 2.5×19.99 = 49.98 half-up − 4.98 = 45؛ ضريبة 15% = 6.75
        $this->assertSame('2045.00', (string) $invoice->subtotal);
        $this->assertSame('6.75', (string) $invoice->tax_total);
        $this->assertSame('2051.75', (string) $invoice->total);
        $this->assertSame('0.00', (string) $invoice->paid_amount);

        $this->assertSame(2, $invoice->items()->count());
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.invoices.created')->where('entity_id', (string) $invoice->id)->first());
        $this->assertNotNull(FinancialEvent::query()->forEntity('invoice', (string) $invoice->id)->where('type', 'invoice_created')->first());
    }

    #[Test]
    public function invoice_numbers_increment_within_year_scope(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertRedirect();
        $first = Invoice::query()->orderBy('created_at')->first();
        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertRedirect();
        $second = Invoice::query()->orderBy('created_at')->orderBy('number')->get()->last();

        $this->assertNotSame($first->number, $second->number);
        $seqFirst = (int) substr($first->number, -6);
        $seqSecond = (int) substr($second->number, -6);
        $this->assertSame($seqFirst + 1, $seqSecond);
    }

    #[Test]
    public function zero_total_invoice_is_rejected(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id, [
            'items' => [['description' => 'بند صفري', 'quantity' => '1', 'unit_price' => '0', 'discount' => '0', 'tax_rate' => '0']],
        ]))->assertSessionHasErrors('items');

        $this->assertSame(0, Invoice::query()->count());
    }

    #[Test]
    public function discount_exceeding_line_total_is_rejected(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id, [
            'items' => [['description' => 'بند', 'quantity' => '1', 'unit_price' => '100', 'discount' => '500', 'tax_rate' => '0']],
        ]))->assertSessionHasErrors();

        $this->assertSame(0, Invoice::query()->count());
    }

    #[Test]
    public function draft_can_be_edited_and_totals_recomputed(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertRedirect();
        $invoice = Invoice::query()->firstOrFail();

        $this->asUser($finance)->put(route('billing.invoices.update', $invoice), [
            'items' => [['description' => 'بند واحد فقط', 'quantity' => '3', 'unit_price' => '10.00', 'discount' => '0', 'tax_rate' => '0']],
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('30.00', (string) $invoice->total);
        $this->assertSame(1, $invoice->items()->count());
        $this->assertNotNull(FinancialEvent::query()->forEntity('invoice', (string) $invoice->id)->where('type', 'invoice_updated')->first());
    }

    #[Test]
    public function issued_invoice_is_immutable_and_rejections_logged(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertRedirect();
        $invoice = Invoice::query()->firstOrFail();
        $totalBefore = (string) $invoice->total;

        $this->asUser($finance)->post(route('billing.invoices.issue', $invoice))->assertRedirect();
        $invoice->refresh();
        $this->assertSame('issued', $invoice->status);
        $this->assertNotNull($invoice->issued_at);
        $this->assertSame($finance->id, $invoice->issued_by);
        $this->assertNotNull(FinancialEvent::query()->forEntity('invoice', (string) $invoice->id)->where('type', 'invoice_issued')->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.invoices.issued')->where('entity_id', (string) $invoice->id)->first());

        // تعديل الفاتورة الصادرة مرفوض ويُسجل
        $this->asUser($finance)->put(route('billing.invoices.update', $invoice), [
            'items' => [['description' => 'محاولة تعديل', 'quantity' => '1', 'unit_price' => '1', 'discount' => '0', 'tax_rate' => '0']],
        ])->assertSessionHasErrors('status');

        $invoice->refresh();
        $this->assertSame($totalBefore, (string) $invoice->total);
        $this->assertNotNull(FinancialEvent::query()->forEntity('invoice', (string) $invoice->id)->where('type', 'invoice_status_rejected')->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.invoices.status_rejected')->where('entity_id', (string) $invoice->id)->first());

        // الصرف مرة أخرى مرفوض (انتقال غير مسجل)
        $this->asUser($finance)->post(route('billing.invoices.issue', $invoice))->assertSessionHasErrors('status');
    }

    #[Test]
    public function void_rules_enforced(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customer = Customer::factory()->create(['status' => 'active']);

        // إلغاء مسودة مسموح
        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertRedirect();
        $draft = Invoice::query()->firstOrFail();
        $this->asUser($finance)->post(route('billing.invoices.void', $draft), ['reason' => 'خطأ في الفوترة'])
            ->assertRedirect();
        $draft->refresh();
        $this->assertSame('void', $draft->status);
        $this->assertNotNull($draft->voided_at);
        $this->assertNotNull(FinancialEvent::query()->forEntity('invoice', (string) $draft->id)->where('type', 'invoice_voided')->first());

        // void نهائي — لا صرف منه
        $this->asUser($finance)->post(route('billing.invoices.issue', $draft))->assertSessionHasErrors('status');
    }

    #[Test]
    public function subscription_must_match_invoice_owner(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $customerA = Customer::factory()->create(['status' => 'active']);
        $customerB = Customer::factory()->create(['status' => 'active']);
        $subscriptionB = Subscription::factory()->create([
            'installation_id' => Installation::factory()->create([
                'customer_id' => $customerB->id,
                'product_id' => Product::factory()->create(['status' => 'active'])->id,
            ])->id,
        ]);

        $payload = $this->invoicePayload((string) $customerA->id);
        $payload['subscription_id'] = $subscriptionB->id;

        $this->asUser($finance)->post(route('billing.invoices.store'), $payload)
            ->assertSessionHasErrors('subscription_id');
    }

    #[Test]
    public function customer_page_shows_financial_summary_only_for_permitted_users(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $support = $this->userWithRole('support_agent', 'cust-page-support@test.local');
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($finance)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertRedirect();
        $invoice = Invoice::query()->firstOrFail();

        $this->asUser($finance)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee($invoice->number);

        $this->asUser($support)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertDontSee($invoice->number);
    }

    #[Test]
    public function permission_matrix_enforced_for_invoices(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);

        $plain = $this->plainUser();
        $this->asUser($plain)->get(route('billing.invoices.index'))->assertStatus(403);
        $this->asUser($plain)->get(route('billing.invoices.create'))->assertStatus(403);
        $this->asUser($plain)->post(route('billing.invoices.store'), $this->invoicePayload((string) $customer->id))->assertStatus(403);

        $support = $this->userWithRole('support_agent', 'inv-support@test.local');
        $this->asUser($support)->get(route('billing.invoices.index'))->assertStatus(403);

        $manager = $this->userWithRole('operations_manager', 'inv-manager@test.local');
        $this->asUser($manager)->get(route('billing.invoices.index'))->assertOk();

        // الإدارة للمسؤول المالي فقط (ADR-020)
        $invoice = Invoice::factory()->issued()->create(['customer_id' => $customer->id]);
        $this->asUser($manager)->post(route('billing.invoices.issue', $invoice))->assertStatus(403);
        $this->asUser($manager)->post(route('billing.invoices.void', $invoice), ['reason' => 'x'])->assertStatus(403);

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->get(route('billing.invoices.index'))->assertOk();
        $this->asUser($finance)->get(route('billing.invoices.create'))->assertOk();
        $this->asUser($finance)->get(route('billing.invoices.show', $invoice))->assertOk();
    }
}
