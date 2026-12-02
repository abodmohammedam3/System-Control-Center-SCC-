<?php

namespace App\Modules\Products\Http\Controllers;

use App\Modules\Products\Actions\CreateProductAction;
use App\Modules\Products\Actions\SetProductStatusAction;
use App\Modules\Products\Actions\UpdateProductAction;
use App\Modules\Products\Http\Requests\SetProductStatusRequest;
use App\Modules\Products\Http\Requests\StoreProductRequest;
use App\Modules\Products\Http\Requests\UpdateProductRequest;
use App\Modules\Products\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ProductController
{
    public function index(Request $request): View
    {
        $query = Product::query()->withCount('components');

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $status = (string) $request->query('status', '');

        if (in_array($status, Product::STATUSES, true)) {
            $query->where('status', $status);
        }

        return view('products.index', [
            'products' => $query->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'search' => $search,
            'statusFilter' => $status,
        ]);
    }

    public function create(): View
    {
        return view('products.create');
    }

    public function store(StoreProductRequest $request, CreateProductAction $action): RedirectResponse
    {
        $product = $action($request->user(), $request->only(['code', 'name', 'description', 'current_version']));

        return redirect()->route('products.show', $product)->with('status', __('products.created'));
    }

    public function show(Product $product): View
    {
        $product->load(['components' => fn ($q) => $q->orderBy('name'), 'features' => fn ($q) => $q->orderBy('key')]);

        return view('products.show', [
            'product' => $product,
        ]);
    }

    public function edit(Product $product): View
    {
        return view('products.edit', [
            'product' => $product,
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProductAction $action): RedirectResponse
    {
        $action($request->user(), $product, $request->only(['code', 'name', 'description', 'current_version']));

        return redirect()->route('products.show', $product)->with('status', __('products.updated'));
    }

    public function setStatus(SetProductStatusRequest $request, Product $product, SetProductStatusAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $product,
            (string) $request->input('status'),
            (string) $request->input('reason'),
        );

        return redirect()->route('products.show', $product)->with('status', __('products.status_changed'));
    }
}
