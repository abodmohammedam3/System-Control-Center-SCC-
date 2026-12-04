<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * تقارير التحصيل والإيرادات والمستحقات (خطة التنفيذ §8-M5 «تقارير التحصيل
 * والإيرادات»). استعلامات مجمعة فقط بلا N+1، والفترة اختيارية على تاريخ الصرف.
 */
final class BillingReportController
{
    public function index(Request $request): View
    {
        $from = $request->filled('from') ? Carbon::parse((string) $request->input('from'))->startOfDay()->utc() : null;
        $to = $request->filled('to') ? Carbon::parse((string) $request->input('to'))->endOfDay()->utc() : null;

        // الإجماليات للفواتير الفعلية فقط (صادرة/مسددة جزئياً/مسددة) —
        // المسودات غير مفوترة والملغاة بلا أثر مالي (خطة التنفيذ §4.6)
        $invoices = Invoice::query()
            ->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->when($from !== null, fn ($query) => $query->where('issued_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('issued_at', '<=', $to));

        // الإجماليات لكل عملة — لا تحويل عملات في v1 (ADR-020)
        $byCurrency = (clone $invoices)
            ->selectRaw('currency, COUNT(*) as invoices_count, SUM(total) as billed, SUM(paid_amount) as collected, SUM(total - paid_amount) as outstanding')
            ->groupBy('currency')
            ->get();

        $voided = Invoice::query()
            ->where('status', 'void')
            ->when($from !== null, fn ($query) => $query->where('issued_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('issued_at', '<=', $to))
            ->count();

        $invoicesCount = (clone $invoices)->count();

        $overdue = Invoice::query()
            ->overdue()
            ->with('customer:id,name')
            ->orderBy('due_date')
            ->limit(50)
            ->get();

        $recentPayments = Payment::query()
            ->with('customer:id,name')
            ->when($from !== null, fn ($query) => $query->where('paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('paid_at', '<=', $to))
            ->latest('paid_at')
            ->limit(20)
            ->get();

        return view('billing.reports.index', [
            'byCurrency' => $byCurrency,
            'overdue' => $overdue,
            'recentPayments' => $recentPayments,
            'invoicesCount' => $invoicesCount,
            'voidedCount' => $voided,
            'filterFrom' => $from,
            'filterTo' => $to,
        ]);
    }
}
