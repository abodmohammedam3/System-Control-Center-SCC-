<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\InvoiceAllocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * عكس دفعة مؤكدة — خطة التنفيذ §4.6-3 «confirmed → reversed عبر عملية موثقة
 * لا بالحذف»، و§M5 «العكس/الإلغاء المنضبط». أثر التوزيعات يُحال موثقاً:
 * كل توزيع يحصل على حدث allocation_neutralized، وكل فاتورة متأثرة يعاد
 * حساب رصيدها وحالتها (الانحدار paid → partially_paid/issued استثناء موثق).
 */
final class ReversePaymentAction
{
    public function __invoke(?User $actor, Payment $payment, string $reason): Payment
    {
        $from = $payment->status;

        if (! in_array('reversed', Payment::TRANSITIONS[$from] ?? [], true)) {
            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_status_rejected', $actor, [
                'operation' => 'reverse',
                'from' => $from,
                'reason' => 'انتقال غير مسجل في آلة الحالة',
            ]);

            AuditLogger::log('billing.payments.status_rejected', Payment::class, (string) $payment->id, null, [
                'operation' => 'reverse',
                'from' => $from,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('billing.status_transition_rejected', ['from' => $from, 'to' => 'reversed']),
            ]);
        }

        return DB::transaction(function () use ($actor, $payment, $from, $reason): Payment {
            $affectedInvoices = [];

            $payment->lockForUpdate();
            $payment->refresh();

            // الحالة أولاً — إعادة حساب الأرصدة تستثني الدفعات غير المؤكدة
            $payment->forceFill([
                'status' => 'reversed',
                'reversed_at' => now(),
                'reversed_by' => $actor?->getAuthIdentifier(),
                'reversal_reason' => $reason,
            ])->save();

            foreach ($payment->allocations()->orderBy('created_at')->get() as $allocation) {
                $invoice = Invoice::query()->whereKey($allocation->invoice_id)->lockForUpdate()->firstOrFail();
                $result = InvoiceAllocationService::recalculate($invoice);

                FinancialEventLogger::log('payment_allocation', (string) $allocation->id, 'allocation_neutralized', $actor, [
                    'payment_id' => $payment->id,
                    'invoice_id' => $invoice->id,
                    'amount' => $allocation->amount,
                    'reason' => $reason,
                    'invoice_status_from' => $result['from'],
                    'invoice_status_to' => $result['to'],
                ]);

                $affectedInvoices[] = [
                    'invoice_id' => $invoice->id,
                    'number' => $invoice->number,
                    'from' => $result['from'],
                    'to' => $result['to'],
                    'paid_amount' => $result['paid_amount'],
                ];
            }

            FinancialEventLogger::log('payment', (string) $payment->id, 'payment_reversed', $actor, [
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'from' => $from,
                'reason' => $reason,
                'affected_invoices' => $affectedInvoices,
            ]);

            AuditLogger::log('billing.payments.reversed', Payment::class, (string) $payment->id, ['status' => $from], ['status' => 'reversed', 'reason' => $reason, 'affected_invoices' => count($affectedInvoices)], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $payment;
        });
    }
}
