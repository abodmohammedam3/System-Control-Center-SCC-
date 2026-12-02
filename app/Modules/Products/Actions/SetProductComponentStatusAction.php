<?php

namespace App\Modules\Products\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Validation\ValidationException;

/**
 * تغيير حالة مكون المنتج عبر آلة الحالة فقط (خطة التنفيذ §7):
 * draft → active/retired، active → retired، retired نهائي.
 */
final class SetProductComponentStatusAction
{
    public function __invoke(User $actor, ProductComponent $component, string $status, string $reason): ProductComponent
    {
        if (! in_array($status, ProductComponent::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => __('products.invalid_status'),
            ]);
        }

        $old = $component->status;

        if (! in_array($status, ProductComponent::TRANSITIONS[$old], true)) {
            AuditLogger::log('products.components.status_rejected', ProductComponent::class, (string) $component->id, [
                'status' => $old,
            ], [
                'attempted' => $status,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'status' => __('products.invalid_transition', ['from' => $old, 'to' => $status]),
            ]);
        }

        $component->forceFill(['status' => $status])->save();

        AuditLogger::log('products.components.status_changed', ProductComponent::class, (string) $component->id, [
            'status' => $old,
        ], [
            'status' => $status,
        ], [
            'reason' => $reason,
        ], request()?->ip(), request()?->userAgent(), null, $actor);

        return $component;
    }
}
