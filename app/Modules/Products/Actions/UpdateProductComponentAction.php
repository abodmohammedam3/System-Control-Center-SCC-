<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Support\Facades\DB;

/**
 * تعديل بيانات مكون المنتج — ضمن صلاحية components.update.
 */
final class UpdateProductComponentAction
{
    public function __invoke(User $actor, ProductComponent $component, array $data): ProductComponent
    {
        return DB::transaction(function () use ($actor, $component, $data): ProductComponent {
            $old = $component->only(['name', 'type', 'is_required', 'current_version']);

            $component->fill([
                'name' => $data['name'] ?? $component->name,
                'type' => $data['type'] ?? $component->type,
                'is_required' => array_key_exists('is_required', $data) ? (bool) $data['is_required'] : $component->is_required,
                'current_version' => array_key_exists('current_version', $data) ? $data['current_version'] : $component->current_version,
            ])->save();

            $new = $component->only(['name', 'type', 'is_required', 'current_version']);

            AuditLogger::log('products.components.updated', ProductComponent::class, (string) $component->id, $old, $new, null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $component;
        });
    }
}
