<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use Illuminate\Validation\ValidationException;

/**
 * انتقال حالة النشر عبر آلة الحالة فقط (SCC-ADR-017):
 * planned → deployed/decommissioned، deployed ⇄ degraded، degraded ⇄ offline،
 * offline → deployed/degraded، وdecommissioned نهائي. السبب إلزامي.
 */
final class SetDeploymentStatusAction
{
    public function __invoke(User $actor, Installation $installation, Deployment $deployment, string $status, string $reason): Deployment
    {
        if ($deployment->installation_id !== $installation->id) {
            throw ValidationException::withMessages([
                'deployment' => __('installations.deployment_not_of_installation'),
            ]);
        }

        if (! in_array($status, Deployment::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => __('installations.invalid_status'),
            ]);
        }

        $old = $deployment->status;

        if (! in_array($status, Deployment::TRANSITIONS[$old], true)) {
            AuditLogger::log('deployments.status_rejected', Deployment::class, (string) $deployment->id, [
                'status' => $old,
            ], [
                'attempted' => $status,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent());

            throw ValidationException::withMessages([
                'status' => __('installations.deployment_invalid_transition', ['from' => $old, 'to' => $status]),
            ]);
        }

        $deployment->forceFill(['status' => $status])->save();

        AuditLogger::log('deployments.status_changed', Deployment::class, (string) $deployment->id, [
            'status' => $old,
        ], [
            'status' => $status,
        ], [
            'reason' => $reason,
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $deployment;
    }
}
