<?php

namespace App\Modules\Updates\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء طلب موافقة تحديث معلق — M9 (خطة التنفيذ §8-M9؛ نمط M8 §7):
 * pending → cancelled فقط، والسبب إلزامي. الموافقة المعتمدة أو المنتهية القرار
 * لا تُلغى يدوياً — القرار موثق ولا يُمحى (append-only في Audit).
 */
final class CancelUpdateApprovalAction
{
    public function __invoke(
        User $actor,
        UpdateApproval $approval,
        string $reason,
        ?string $ip = null,
        ?string $userAgent = null,
    ): UpdateApproval {
        if (! $approval->canTransitionTo(UpdateApproval::STATUS_CANCELLED)) {
            throw ValidationException::withMessages([
                'status' => __('updates.transition_rejected', [
                    'from' => $approval->status,
                    'to' => UpdateApproval::STATUS_CANCELLED,
                ]),
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => __('updates.reason_required'),
            ]);
        }

        return DB::transaction(function () use ($approval, $actor, $reason, $ip, $userAgent): UpdateApproval {
            $oldStatus = $approval->status;

            $approval->forceFill([
                'status' => UpdateApproval::STATUS_CANCELLED,
                'cancelled_by' => $actor->getAuthIdentifier(),
                'cancel_reason' => $reason,
            ])->save();

            AuditLogger::log('updates.approval_cancelled', UpdateApproval::class, (string) $approval->getKey(), [
                'status' => $oldStatus,
            ], [
                'status' => UpdateApproval::STATUS_CANCELLED,
            ], [
                'reason' => $reason,
                'installation_uid' => $approval->installation?->uid,
                'release_version' => $approval->release?->version,
            ], $ip, $userAgent, null, $actor);

            return $approval->refresh();
        });
    }
}
