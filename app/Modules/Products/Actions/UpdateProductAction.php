<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\Product;

/**
 * تعديل بيانات المنتج الأساسية. الحالة تُغيَّر فقط عبر SetProductStatusAction.
 * لا يجوز تعديل code منتج نشط أو متقاعد إلا عند الحاجة الموثقة — يُسمح للـ draft فقط بتغيير الكود.
 */
final class UpdateProductAction
{
    public function __invoke(User $actor, Product $product, array $data): Product
    {
        $old = $product->only(['code', 'name', 'description', 'current_version']);

        $product->fill([
            'code' => $product->status === 'draft' && array_key_exists('code', $data) ? $data['code'] : $product->code,
            'name' => $data['name'] ?? $product->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
            'current_version' => array_key_exists('current_version', $data) ? $data['current_version'] : $product->current_version,
        ])->save();

        $new = $product->only(['code', 'name', 'description', 'current_version']);

        AuditLogger::log('products.updated', Product::class, (string) $product->id, $old, $new, null, request()?->ip(), request()?->userAgent());

        return $product;
    }
}
