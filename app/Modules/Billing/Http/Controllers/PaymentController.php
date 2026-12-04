<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\AllocatePaymentAction;
use App\Modules\Billing\Actions\ConfirmPaymentAction;
use App\Modules\Billing\Actions\FailPaymentAction;
use App\Modules\Billing\Actions\RecordPaymentAction;
use App\Modules\Billing\Actions\ReversePaymentAction;
use App\Modules\Billing\Http\Requests\AllocatePaymentRequest;
use App\Modules\Billing\Http\Requests\PaymentReasonRequest;
use App\Modules\Billing\Http\Requests\StorePaymentRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Customers\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * تسجيل المدفوعات وتوزيعها (خطة التنفيذ §4.6) — آلة الحالة §7:
 * pending → confirmed/failed؛ confirmed → reversed موثق لا بالحذف.
 */
final class PaymentController
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $payments = Payment::query()
            ->with('customer')
            ->when($status !== '' && in_array($status, Payment::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($request->filled('customer_id'), fn ($query) => $query->where('customer_id', (string) $request->input('customer_id')))
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($q) => $q
                ->where('external_ref', 'like', '%'.$request->string('q').'%')
                ->orWhere('method', 'like', '%'.$request->string('q').'%')))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('billing.payments.index', [
            'payments' => $payments,
            'filterStatus' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $customer = $request->filled('customer_id')
            ? Customer::query()->findOrFail((string) $request->input('customer_id'))
            : null;

        return view('billing.payments.create', [
            'customer' => $customer,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'methods' => Payment::METHODS,
        ]);
    }

    public function store(StorePaymentRequest $request, RecordPaymentAction $action): RedirectResponse
    {
        $customer = Customer::query()->findOrFail((string) $request->input('customer_id'));

        $payment = $action(
            $request->user(),
            $customer,
            (string) $request->input('amount'),
            $request->input('currency'),
            (string) $request->input('method'),
            $request->input('external_ref'),
            $request->filled('paid_at') ? Carbon::parse((string) $request->input('paid_at')) : null,
            $request->input('notes'),
        );

        return redirect()
            ->route('billing.payments.show', $payment)
            ->with('status', __('billing.payment_recorded'));
    }

    public function show(Payment $payment): View
    {
        $payment->load(['customer', 'recorder', 'allocations.invoice']);

        return view('billing.payments.show', [
            'payment' => $payment,
            'allocations' => $payment->allocations()->with('invoice.customer')->orderBy('created_at')->get(),
            'events' => $payment->events()->limit(50)->get(),
            'openInvoices' => $payment->status === 'confirmed'
                ? Invoice::query()
                    ->where('customer_id', (string) $payment->customer_id)
                    ->whereIn('status', ['issued', 'partially_paid'])
                    ->where('currency', $payment->currency)
                    ->orderBy('due_date')
                    ->get(['id', 'number', 'status', 'total', 'paid_amount', 'currency'])
                : collect(),
        ]);
    }

    public function confirm(Request $request, Payment $payment, ConfirmPaymentAction $action): RedirectResponse
    {
        $action($request->user(), $payment);

        return back()->with('status', __('billing.payment_confirmed'));
    }

    public function fail(PaymentReasonRequest $request, Payment $payment, FailPaymentAction $action): RedirectResponse
    {
        $action($request->user(), $payment, (string) $request->input('reason'));

        return back()->with('status', __('billing.payment_failed'));
    }

    public function reverse(PaymentReasonRequest $request, Payment $payment, ReversePaymentAction $action): RedirectResponse
    {
        $action($request->user(), $payment, (string) $request->input('reason'));

        return back()->with('status', __('billing.payment_reversed'));
    }

    public function allocate(AllocatePaymentRequest $request, Payment $payment, AllocatePaymentAction $action): RedirectResponse
    {
        $invoice = Invoice::query()->findOrFail((string) $request->input('invoice_id'));

        $action($request->user(), $payment, $invoice, (string) $request->input('amount'));

        return back()->with('status', __('billing.allocation_created'));
    }
}
