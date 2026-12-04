<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\FinancialEventLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * صرف الفاتورة: draft → issued (آلة الحالة §7). الفاتورة الصادرة وثيقة
 * مالية لا تعدل بنودها ولا تحذف — الإلغاء اللاحق عبر VoidInvoiceAction بضوابط.
 */
final class IssueInvoiceAction
{
    public function __invoke(?User $actor, Invoice $invoice): Invoice
    {
        $from = $invoice->status;

        if (! in_array('issued', Invoice::TRANSITIONS[$from] ?? [], true)) {
            FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_status_rejected', $actor, [
                'operation' => 'issue',
                'from' => $from,
                'reason' => 'انتقال غير مسجل في آلة الحالة',
            ]);

            AuditLogger::log('billing.invoices.status_rejected', Invoice::class, (string) $invoice->id, null, [
                'operation' => 'issue',
                'from' => $from,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('billing.status_transition_rejected', ['from' => $from, 'to' => 'issued']),
            ]);
        }

        return DB::transaction(function () use ($actor, $invoice, $from): Invoice {
            $invoice->forceFill([
                'status' => 'issued',
                'issued_at' => now(),
                'issued_by' => $actor?->getAuthIdentifier(),
            ])->save();

            FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_issued', $actor, [
                'number' => $invoice->number,
                'from' => $from,
                'total' => $invoice->total,
                'currency' => $invoice->currency,
            ]);

            AuditLogger::log('billing.invoices.issued', Invoice::class, (string) $invoice->id, ['status' => $from], ['status' => 'issued', 'total' => $invoice->total], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $invoice;
        });
    }
}
