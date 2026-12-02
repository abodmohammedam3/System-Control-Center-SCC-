<?php

namespace App\Modules\Products\Http\Controllers;

use App\Modules\Products\Actions\CreateProductFeatureAction;
use App\Modules\Products\Actions\UpdateProductFeatureAction;
use App\Modules\Products\Http\Requests\StoreFeatureRequest;
use App\Modules\Products\Http\Requests\UpdateFeatureRequest;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class ProductFeatureController
{
    public function create(Product $product): View
    {
        return view('products.features.create', [
            'product' => $product,
        ]);
    }

    public function store(StoreFeatureRequest $request, Product $product, CreateProductFeatureAction $action): RedirectResponse
    {
        $action($request->user(), $product, $request->only(['key', 'name', 'description', 'default_enabled']));

        return redirect()->route('products.show', $product)->with('status', __('products.feature_added'));
    }

    public function edit(Product $product, ProductFeature $feature): View
    {
        // حماية IDOR: الميزة يجب أن تتبع المنتج الموجود في المسار
        abort_unless((string) $feature->product_id === (string) $product->id, 404);

        return view('products.features.edit', [
            'product' => $product,
            'feature' => $feature,
        ]);
    }

    public function update(UpdateFeatureRequest $request, Product $product, ProductFeature $feature, UpdateProductFeatureAction $action): RedirectResponse
    {
        abort_unless((string) $feature->product_id === (string) $product->id, 404);

        $action($request->user(), $feature, $request->only(['key', 'name', 'description', 'default_enabled']));

        return redirect()->route('products.show', $product)->with('status', __('products.feature_updated'));
    }
}
