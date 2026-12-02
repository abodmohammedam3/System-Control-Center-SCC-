<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\Product;

/**
 * إنشاء منتج جديد — يتطلب صلاحية products.create.
 * الحالة الابتدائية دائماً draft، والتفعيل يتم عبر SetProductStatusAction.
 */
final class CreateProductAction
{
    public function __invoke(User $actor, array $data): Product
    {
        $product = Product::query()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'current_version' => $data['current_version'] ?? null,
            'status' => 'draft',
        ]);

        AuditLogger::log('products.created', Product::class, (string) $product->id, null, [
            'code' => $product->code,
            'name' => $product->name,
            'status' => $product->status,
        ], null, request()?->ip(), request()?->userAgent());

        return $product;
    }
}
