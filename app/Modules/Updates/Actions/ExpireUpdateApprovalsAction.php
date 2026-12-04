<?php

namespace App\Modules\Updates\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * انتهاء موافقات التحديث تلقائياً — M9 (خطة التنفيذ §4.13؛ نمط M8 §4.12).
 * كل pending تجاوزت approval_deadline_at تنتقل expired (آلة §7) مرة واحدة —
 * تعمل مجدولة كل دقيقة في routes/console.php وعند قراءة القوائم لا يؤثر:
 * الانتهاء هنا هو المسار الرسمي الوحيد لتسجيل expired في Audit.
 */
final class ExpireUpdateApprovalsAction
{
    /**
     * @return int عدد الموافقات المنتهية في هذه الدورة
     */
    public function __invoke(): int
    {
        $expiredIds = UpdateApproval::query()
            ->where('status', UpdateApproval::STATUS_PENDING)
            ->whereNotNull('approval_deadline_at')
            ->where('approval_deadline_at', '<=', now())
            ->pluck('id');

        if ($expiredIds->isEmpty()) {
            return 0;
        }

        return (int) DB::transaction(function () use ($expiredIds): int {
            /** @var Collection<int, UpdateApproval> $approvals */
            $approvals = UpdateApproval::query()
                ->whereIn('id', $expiredIds)
                ->lockForUpdate()
                ->get();

            $count = 0;

            foreach ($approvals as $approval) {
                if ($approval->status !== UpdateApproval::STATUS_PENDING) {
                    continue;
                }

                $approval->forceFill([
                    'status' => UpdateApproval::STATUS_EXPIRED,
                ])->save();

                AuditLogger::log('updates.approval_expired', UpdateApproval::class, (string) $approval->getKey(), [
                    'status' => UpdateApproval::STATUS_PENDING,
                ], [
                    'status' => UpdateApproval::STATUS_EXPIRED,
                ], [
                    'deadline_at' => $approval->approval_deadline_at?->clone()->utc()->toIso8601String(),
                    'installation_uid' => $approval->installation?->uid,
                ]);

                $count++;
            }

            return $count;
        });
    }
}
