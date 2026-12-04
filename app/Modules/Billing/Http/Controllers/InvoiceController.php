<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\CreateInvoiceAction;
use App\Modules\Billing\Actions\IssueInvoiceAction;
use App\Modules\Billing\Actions\UpdateInvoiceAction;
use App\Modules\Billing\Actions\VoidInvoiceAction;
use App\Modules\Billing\Http\Requests\StoreInvoiceRequest;
use App\Modules\Billing\Http\Requests\UpdateInvoiceRequest;
use App\Modules\Billing\Http\Requests\VoidInvoiceRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\ServicePlan;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Subscriptions\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * الفواتير وبنودها (خطة التنفيذ §4.6، آلة الحالة §7) — لا مسارات حذف؛
 * الإلغاء عبر void بضوابط، والصرف يجعل الفاتورة وثيقة غير قابلة للتعديل.
 */
final class InvoiceController
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $overdueOnly = $request->boolean('overdue');

        $invoices = Invoice::query()
            ->with(['customer', 'subscription'])
            ->when($status !== '' && in_array($status, Invoice::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($overdueOnly, fn ($query) => $query->overdue())
            ->when($request->filled('customer_id'), fn ($query) => $query->where('customer_id', (string) $request->input('customer_id')))
            ->when($request->filled('q'), fn ($query) => $query->where('number', 'like', '%'.$request->string('q').'%'))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('billing.invoices.index', [
            'invoices' => $invoices,
            'filterStatus' => $status,
            'overdueOnly' => $overdueOnly,
        ]);
    }

    public function create(Request $request): View
    {
        $customer = $request->filled('customer_id')
            ? Customer::query()->findOrFail((string) $request->input('customer_id'))
            : null;

        return view('billing.invoices.create', [
            'customer' => $customer,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            // اشتراكات العميل عبر تثبيتاته — ربط الفاتورة بفترة الخدمة (E2E-B)
            'subscriptions' => $customer !== null
                ? Subscription::query()
                    ->whereIn('installation_id', Installation::query()->where('customer_id', $customer->id)->select('id'))
                    ->orderBy('period_end', 'desc')
                    ->get(['id', 'installation_id', 'period_start', 'period_end'])
                : collect(),
            'plans' => ServicePlan::query()->whereIn('status', ['draft', 'active'])->orderBy('name')->get(),
        ]);
    }

    public function store(StoreInvoiceRequest $request, CreateInvoiceAction $action): RedirectResponse
    {
        $customer = Customer::query()->findOrFail((string) $request->input('customer_id'));
        $subscription = $request->filled('subscription_id')
            ? Subscription::query()->findOrFail((string) $request->input('subscription_id'))
            : null;

        $invoice = $action(
            $request->user(),
            $customer,
            $this->itemsFrom($request),
            $subscription,
            $request->filled('due_date') ? Carbon::parse((string) $request->input('due_date')) : null,
            $request->input('currency'),
            $request->input('notes'),
        );

        return redirect()
            ->route('billing.invoices.show', $invoice)
            ->with('status', __('billing.invoice_created'));
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['customer', 'subscription.installation', 'items.servicePlan', 'issuer']);

        return view('billing.invoices.show', [
            'invoice' => $invoice,
            'items' => $invoice->items,
            'allocations' => $invoice->allocations()->with('payment')->latest('created_at')->get(),
            'events' => $invoice->events()->limit(50)->get(),
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        abort_unless($invoice->status === 'draft', 403);

        $invoice->load(['customer', 'items']);

        return view('billing.invoices.edit', [
            'invoice' => $invoice,
            'subscriptions' => Subscription::query()
                ->whereIn('installation_id', Installation::query()->where('customer_id', $invoice->customer_id)->select('id'))
                ->orderBy('period_end', 'desc')
                ->get(['id', 'installation_id', 'period_start', 'period_end']),
            'plans' => ServicePlan::query()->whereIn('status', ['draft', 'active'])->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice, UpdateInvoiceAction $action): RedirectResponse
    {
        $subscription = $request->filled('subscription_id')
            ? Subscription::query()->findOrFail((string) $request->input('subscription_id'))
            : null;

        $action(
            $request->user(),
            $invoice,
            $this->itemsFrom($request),
            $subscription,
            $request->filled('due_date') ? Carbon::parse((string) $request->input('due_date')) : null,
            $request->input('notes'),
        );

        return redirect()
            ->route('billing.invoices.show', $invoice)
            ->with('status', __('billing.invoice_updated'));
    }

    public function issue(Request $request, Invoice $invoice, IssueInvoiceAction $action): RedirectResponse
    {
        $action($request->user(), $invoice);

        return back()->with('status', __('billing.invoice_issued'));
    }

    public function void(VoidInvoiceRequest $request, Invoice $invoice, VoidInvoiceAction $action): RedirectResponse
    {
        $action($request->user(), $invoice, (string) $request->input('reason'));

        return back()->with('status', __('billing.invoice_voided'));
    }

    /**
     * استخراج بنود الفاتورة من الطلب — line_total لا يُقبل من العميل إطلاقاً.
     *
     * @return list<array<string, mixed>>
     */
    private function itemsFrom(StoreInvoiceRequest|UpdateInvoiceRequest $request): array
    {
        $items = [];

        foreach ((array) $request->input('items', []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $items[] = [
                'description' => (string) ($item['description'] ?? ''),
                'quantity' => (string) ($item['quantity'] ?? '0'),
                'unit_price' => (string) ($item['unit_price'] ?? '0'),
                'discount' => (string) ($item['discount'] ?? '0'),
                'tax_rate' => (string) ($item['tax_rate'] ?? '0'),
                'service_plan_id' => filled($item['service_plan_id'] ?? null) ? (string) $item['service_plan_id'] : null,
            ];
        }

        return $items;
    }
}
