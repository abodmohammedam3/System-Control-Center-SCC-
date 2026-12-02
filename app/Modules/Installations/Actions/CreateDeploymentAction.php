<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء عملية نشر لتثبيت — يتطلب صلاحية deployments.create.
 * المكون يجب أن يتبع منتج التثبيت نفسه (قيد سلامة يُفرض خادمياً)،
 * والحالة الابتدائية دائماً planned حتى يُبلّغ عن النشر فعلياً.
 */
final class CreateDeploymentAction
{
    public function __invoke(User $actor, Installation $installation, array $data): Deployment
    {
        $component = ProductComponent::query()->findOrFail($data['component_id']);

        if ($component->product_id !== $installation->product_id || $component->trashed()) {
            throw ValidationException::withMessages([
                'component_id' => __('installations.component_not_of_product'),
            ]);
        }

        $deployment = $installation->deployments()->create([
            'component_id' => $component->id,
            'hosting_type' => $data['hosting_type'],
            'isolation' => $data['isolation'],
            'base_url' => $data['base_url'] ?? null,
            'version' => $data['version'] ?? null,
            'status' => 'planned',
            'notes' => $data['notes'] ?? null,
        ]);

        AuditLogger::log('deployments.created', Deployment::class, (string) $deployment->id, null, [
            'component_id' => $component->id,
            'component_name' => $component->name,
            'hosting_type' => $deployment->hosting_type,
            'isolation' => $deployment->isolation,
            'base_url' => $deployment->base_url,
            'status' => $deployment->status,
        ], [
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $deployment;
    }
}
