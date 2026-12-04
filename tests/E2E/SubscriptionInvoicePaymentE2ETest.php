<?php

namespace Tests\E2E;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Billing\Models\FinancialEvent;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Subscriptions\Models\Subscription;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * E2E-B — الاشتراك والفاتورة (خطة التنفيذ §9.2-B):
 * «إنشاء اشتراك وفاتورة، دفعة جزئية، التحقق من الرصيد، دفعة نهائية، التحقق من
 * Paid، مراجعة أثر التجديد على الترخيص» — حساب خادمي بالـ bcmath DECIMAL
 * وقيود مالية موثقة في السجل المالي.
 */
final class SubscriptionInvoicePaymentE2ETest extends TestCase
{
    #[Test]
    public function subscription_then_invoice_paid_in_two_installments_then_license_renewal(): void
    {
        $installation = Installation::factory()->active()->create();
        $customer = $installation->customer;

        // ─── 1) الاشتراك عبر المسار الفعلي ────────────────────────────────
        $finance = $this->userWithRole('finance_officer', 'e2e-finance@test.local');

        $this->asUser($finance)->post(route('subscriptions.store', $installation), [
            'period_start' => now()->utc()->format('Y-m-d\TH:i'),
            'period_end' => now()->utc()->addYear()->format('Y-m-d\TH:i'),
            'external_ref' => 'PO-E2E-2026-042',
        ])->assertRedirect();

        $subscription = Subscription::query()->where('installation_id', $installation->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('PO-E2E-2026-042', $subscription->external_ref);

        // ─── 2) فاتورة ببنود محسوبة خادمياً ثم صرفها ──────────────────────
        // البند الوحيد: 1×1200 بدون ضريبة → total = 1200.00
        $this->asUser($finance)->post(route('billing.invoices.store'), [
            'customer_id' => (string) $customer->id,
            'due_date' => now()->utc()->addDays(30)->toDateString(),
            'items' => [
                ['description' => 'اشتراك سنوي — E2E', 'quantity' => '1', 'unit_price' => '1200.00', 'discount' => '0', 'tax_rate' => '0'],
            ],
        ])->assertRedirect();

        $invoice = Invoice::query()->where('customer_id', (string) $customer->id)->firstOrFail();
        $this->assertSame('1200.00', (string) $invoice->total);
        $this->assertSame('draft', $invoice->status);

        $this->asUser($finance)->post(route('billing.invoices.issue', $invoice))->assertRedirect();
        $this->assertSame('issued', $invoice->refresh()->status);

        // ─── 3) دفعة جزئية 700 وتخصيصها — الرصيد 500 ─────────────────────
        $this->asUser($finance)->post(route('billing.payments.store'), [
            'customer_id' => (string) $customer->id,
            'amount' => '700.00',
            'method' => 'bank_transfer',
            'external_ref' => 'TRF-E2E-PART-1',
        ])->assertRedirect();

        $payment = Payment::query()->where('external_ref', 'TRF-E2E-PART-1')->firstOrFail();
        $this->asUser($finance)->post(route('billing.payments.confirm', $payment))->assertRedirect();

        $this->asUser($finance)->post(route('billing.payments.allocate', $payment->refresh()), [
            'invoice_id' => $invoice->id,
            'amount' => '700.00',
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertSame('700.00', (string) $invoice->paid_amount);
        $this->assertSame('500.00', $invoice->balance());

        // ─── 4) الدفعة النهائية 500 → paid بلا رصيد ──────────────────────
        $this->asUser($finance)->post(route('billing.payments.store'), [
            'customer_id' => (string) $customer->id,
            'amount' => '500.00',
            'method' => 'bank_transfer',
            'external_ref' => 'TRF-E2E-FINAL-1',
        ])->assertRedirect();

        $final = Payment::query()->where('external_ref', 'TRF-E2E-FINAL-1')->firstOrFail();
        $this->asUser($finance)->post(route('billing.payments.confirm', $final))->assertRedirect();

        $this->asUser($finance)->post(route('billing.payments.allocate', $final->refresh()), [
            'invoice_id' => $invoice->id,
            'amount' => '500.00',
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('1200.00', (string) $invoice->paid_amount);
        $this->assertSame('0.00', $invoice->balance());

        // آلة الحالة موثقة في السجل المالي
        $statusChanges = FinancialEvent::query()
            ->forEntity('invoice', (string) $invoice->id)
            ->where('type', 'invoice_status_changed')
            ->orderBy('occurred_at')
            ->pluck('payload')
            ->all();

        $transitions = array_map(
            static fn ($payload) => $payload['from'].'→'.$payload['to'],
            $statusChanges,
        );

        $this->assertSame(['issued→partially_paid', 'partially_paid→paid'], array_values($transitions));

        // ─── 5) أثر التجديد على الترخيص — فترة ممتدة وإصدار أعلى ─────────
        $license = License::factory()->active()->create(['installation_id' => $installation->id]);
        $manager = $this->userWithRole('operations_manager', 'e2e-ops-renew@test.local');

        $oldEndsAt = $license->ends_at->copy();
        $versionBefore = $license->version;

        $this->asUser($manager)->post(route('licenses.renew', $license), [
            'duration_days' => 365,
            'reason' => 'تجديد بعد سداد الفاتورة 1200.00 بالكامل',
        ])->assertRedirect();

        $license->refresh();
        $this->assertGreaterThan($versionBefore, $license->version);
        $this->assertTrue($license->ends_at->gt($oldEndsAt));
        $this->assertNotNull(
            AuditLog::query()->where('action', 'licenses.renewed')->where('entity_id', (string) $license->id)->first(),
        );

        // ─── 6) دفعة بمرجع مكرر مرفوض — منع تكرار الدفع (§4.6-4) ─────────
        $this->asUser($finance)->post(route('billing.payments.store'), [
            'customer_id' => (string) $customer->id,
            'amount' => '100.00',
            'method' => 'bank_transfer',
            'external_ref' => 'TRF-E2E-PART-1',
        ])->assertRedirect();

        $this->assertSame(2, Payment::query()->where('customer_id', (string) $customer->id)->count());
    }
}
