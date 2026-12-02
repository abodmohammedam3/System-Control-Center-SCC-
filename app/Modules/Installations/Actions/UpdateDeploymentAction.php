<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Validation\ValidationException;

/**
 * تعديل عملية نشر — يتطلب صلاحية deployments.update.
 * تغيير المكون مسموح فقط لمكون من منتج التثبيت نفسه؛
 * النشر المفكك (decommissioned) لا يُعدَّل نهائياً.
 */
final class UpdateDeploymentAction
{
    public function __invoke(User $actor, Installation $installation, Deployment $deployment, array $data): Deployment
    {
        if ($deployment->installation_id !== $installation->id) {
            throw ValidationException::withMessages([
                'deployment' => __('installations.deployment_not_of_installation'),
            ]);
        }

        if ($deployment->status === 'decommissioned') {
            throw ValidationException::withMessages([
                'deployment' => __('installations.deployment_decommissioned_immutable'),
            ]);
        }

        $old = $deployment->only(['component_id', 'hosting_type', 'isolation', 'base_url', 'version', 'notes']);

        $component = ProductComponent::query()->findOrFail($data['component_id']);
        if ($component->product_id !== $installation->product_id || $component->trashed()) {
            throw ValidationException::withMessages([
                'component_id' => __('installations.component_not_of_product'),
            ]);
        }

        $deployment->forceFill([
            'component_id' => $component->id,
            'hosting_type' => $data['hosting_type'],
            'isolation' => $data['isolation'],
            'base_url' => $data['base_url'] ?? null,
            'version' => $data['version'] ?? null,
            'notes' => $data['notes'] ?? null,
        ])->save();

        $new = $deployment->only(['component_id', 'hosting_type', 'isolation', 'base_url', 'version', 'notes']);

        AuditLogger::log('deployments.updated', Deployment::class, (string) $deployment->id, $old, $new, [
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $deployment;
    }
}
