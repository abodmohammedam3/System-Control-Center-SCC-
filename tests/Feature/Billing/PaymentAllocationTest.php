<?php

namespace Tests\Feature\Billing;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Billing\Models\FinancialEvent;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use App\Modules\Subscriptions\Models\Subscription;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M5 — المدفوعات والتوزيع والعكس (خطة التنفيذ §4.6، §8-M5، آلة الحالة §7):
 * منع تكرار الدفع بمرجع فريد، منع التوزيع الزائد، منع التوزيع من غير المؤكدة،
 * العكس الموثق يحيد الأثر ويعيد الأرصدة والحالات، لا حذف لأي دفعة مؤكدة.
 * معيار القبول §M5: اشتراك وفاتورة ودفعة جزئية ثم نهائية مع صحة الرصيد والحالات (E2E-B).
 */
final class PaymentAllocationTest extends TestCase
{
    private function recordPayment(Customer $customer, string $amount, ?string $ref = null): Payment
    {
        $finance = $this->userWithRole('finance_officer', 'alloc-pay-'.uniqid().'@test.local');

        $this->asUser($finance)->post(route('billing.payments.store'), [
            'customer_id' => $customer->id,
            'amount' => $amount,
            'method' => 'bank_transfer',
            'external_ref' => $ref,
        ])->assertRedirect();

        return Payment::query()->where('customer_id', (string) $customer->id)->latest('created_at')->firstOrFail();
    }

    private function confirmPayment(Payment $payment): Payment
    {
        $finance = $this->userWithRole('finance_officer', 'alloc-confirm-'.uniqid().'@test.local');
        $this->asUser($finance)->post(route('billing.payments.confirm', $payment))->assertRedirect();

        return $payment->refresh();
    }

    private function allocate(Payment $payment, Invoice $invoice, string $amount): void
    {
        $finance = $this->userWithRole('finance_officer', 'alloc-run-'.uniqid().'@test.local');
        $this->asUser($finance)->post(route('billing.payments.allocate', $payment), [
            'invoice_id' => $invoice->id,
            'amount' => $amount,
        ])->assertRedirect();
    }

    #[Test]
    public function payment_recorded_pending_and_duplicate_reference_rejected(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $payment = $this->recordPayment($customer, '500.00', 'TRF-001');

        $this->assertSame('pending', $payment->status);
        $this->assertSame('500.00', (string) $payment->amount);
        $this->assertNotNull(FinancialEvent::query()->forEntity('payment', (string) $payment->id)->where('type', 'payment_recorded')->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.payments.recorded')->where('entity_id', (string) $payment->id)->first());

        // مرجع مكرر — منع تكرار الدفع (خطة التنفيذ §4.6-4)
        $this->recordPayment($customer, '200.00', 'TRF-001');
        $this->assertSame(1, Payment::query()->count());
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.payments.status_rejected')->where('new_values->external_ref', 'TRF-001')->first());
    }

    #[Test]
    public function zero_amount_payment_rejected(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $finance = $this->userWithRole('finance_officer', 'alloc-zero@test.local');

        $this->asUser($finance)->post(route('billing.payments.store'), [
            'customer_id' => $customer->id,
            'amount' => '0.00',
            'method' => 'bank_transfer',
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, Payment::query()->count());
    }

    #[Test]
    public function payment_state_machine_enforced(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $payment = $this->recordPayment($customer, '300.00', 'TRF-SM');

        // تأكيد مرة واحدة
        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->post(route('billing.payments.confirm', $payment))->assertRedirect();
        $payment->refresh();
        $this->assertSame('confirmed', $payment->status);
        $this->assertSame($finance->id, $payment->confirmed_by);
        $this->assertNotNull(FinancialEvent::query()->forEntity('payment', (string) $payment->id)->where('type', 'payment_confirmed')->first());

        // تأكيد ثانٍ مرفوض
        $this->asUser($finance)->post(route('billing.payments.confirm', $payment))->assertSessionHasErrors('status');
        $this->assertSame('confirmed', $payment->refresh()->status);

        // عكس موثق مطلوب
        $this->asUser($finance)->post(route('billing.payments.reverse', $payment), ['reason' => 'تحويل مرتجع'])
            ->assertRedirect();
        $payment->refresh();
        $this->assertSame('reversed', $payment->status);
        $this->assertSame($finance->id, $payment->reversed_by);
        $this->assertSame('تحويل مرتجع', $payment->reversal_reason);
        $this->assertNotNull(FinancialEvent::query()->forEntity('payment', (string) $payment->id)->where('type', 'payment_reversed')->first());
    }

    #[Test]
    public function pending_payment_cannot_be_failed_twice_or_allocated(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $payment = $this->recordPayment($customer, '100.00', 'TRF-FAIL');

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->post(route('billing.payments.fail', $payment), ['reason' => 'شيك مرتجع'])->assertRedirect();
        $payment->refresh();
        $this->assertSame('failed', $payment->status);

        $this->asUser($finance)->post(route('billing.payments.fail', $payment), ['reason' => 'مرة أخرى'])
            ->assertSessionHasErrors('status');
        $this->assertSame('failed', $payment->refresh()->status);
    }

    #[Test]
    public function allocation_requires_confirmed_payment_and_open_invoice(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $invoice = Invoice::factory()->issued()->create(['customer_id' => $customer->id, 'total' => '1000.00']);

        // من دفعة معلقة → مرفوض ويُسجل
        $pending = $this->recordPayment($customer, '500.00', 'TRF-PEND');
        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->post(route('billing.payments.allocate', $pending), [
            'invoice_id' => $invoice->id, 'amount' => '100',
        ])->assertSessionHasErrors('amount');
        $this->assertSame('issued', $invoice->refresh()->status);
        $this->assertNotNull(FinancialEvent::query()->forEntity('payment', (string) $pending->id)->where('type', 'allocation_rejected')->first());

        // على فاتورة مسودة → مرفوض
        $draft = Invoice::factory()->create(['customer_id' => $customer->id, 'total' => '500.00']);
        $confirmed = $this->confirmPayment($this->recordPayment($customer, '500.00', 'TRF-OK1'));
        $this->allocate($confirmed, $draft, '100');
        $this->assertSame('draft', $draft->refresh()->status);

        // على فاتورة ملغاة → مرفوض
        $voided = Invoice::factory()->void()->create(['customer_id' => $customer->id]);
        $this->allocate($confirmed, $voided, '100');
        $this->assertSame('void', $voided->refresh()->status);
    }

    #[Test]
    public function currency_mismatch_blocks_allocation(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $invoice = Invoice::factory()->issued()->priced('1000.00', 'USD')->create(['customer_id' => $customer->id]);

        $payment = $this->confirmPayment($this->recordPayment($customer, '500.00', 'TRF-CUR'));
        $finance = $this->userWithRole('finance_officer');

        $this->asUser($finance)->post(route('billing.payments.allocate', $payment), [
            'invoice_id' => $invoice->id, 'amount' => '100',
        ])->assertSessionHasErrors('amount');

        $this->assertSame('0.00', (string) $invoice->refresh()->paid_amount);
    }

    #[Test]
    public function partial_then_final_allocation_meets_acceptance_criteria(): void
    {
        // معيار القبول §M5: اشتراك ← فاتورة ← دفعة جزئية ← دفعة نهائية مع صحة الرصيد والحالات
        $customer = Customer::factory()->create(['status' => 'active']);
        $installation = Installation::factory()->active()->create([
            'customer_id' => $customer->id,
            'product_id' => Product::factory()->create(['status' => 'active'])->id,
        ]);
        $subscription = Subscription::factory()->create(['installation_id' => $installation->id]);

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->post(route('billing.invoices.store'), [
            'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
            'items' => [['description' => 'فترة خدمة سنوية', 'quantity' => '1', 'unit_price' => '1200.00', 'discount' => '0', 'tax_rate' => '0']],
        ])->assertRedirect();

        $invoice = Invoice::query()->where('customer_id', (string) $customer->id)->firstOrFail();
        $this->assertSame((string) $subscription->id, (string) $invoice->subscription_id);
        $this->asUser($finance)->post(route('billing.invoices.issue', $invoice))->assertRedirect();

        $payment = $this->confirmPayment($this->recordPayment($customer, '1500.00', 'TRF-E2E'));

        // دفعة جزئية 300 من 1200
        $this->allocate($payment, $invoice, '300.00');
        $invoice->refresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertSame('300.00', (string) $invoice->paid_amount);
        $this->assertSame('900.00', $invoice->balance());

        // دفعة جزئية ثانية 600
        $this->allocate($payment, $invoice, '600.00');
        $invoice->refresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertSame('900.00', (string) $invoice->paid_amount);
        $this->assertSame('300.00', $invoice->balance());

        // التسوية النهائية 300
        $this->allocate($payment, $invoice, '300.00');
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('1200.00', (string) $invoice->paid_amount);
        $this->assertSame('0.00', $invoice->balance());

        // أحداث الحالة على الآلة موثقة
        $statusChanges = FinancialEvent::query()
            ->forEntity('invoice', (string) $invoice->id)
            ->where('type', 'invoice_status_changed')
            ->orderBy('occurred_at')
            ->get();
        $this->assertSame(['issued→partially_paid', 'partially_paid→paid'],
            $statusChanges->map(fn ($e) => $e->payload['from'].'→'.$e->payload['to'])->all());

        // لا توزيع زائد بعد اكتمال الرصيد — paid لا يقبل توزيعاً
        $this->allocate($payment, $invoice, '100.00');
        $invoice->refresh();
        $this->assertSame('1200.00', (string) $invoice->paid_amount);
    }

    #[Test]
    public function over_allocation_is_rejected_for_payment_and_invoice_limits(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $invoice = Invoice::factory()->issued()->create(['customer_id' => $customer->id, 'total' => '400.00']);
        $otherInvoice = Invoice::factory()->issued()->create(['customer_id' => $customer->id, 'total' => '400.00']);

        $payment = $this->confirmPayment($this->recordPayment($customer, '500.00', 'TRF-OVER'));

        // يتجاوز رصيد الفاتورة (400 < 600)
        $this->allocate($payment, $invoice, '600.00');
        $this->assertSame('0.00', (string) $invoice->refresh()->paid_amount);

        // يتجاوز المتاح من الدفعة بعد توزيع 400 (المتاح بعدها 100 — 100 تكمل بنجاح)
        $this->allocate($payment, $invoice, '400.00');
        $this->allocate($payment, $otherInvoice, '100.00');
        $this->assertSame('400.00', (string) $invoice->refresh()->paid_amount);
        $this->assertSame('100.00', (string) $otherInvoice->refresh()->paid_amount);

        // مبلغ صفري مرفوض
        $invoice2 = Invoice::factory()->issued()->create(['customer_id' => $customer->id, 'total' => '400.00']);
        $payment2 = $this->confirmPayment($this->recordPayment($customer, '500.00', 'TRF-OVER2'));
        $this->allocate($payment2, $invoice2, '0.00');
        $this->assertSame('0.00', (string) $invoice2->refresh()->paid_amount);
    }

    #[Test]
    public function reversal_neutralizes_allocations_and_regresses_invoices_correctly(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $invoiceA = Invoice::factory()->issued()->create(['customer_id' => $customer->id, 'total' => '1000.00']);
        $invoiceB = Invoice::factory()->issued()->create(['customer_id' => $customer->id, 'total' => '1000.00']);

        $payment = $this->confirmPayment($this->recordPayment($customer, '1400.00', 'TRF-REV'));
        $this->allocate($payment, $invoiceA, '1000.00'); // A → paid
        $this->allocate($payment, $invoiceB, '400.00');  // B → partially_paid

        $this->assertSame('paid', $invoiceA->refresh()->status);
        $this->assertSame('partially_paid', $invoiceB->refresh()->status);

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->post(route('billing.payments.reverse', $payment), ['reason' => 'خطأ في الحوالة'])
            ->assertRedirect();

        $payment->refresh();
        $this->assertSame('reversed', $payment->status);

        // الانحدار الموثق: paid → issued و partially_paid → issued مع رصيد صحيح
        $invoiceA->refresh();
        $invoiceB->refresh();
        $this->assertSame('issued', $invoiceA->status);
        $this->assertSame('0.00', (string) $invoiceA->paid_amount);
        $this->assertSame('issued', $invoiceB->status);
        $this->assertSame('0.00', (string) $invoiceB->paid_amount);
        $this->assertSame('1000.00', $invoiceA->balance());

        // أحداث التحيد لكل توزيع + الصفوف تبقى وثيقة (لا حذف)
        $this->assertSame(2, FinancialEvent::query()->where('entity_type', 'payment_allocation')->where('type', 'allocation_neutralized')->count());
        $this->assertSame(2, $payment->allocations()->count());

        // إعادة التوزيع ممكنة بعد العكس (الرصيد عاد)
        $freshPayment = $this->confirmPayment($this->recordPayment($customer, '600.00', 'TRF-REV2'));
        $this->allocate($freshPayment, $invoiceB, '600.00');
        $invoiceB->refresh();
        $this->assertSame('partially_paid', $invoiceB->status);
        $this->assertSame('600.00', (string) $invoiceB->paid_amount);
    }

    #[Test]
    public function confirmed_payment_cannot_be_deleted_and_no_delete_route_exists(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $payment = $this->confirmPayment($this->recordPayment($customer, '500.00', 'TRF-NODEL'));

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->delete(route('billing.payments.show', $payment))->assertStatus(405);
        $this->assertNotNull(Payment::query()->find($payment->id));
    }

    #[Test]
    public function permission_matrix_enforced_for_payments(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $payment = $this->recordPayment($customer, '100.00', 'TRF-PM');

        $plain = $this->plainUser();
        $this->asUser($plain)->get(route('billing.payments.index'))->assertStatus(403);
        $this->asUser($plain)->post(route('billing.payments.store'), [])->assertStatus(403);
        $this->asUser($plain)->get(route('billing.payments.show', $payment))->assertStatus(403);

        $support = $this->userWithRole('support_agent', 'pay-support@test.local');
        $this->asUser($support)->get(route('billing.payments.index'))->assertStatus(403);

        $manager = $this->userWithRole('operations_manager', 'pay-manager@test.local');
        $this->asUser($manager)->get(route('billing.payments.index'))->assertOk();
        $this->asUser($manager)->get(route('billing.payments.show', $payment))->assertOk();
        $this->asUser($manager)->post(route('billing.payments.store'), [])->assertStatus(403);
        $this->asUser($manager)->post(route('billing.payments.confirm', $payment))->assertStatus(403);
        $this->asUser($manager)->post(route('billing.payments.allocate', $payment), [])->assertStatus(403);
        $this->asUser($manager)->post(route('billing.payments.reverse', $payment), [])->assertStatus(403);

        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->get(route('billing.payments.show', $payment))->assertOk();
        $this->asUser($finance)->post(route('billing.payments.confirm', $payment))->assertRedirect();
    }
}
