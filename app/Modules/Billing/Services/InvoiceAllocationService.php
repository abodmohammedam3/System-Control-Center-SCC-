<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;

/**
 * خدمة مالية مساعدة: إعادة حساب رصيد الفاتورة وحالة الآلة من التوزيعات
 * (خطة التنفيذ §4.6، آلة الحالة §7 + استثناء الانحدار الموثق ADR-020).
 * المحصل = مجموع توزيعات الدفعات المؤكدة فقط (المعكوسة والفاشلة والمعلقة
 * لا تحسب) — فالعكس يلغي الأثر تلقائياً دون حذف الصفوف.
 */
final class InvoiceAllocationService
{
    /** المحصل الفعلي من توزيعات الدفعات المؤكدة. */
    public static function allocatedAmount(Invoice $invoice): string
    {
        $sum = $invoice->allocations()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payments.status', 'confirmed')
            ->sum('payment_allocations.amount');

        return MoneyMath::normalize((string) $sum);
    }

    /**
     * إعادة حساب paid_amount واستنباط الحالة المخزنة من الرصيد.
     * يُنادى داخل معاملة العملية مع قفل صف الفاتورة (lockForUpdate في المنادي).
     *
     * @return array{from: string, to: string, paid_amount: string}
     */
    public static function recalculate(Invoice $invoice): array
    {
        $from = $invoice->status;
        $paid = self::allocatedAmount($invoice);
        $invoice->paid_amount = $paid;

        $to = $from;

        if (in_array($from, ['issued', 'partially_paid', 'paid'], true)) {
            if (MoneyMath::compare($paid, (string) $invoice->total) === 0) {
                $to = 'paid';
            } elseif (MoneyMath::compare($paid, '0') === 1) {
                $to = 'partially_paid';
            } else {
                $to = 'issued';
            }
        }

        if ($to !== $from && ! in_array($to, Invoice::TRANSITIONS[$from] ?? [], true)) {
            // لا يوجد مسار معتمد للانحدار هنا — حالة قاعدة لا يفترض الوصول إليها؛
            // نُبقي الحالة السابقة ونصحح المحصل فقط (الأموال دائماً صحيحة)
            $invoice->forceFill(['paid_amount' => $paid])->save();

            return ['from' => $from, 'to' => $from, 'paid_amount' => $paid];
        }

        $invoice->forceFill(['status' => $to, 'paid_amount' => $paid])->save();

        return ['from' => $from, 'to' => $to, 'paid_amount' => $paid];
    }
}
