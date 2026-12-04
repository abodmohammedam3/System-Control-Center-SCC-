<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\MoneyMath;
use App\Modules\Subscriptions\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعديل فاتورة مسودة — بنودها وإعداداتها فقط (خطة التنفيذ §4.6).
 * الفاتورة الصادرة أو المؤسدلة لا تعدل (وثيقة مالية صادرة)، والرفض
 * يُسجل خارج معاملة العملية الرافضة (نمط SCC-ADR-019-10).
 */
final class UpdateInvoiceAction
{
    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function __invoke(
        ?User $actor,
        Invoice $invoice,
        array $items,
        ?Subscription $subscription = null,
        ?Carbon $dueDate = null,
        ?string $notes = null,
    ): Invoice {
        if ($invoice->status !== 'draft') {
            FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_status_rejected', $actor, [
                'operation' => 'update',
                'status' => $invoice->status,
                'reason' => 'الفواتير الصادرة لا تعدل — العكس عبر void بضوابط',
            ]);

            AuditLogger::log('billing.invoices.status_rejected', Invoice::class, (string) $invoice->id, null, [
                'operation' => 'update',
                'status' => $invoice->status,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('billing.invoice_immutable_issued'),
            ]);
        }

        if ($subscription !== null && (string) $subscription->installation->customer_id !== (string) $invoice->customer_id) {
            throw ValidationException::withMessages([
                'subscription_id' => __('billing.subscription_customer_mismatch'),
            ]);
        }

        return DB::transaction(function () use ($actor, $invoice, $items, $subscription, $dueDate, $notes): Invoice {
            $old = $invoice->only(['subscription_id', 'due_date', 'notes', 'subtotal', 'tax_total', 'total']);

            // البنود تستبدل كاملة — المسودة ليست وثيقة مالية صادرة بعد
            $invoice->items()->delete();

            $totals = app(CreateInvoiceAction::class)->buildItems($invoice, $items);

            $invoice->forceFill([
                'subscription_id' => $subscription?->id,
                'due_date' => $dueDate?->copy()->utc(),
                'notes' => $notes,
                'subtotal' => $totals['subtotal'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
            ])->save();

            if (MoneyMath::compare($totals['total'], '0') !== 1) {
                throw ValidationException::withMessages([
                    'items' => __('billing.invoice_total_zero'),
                ]);
            }

            FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_updated', $actor, [
                'old' => $old,
                'new' => $invoice->only(['subscription_id', 'due_date', 'notes', 'subtotal', 'tax_total', 'total']),
            ]);

            AuditLogger::log('billing.invoices.updated', Invoice::class, (string) $invoice->id, $old, $invoice->only(['subscription_id', 'due_date', 'notes', 'subtotal', 'tax_total', 'total']), null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $invoice;
        });
    }
}
