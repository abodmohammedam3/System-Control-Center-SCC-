<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\FinancialEventLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء (void) فاتورة بضوابط — خطة التنفيذ §4.6-3 «لا تحذف فاتورة صادرة؛
 * استخدم void موثقاً». المسموح: draft وissued بلا توزيعات. الفاتورة المؤسدلة
 * جزئياً ترفض حتى تُعكس دفعاتها أولاً، وvoid نهائي لا رجوع منه.
 */
final class VoidInvoiceAction
{
    public function __invoke(?User $actor, Invoice $invoice, string $reason): Invoice
    {
        $from = $invoice->status;

        if (! in_array('void', Invoice::TRANSITIONS[$from] ?? [], true)) {
            $this->reject($actor, $invoice, 'void', "انتقال غير مسجل من {$from}");

            throw ValidationException::withMessages([
                'status' => __('billing.status_transition_rejected', ['from' => $from, 'to' => 'void']),
            ]);
        }

        $allocated = (float) $invoice->allocations()->sum('amount');

        if ($allocated > 0.0) {
            $this->reject($actor, $invoice, 'void', 'توجد توزيعات مدفوعات نشطة — عكس الدفعات أولاً');

            throw ValidationException::withMessages([
                'status' => __('billing.invoice_void_blocked_allocations'),
            ]);
        }

        return DB::transaction(function () use ($actor, $invoice, $from, $reason): Invoice {
            $invoice->forceFill([
                'status' => 'void',
                'voided_at' => now(),
                'void_reason' => $reason,
            ])->save();

            FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_voided', $actor, [
                'number' => $invoice->number,
                'from' => $from,
                'reason' => $reason,
            ]);

            AuditLogger::log('billing.invoices.voided', Invoice::class, (string) $invoice->id, ['status' => $from], ['status' => 'void', 'reason' => $reason], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $invoice;
        });
    }

    private function reject(?User $actor, Invoice $invoice, string $operation, string $reason): void
    {
        // سجل الرفض خارج معاملة العملية الرافضة يبقى بعدها (نمط SCC-ADR-019-10)
        FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_status_rejected', $actor, [
            'operation' => $operation,
            'status' => $invoice->status,
            'reason' => $reason,
        ]);

        AuditLogger::log('billing.invoices.status_rejected', Invoice::class, (string) $invoice->id, null, [
            'operation' => $operation,
            'status' => $invoice->status,
        ], null, request()?->ip(), request()?->userAgent(), null, $actor);
    }
}
