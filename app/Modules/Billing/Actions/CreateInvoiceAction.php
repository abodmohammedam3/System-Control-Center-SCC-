<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Services\FinancialEventLogger;
use App\Modules\Billing\Services\InvoiceNumberService;
use App\Modules\Billing\Services\MoneyMath;
use App\Modules\Customers\Models\Customer;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Subscriptions\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * إنشاء فاتورة بمسودة وبنودها (خطة التنفيذ §4.6، آلة الحالة §7).
 * القواعد:
 * - البنود تُحسب خادمياً فقط (line_total لا يُقبل من العميل) وتقريب half-up للبند.
 * - رقم الفاتورة فريد سنوياً عبر InvoiceNumberService داخل المعاملة.
 * - الاشتراك المرتبط إن وجد يجب أن يعود للعميل نفسه (لا فاتورة لعميل باسم آخر).
 * - الإجمالي يجب أن يتجاوز الصفر.
 */
final class CreateInvoiceAction
{
    /**
     * @param  list<array{description: string, quantity: string|float|int, unit_price: string|float|int, discount?: string|float|int, tax_rate?: string|float|int, service_plan_id?: string|null}>  $items
     */
    public function __invoke(
        ?User $actor,
        Customer $customer,
        array $items,
        ?Subscription $subscription = null,
        ?Carbon $dueDate = null,
        ?string $currency = null,
        ?string $notes = null,
    ): Invoice {
        // عميل الاشتراك يصل عبر تثبيته — لا فاتورة لعميل باسم آخر
        if ($subscription !== null && (string) $subscription->installation->customer_id !== (string) $customer->id) {
            throw ValidationException::withMessages([
                'subscription_id' => __('billing.subscription_customer_mismatch'),
            ]);
        }

        $currency = strtoupper((string) ($currency ?? SettingsRepository::get('billing_default_currency', 'SAR')));

        return DB::transaction(function () use ($actor, $customer, $items, $subscription, $dueDate, $currency, $notes): Invoice {
            $number = InvoiceNumberService::next();

            $invoice = Invoice::query()->forceCreate([
                'number' => $number,
                'customer_id' => $customer->id,
                'subscription_id' => $subscription?->id,
                'status' => 'draft',
                'currency' => $currency,
                'due_date' => $dueDate?->copy()->utc(),
                'notes' => $notes,
            ]);

            $totals = $this->buildItems($invoice, $items);

            $invoice->forceFill([
                'subtotal' => $totals['subtotal'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
            ])->save();

            if (MoneyMath::compare($totals['total'], '0') !== 1) {
                // الإجمالي الصفري لا يمكن تحصيله — رفض داخل المعاملة يتراجع عن كل شيء
                throw ValidationException::withMessages([
                    'items' => __('billing.invoice_total_zero'),
                ]);
            }

            FinancialEventLogger::log('invoice', (string) $invoice->id, 'invoice_created', $actor, [
                'number' => $invoice->number,
                'customer_id' => $customer->id,
                'subscription_id' => $subscription?->id,
                'currency' => $currency,
                'subtotal' => $totals['subtotal'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'items_count' => count($items),
            ]);

            AuditLogger::log('billing.invoices.created', Invoice::class, (string) $invoice->id, null, [
                'number' => $invoice->number,
                'total' => $totals['total'],
                'currency' => $currency,
            ], ['customer' => $customer->name], request()?->ip(), request()?->userAgent(), null, $actor);

            return $invoice;
        });
    }

    /**
     * إنشاء بنود الفاتورة وحساب إجمالياتها خادمياً.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{subtotal: string, tax_total: string, total: string}
     */
    public function buildItems(Invoice $invoice, array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => __('billing.invoice_items_required'),
            ]);
        }

        $subtotal = '0';
        $taxTotal = '0';

        foreach (array_values($items) as $index => $input) {
            try {
                $quantity = MoneyMath::normalize((string) ($input['quantity'] ?? ''));
                $unitPrice = MoneyMath::normalize((string) ($input['unit_price'] ?? ''));
                $discount = MoneyMath::normalize((string) ($input['discount'] ?? '0'));
                $taxRate = MoneyMath::normalize((string) ($input['tax_rate'] ?? '0'));

                $line = MoneyMath::line($quantity, $unitPrice, $discount, $taxRate);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages([
                    "items.{$index}" => $exception->getMessage(),
                ]);
            }

            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'service_plan_id' => $input['service_plan_id'] ?? null,
                'description' => (string) $input['description'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'tax_rate' => $taxRate,
                'line_total' => $line['total'],
                'sort_order' => $index,
            ]);

            $subtotal = MoneyMath::add($subtotal, $line['net']);
            $taxTotal = MoneyMath::add($taxTotal, $line['tax']);
        }

        return [
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => MoneyMath::add($subtotal, $taxTotal),
        ];
    }
}
