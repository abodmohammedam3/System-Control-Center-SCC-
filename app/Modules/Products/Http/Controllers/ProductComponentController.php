<?php

namespace App\Modules\Products\Http\Controllers;

use App\Modules\Products\Actions\CreateProductComponentAction;
use App\Modules\Products\Actions\SetProductComponentStatusAction;
use App\Modules\Products\Actions\UpdateProductComponentAction;
use App\Modules\Products\Http\Requests\SetComponentStatusRequest;
use App\Modules\Products\Http\Requests\StoreComponentRequest;
use App\Modules\Products\Http\Requests\UpdateComponentRequest;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class ProductComponentController
{
    public function create(Product $product): View
    {
        return view('products.components.create', [
            'product' => $product,
        ]);
    }

    public function store(StoreComponentRequest $request, Product $product, CreateProductComponentAction $action): RedirectResponse
    {
        $action($request->user(), $product, $request->only(['name', 'type', 'is_required', 'current_version']));

        return redirect()->route('products.show', $product)->with('status', __('products.component_added'));
    }

    public function edit(Product $product, ProductComponent $component): View
    {
        // حماية IDOR: المكون يجب أن يتبع المنتج الموجود في المسار
        abort_unless((string) $component->product_id === (string) $product->id, 404);

        return view('products.components.edit', [
            'product' => $product,
            'component' => $component,
        ]);
    }

    public function update(UpdateComponentRequest $request, Product $product, ProductComponent $component, UpdateProductComponentAction $action): RedirectResponse
    {
        abort_unless((string) $component->product_id === (string) $product->id, 404);

        $action($request->user(), $component, $request->only(['name', 'type', 'is_required', 'current_version']));

        return redirect()->route('products.show', $product)->with('status', __('products.component_updated'));
    }

    public function setStatus(SetComponentStatusRequest $request, Product $product, ProductComponent $component, SetProductComponentStatusAction $action): RedirectResponse
    {
        abort_unless((string) $component->product_id === (string) $product->id, 404);

        $action(
            $request->user(),
            $component,
            (string) $request->input('status'),
            (string) $request->input('reason'),
        );

        return redirect()->route('products.show', $product)->with('status', __('products.component_status_changed'));
    }
}
