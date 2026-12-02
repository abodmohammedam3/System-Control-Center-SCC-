<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعديل ميزة منتج — ضمن صلاحية features.update.
 * المفتاح نفسه لا يتغير بعد الإنشاء (خطة التنفيذ §4.3: مفتاح ثابت داخل المنتج).
 */
final class UpdateProductFeatureAction
{
    public function __invoke(User $actor, ProductFeature $feature, array $data): ProductFeature
    {
        if (array_key_exists('key', $data) && $data['key'] !== $feature->key) {
            throw ValidationException::withMessages([
                'key' => __('products.feature_key_immutable'),
            ]);
        }

        return DB::transaction(function () use ($actor, $feature, $data): ProductFeature {
            $old = $feature->only(['key', 'name', 'description', 'default_enabled']);

            $feature->fill([
                'name' => $data['name'] ?? $feature->name,
                'description' => array_key_exists('description', $data) ? $data['description'] : $feature->description,
                'default_enabled' => array_key_exists('default_enabled', $data) ? (bool) $data['default_enabled'] : $feature->default_enabled,
            ])->save();

            $new = $feature->only(['key', 'name', 'description', 'default_enabled']);

            AuditLogger::log('products.features.updated', ProductFeature::class, (string) $feature->id, $old, $new, null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $feature;
        });
    }
}
