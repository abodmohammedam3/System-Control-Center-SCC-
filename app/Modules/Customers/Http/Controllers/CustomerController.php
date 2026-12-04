<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Modules\Customers\Actions\CreateCustomerAction;
use App\Modules\Customers\Actions\SetCustomerStatusAction;
use App\Modules\Customers\Actions\UpdateCustomerAction;
use App\Modules\Customers\Http\Requests\SetCustomerStatusRequest;
use App\Modules\Customers\Http\Requests\StoreCustomerRequest;
use App\Modules\Customers\Http\Requests\UpdateCustomerRequest;
use App\Modules\Customers\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CustomerController
{
    public function index(Request $request): View
    {
        $query = Customer::query()->withCount('contacts');

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('legal_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $status = (string) $request->query('status', '');

        if (in_array($status, Customer::STATUSES, true)) {
            $query->where('status', $status);
        }

        return view('customers.index', [
            'customers' => $query->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'search' => $search,
            'statusFilter' => $status,
        ]);
    }

    public function create(): View
    {
        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request, CreateCustomerAction $action): RedirectResponse
    {
        $customer = $action($request->user(), $request->only(['name', 'legal_name', 'contact_name', 'email', 'phone', 'country', 'notes']));

        return redirect()->route('customers.show', $customer)->with('status', __('customers.created'));
    }

    public function show(Customer $customer): View
    {
        $customer->load('contacts');

        // الملخص المالي لصفحة العميل (خطة التنفيذ §4.2) — بياناته للمرخّصين فقط،
        // والفرض الخادمي عبر وسيط الصلاحيات على مسارات billing نفسها
        $billingSummary = null;

        if (auth()->user()?->can('billing.invoices.view')) {
            $invoices = $customer->invoices()->latest('created_at')->limit(5)->get();
            $aggregates = $customer->invoices()
                ->selectRaw('currency, COUNT(*) as invoices_count, SUM(total) as billed, SUM(paid_amount) as collected, SUM(total - paid_amount) as outstanding')
                ->whereIn('status', ['issued', 'partially_paid', 'paid'])
                ->groupBy('currency')
                ->get();

            $billingSummary = [
                'invoices' => $invoices,
                'aggregates' => $aggregates,
            ];
        }

        return view('customers.show', [
            'customer' => $customer,
            'billingSummary' => $billingSummary,
        ]);
    }

    public function edit(Customer $customer): View
    {
        return view('customers.edit', [
            'customer' => $customer,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, UpdateCustomerAction $action): RedirectResponse
    {
        $action($request->user(), $customer, $request->only(['name', 'legal_name', 'contact_name', 'email', 'phone', 'country', 'notes']));

        return redirect()->route('customers.show', $customer)->with('status', __('customers.updated'));
    }

    public function setStatus(SetCustomerStatusRequest $request, Customer $customer, SetCustomerStatusAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $customer,
            (string) $request->input('status'),
            (string) $request->input('reason'),
        );

        return redirect()->route('customers.show', $customer)->with('status', __('customers.status_changed'));
    }
}
