<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\InvoiceAllocationService;
use App\Modules\Billing\Services\MoneyMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * توزيع دفعة مؤكدة على فاتورة — خطة التنفيذ §4.6-5 «لا تسمح بتوزيع دفع
 * بأكثر من المبلغ المتاح». القيود:
 * - الدفعة confirmed فقط، والفاتورة issued/partially_paid برصيد موجب.
 * - تطابق العملة (لا تحويل عملات في v1 — ADR-020).
 * - المبلغ ≤ المتاح من الدفعة و≤ رصيد الفاتورة، والمبلغ موجب.
 * الرفض يُسجل خارج معاملة العملية الرافضة (نمط SCC-ADR-019-10) — الفحوص تحت
 * القفل داخل المعاملة ترمي استثناء علامة، والحدث والتدقيق يُكتبان بعدها.
 */
final class AllocatePaymentAction
{
    public function __invoke(?User $actor, Payment $payment, Invoice $invoice, string $amount): PaymentAllocation
    {
        $normalized = MoneyMath::normalize($amount);

        if (MoneyMath::compare($normalized, '0') !== 1) {
            $this->reject($actor, $payment, $invoice, 'allocation_amount_positive');
        }

        try {
            $allocation = DB::transaction(function () use ($actor, $payment, $invoice, $normalized): PaymentAllocation {
                $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                $lockedInvoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->status !== 'confirmed') {
                    throw new AllocationRejectedException('allocation_payment_not_confirmed');
                }

                if (! in_array($lockedInvoice->status, Invoice::ALLOCATABLE, true)) {
                    throw new AllocationRejectedException('allocation_invoice_not_open');
                }

                if ($lockedPayment->currency !== $lockedInvoice->currency) {
                    throw new AllocationRejectedException('allocation_currency_mismatch');
                }

                if (MoneyMath::compare($normalized, $lockedPayment->unallocatedAmount()) === 1) {
                    throw new AllocationRejectedException('allocation_exceeds_payment_available');
                }

                if (MoneyMath::compare($normalized, $lockedInvoice->balance()) === 1) {
                    throw new AllocationRejectedException('allocation_exceeds_invoice_balance');
                }

                $allocation = PaymentAllocation::query()->forceCreate([
                    'payment_id' => $lockedPayment->id,
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => $normalized,
                    'allocated_by' => $actor?->getAuthIdentifier(),
                ]);

                $result = InvoiceAllocationService::recalculate($lockedInvoice);

                FinancialEventLogger::log('payment_allocation', (string) $allocation->id, 'allocation_created', $actor, [
                    'payment_id' => $lockedPayment->id,
                    'invoice_id' => $lockedInvoice->id,
                    'invoice_number' => $lockedInvoice->number,
                    'amount' => $normalized,
                    'invoice_status_from' => $result['from'],
                    'invoice_status_to' => $result['to'],
                    'invoice_paid_amount' => $result['paid_amount'],
                ]);

                if ($result['to'] !== $result['from']) {
                    FinancialEventLogger::log('invoice', (string) $lockedInvoice->id, 'invoice_status_changed', $actor, [
                        'number' => $lockedInvoice->number,
                        'from' => $result['from'],
                        'to' => $result['to'],
                        'paid_amount' => $result['paid_amount'],
                        'payment_id' => $lockedPayment->id,
                    ]);
                }

                AuditLogger::log('billing.payments.allocated', PaymentAllocation::class, (string) $allocation->id, null, [
                    'payment_id' => $lockedPayment->id,
                    'invoice_id' => $lockedInvoice->id,
                    'invoice_number' => $lockedInvoice->number,
                    'amount' => $normalized,
                    'invoice_status' => $result['to'],
                ], null, request()?->ip(), request()?->userAgent(), null, $actor);

                return $allocation;
            });
        } catch (AllocationRejectedException $exception) {
            $this->reject($actor, $payment, $invoice, $exception->reason);
        }

        return $allocation;
    }

    /** سجل الرفض خارج معاملة العملية الرافضة يبقى بعدها (نمط SCC-ADR-019-10). */
    private function reject(?User $actor, Payment $payment, Invoice $invoice, string $reason): never
    {
        FinancialEventLogger::log('payment', (string) $payment->id, 'allocation_rejected', $actor, [
            'invoice_id' => $invoice->id,
            'payment_status' => $payment->status,
            'invoice_status' => $invoice->status,
            'reason' => $reason,
        ]);

        AuditLogger::log('billing.allocations.rejected', Payment::class, (string) $payment->id, null, [
            'invoice_id' => $invoice->id,
            'reason' => $reason,
        ], null, request()?->ip(), request()?->userAgent(), null, $actor);

        throw ValidationException::withMessages([
            'amount' => __('billing.'.$reason),
        ]);
    }
}

/** استثناء علامة داخلي: رفض تحت القفل يتصدى خارج المعاملة ليكتب سجله. */
final class AllocationRejectedException extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
