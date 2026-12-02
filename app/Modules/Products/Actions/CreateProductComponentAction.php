<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Support\Facades\DB;

/**
 * إضافة مكون لمنتج — ضمن صلاحية components.create.
 * الحالة الابتدائية دائماً draft، والتفعيل عبر SetProductComponentStatusAction.
 */
final class CreateProductComponentAction
{
    public function __invoke(User $actor, Product $product, array $data): ProductComponent
    {
        return DB::transaction(function () use ($actor, $product, $data): ProductComponent {
            $component = $product->components()->create([
                'name' => $data['name'],
                'type' => $data['type'],
                'is_required' => (bool) ($data['is_required'] ?? true),
                'current_version' => $data['current_version'] ?? null,
                'status' => 'draft',
            ]);

            AuditLogger::log('products.components.created', ProductComponent::class, (string) $component->id, null, [
                'product_id' => (string) $product->id,
                'name' => $component->name,
                'type' => $component->type,
                'is_required' => $component->is_required,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $component;
        });
    }
}
