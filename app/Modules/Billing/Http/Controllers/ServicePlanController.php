<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\CreateServicePlanAction;
use App\Modules\Billing\Actions\SetServicePlanStatusAction;
use App\Modules\Billing\Actions\UpdateServicePlanAction;
use App\Modules\Billing\Http\Requests\SetServicePlanStatusRequest;
use App\Modules\Billing\Http\Requests\StoreServicePlanRequest;
use App\Modules\Billing\Http\Requests\UpdateServicePlanRequest;
use App\Modules\Billing\Models\ServicePlan;
use App\Modules\Products\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * خطط الخدمة والأسعار (خطة التنفيذ §4.6-1) — لا مسارات حذف؛
 * retired نهائي عبر SetServicePlanStatusAction.
 */
final class ServicePlanController
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $plans = ServicePlan::query()
            ->with('product')
            ->when($status !== '' && in_array($status, ServicePlan::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'like', '%'.$request->string('q').'%')
                ->orWhere('code', 'like', '%'.$request->string('q').'%')))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('billing.plans.index', [
            'plans' => $plans,
            'filterStatus' => $status,
        ]);
    }

    public function create(): View
    {
        return view('billing.plans.create', [
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreServicePlanRequest $request, CreateServicePlanAction $action): RedirectResponse
    {
        $product = $request->filled('product_id')
            ? Product::query()->findOrFail((string) $request->input('product_id'))
            : null;

        $plan = $action(
            $request->user(),
            (string) $request->input('code'),
            (string) $request->input('name'),
            (string) $request->input('unit_price'),
            $request->input('currency'),
            (string) $request->input('billing_period'),
            $product,
            $request->input('description'),
            $request->input('notes'),
        );

        return redirect()
            ->route('billing.plans.show', $plan)
            ->with('status', __('billing.plan_created'));
    }

    public function show(ServicePlan $plan): View
    {
        return view('billing.plans.show', [
            'plan' => $plan->load('product'),
        ]);
    }

    public function edit(ServicePlan $plan): View
    {
        abort_if($plan->status === 'retired', 403);

        return view('billing.plans.edit', [
            'plan' => $plan->load('product'),
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(UpdateServicePlanRequest $request, ServicePlan $plan, UpdateServicePlanAction $action): RedirectResponse
    {
        $product = $request->filled('product_id')
            ? Product::query()->findOrFail((string) $request->input('product_id'))
            : null;

        $action(
            $request->user(),
            $plan,
            (string) $request->input('name'),
            (string) $request->input('unit_price'),
            $request->input('currency'),
            (string) $request->input('billing_period'),
            $product,
            $request->input('description'),
            $request->input('notes'),
        );

        return redirect()
            ->route('billing.plans.show', $plan)
            ->with('status', __('billing.plan_updated'));
    }

    public function setStatus(SetServicePlanStatusRequest $request, ServicePlan $plan, SetServicePlanStatusAction $action): RedirectResponse
    {
        $action($request->user(), $plan, (string) $request->input('status'), (string) $request->input('reason'));

        return back()->with('status', __('billing.plan_status_changed'));
    }
}
