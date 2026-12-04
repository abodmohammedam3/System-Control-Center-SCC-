<?php

namespace App\Modules\Releases\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * سحب إصدار منشور (released → withdrawn) — M9 (§4.13؛ قرار SCC-ADR-024):
 * السحب نهائي وسببه إلزامي. الأثر الخادمي:
 * - الإصدار المسحوب لا يظهر بعد الآن كتحديث متاح في Heartbeat (عرض المتاح
 *   يشترط status = released).
 * - كل موافقات التحديث pending عليه تُلغى تلقائياً (cancelled) — لا يبدأ
 *   تحديث لإصدار مسحوب حتى مع موافقة قديمة.
 * - تقارير التحديث السابقة تبقى تاريخية دون تغيير (append-only).
 */
final class WithdrawReleaseAction
{
    public function __invoke(
        User $actor,
        Release $release,
        string $reason,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Release {
        if (! $release->canTransitionTo(Release::STATUS_WITHDRAWN)) {
            throw ValidationException::withMessages([
                'status' => __('releases.transition_rejected', [
                    'from' => $release->status,
                    'to' => Release::STATUS_WITHDRAWN,
                ]),
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => __('releases.reason_required'),
            ]);
        }

        return DB::transaction(function () use ($release, $actor, $reason, $ip, $userAgent): Release {
            $release->forceFill([
                'status' => Release::STATUS_WITHDRAWN,
            ])->save();

            // إلغاء الموافقات المعلقة تلقائياً — الإصدار المسحوب لا يوافق عليه أحد
            $cancelledCount = UpdateApproval::query()
                ->where('release_id', $release->getKey())
                ->where('status', UpdateApproval::STATUS_PENDING)
                ->update([
                    'status' => UpdateApproval::STATUS_CANCELLED,
                    'cancelled_by' => $actor->getAuthIdentifier(),
                    'cancel_reason' => __('releases.withdrawn_cancel_reason'),
                ]);

            AuditLogger::log('releases.status_changed', Release::class, (string) $release->getKey(), [
                'status' => Release::STATUS_RELEASED,
            ], [
                'status' => Release::STATUS_WITHDRAWN,
            ], [
                'reason' => $reason,
                'version' => $release->version,
                'cancelled_pending_approvals' => $cancelledCount,
            ], $ip, $userAgent, null, $actor);

            return $release->refresh();
        });
    }
}
