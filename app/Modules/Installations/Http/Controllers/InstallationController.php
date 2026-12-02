<?php

namespace App\Modules\Installations\Http\Controllers;

use App\Modules\Customers\Models\Customer;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Actions\CreateInstallationAction;
use App\Modules\Installations\Actions\SetInstallationStatusAction;
use App\Modules\Installations\Actions\UpdateInstallationAction;
use App\Modules\Installations\Http\Requests\SetInstallationStatusRequest;
use App\Modules\Installations\Http\Requests\StoreInstallationRequest;
use App\Modules\Installations\Http\Requests\UpdateInstallationRequest;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class InstallationController
{
    public function index(Request $request): View
    {
        $query = Installation::query()
            ->with(['customer:id,name', 'product:id,code,name'])
            ->withCount(['credentials', 'deployments']);

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('uid', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            });
        }

        $status = (string) $request->query('status', '');

        if (in_array($status, Installation::STATUSES, true)) {
            $query->where('status', $status);
        }

        $customerId = (string) $request->query('customer', '');

        if ($customerId !== '' && Customer::query()->whereKey($customerId)->exists()) {
            $query->where('customer_id', $customerId);
        }

        $productId = (string) $request->query('product', '');

        if ($productId !== '' && Product::query()->whereKey($productId)->exists()) {
            $query->where('product_id', $productId);
        }

        return view('installations.index', [
            'installations' => $query->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'search' => $search,
            'statusFilter' => $status,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * الخطوة الأولى من معالج الإنشاء: اختيار عميل نشط ومنتج نشط فقط.
     */
    public function create(): View
    {
        return view('installations.create', [
            'customers' => Customer::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(StoreInstallationRequest $request, CreateInstallationAction $action): RedirectResponse
    {
        $installation = $action($request->user(), $request->only([
            'customer_id', 'product_id', 'name', 'db_strategy', 'tenant_id',
            'heartbeat_interval_sec', 'offline_after_missed', 'notes',
        ]));

        return redirect()->route('installations.show', $installation)->with('status', __('installations.created'));
    }

    public function show(Installation $installation): View
    {
        $installation->load(['customer:id,name,status', 'product:id,code,name,status', 'credentials', 'deployments.component']);

        return view('installations.show', [
            'installation' => $installation,
            'effectiveFeatures' => EffectiveFeatures::forInstallation($installation),
        ]);
    }

    public function edit(Installation $installation): View
    {
        return view('installations.edit', [
            'installation' => $installation,
        ]);
    }

    public function update(UpdateInstallationRequest $request, Installation $installation, UpdateInstallationAction $action): RedirectResponse
    {
        $action($request->user(), $installation, $request->only([
            'name', 'db_strategy', 'tenant_id', 'heartbeat_interval_sec', 'offline_after_missed', 'notes',
        ]));

        return redirect()->route('installations.show', $installation)->with('status', __('installations.updated'));
    }

    public function setStatus(SetInstallationStatusRequest $request, Installation $installation, SetInstallationStatusAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $installation,
            (string) $request->input('status'),
            (string) $request->input('reason'),
            $request->input('maintenance_until'),
        );

        return redirect()->route('installations.show', $installation)->with('status', __('installations.status_changed'));
    }
}
