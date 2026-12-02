<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إضافة ميزة لمنتج بمفتاح ثابت — ضمن صلاحية features.create.
 * تفرد المفتاح داخل المنتج مفروض بفهرس مركّب في قاعدة البيانات وبتحقق مسبق هنا.
 */
final class CreateProductFeatureAction
{
    public function __invoke(User $actor, Product $product, array $data): ProductFeature
    {
        $exists = $product->features()->where('key', $data['key'])->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'key' => __('products.feature_key_exists'),
            ]);
        }

        return DB::transaction(function () use ($actor, $product, $data): ProductFeature {
            $feature = $product->features()->create([
                'key' => $data['key'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'default_enabled' => (bool) ($data['default_enabled'] ?? false),
            ]);

            AuditLogger::log('products.features.created', ProductFeature::class, (string) $feature->id, null, [
                'product_id' => (string) $product->id,
                'key' => $feature->key,
                'name' => $feature->name,
                'default_enabled' => $feature->default_enabled,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $feature;
        });
    }
}
