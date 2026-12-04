<?php

namespace App\Modules\Updates\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateApprovalToken;
use App\Modules\Updates\Services\UpdateApprovalLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * قرار العميل على رابط موافقة التحديث — M9 (خطة التنفيذ §1.3/§4.13؛ نمط M8 §7.6):
 * قبول/رفض دون حساب دخول عبر رابط موقّع أحادي الاستخدام يعرض الإصدار الحالي
 * والمستهدف والملاحظات والإلزامية. الضوابط الخادمية (بنود اختبارات M9):
 * - الرمز أحادي الاستخدام: الاستهلاك ذري (تحديث شرطي consumed_at IS NULL) —
 *   الاستخدام الثاني يفشل حتى لو صح التوقيع والرمز.
 * - المنتهي الصلاحية يرفض: مهلة الرمز نفسها ومهلة التوقيع الموقّع.
 * - الموافقة يجب أن تكون pending حصراً (آلة §7) — وإلا انتقال مرفض.
 * الفاعل هنا جهة العميل دون حساب — يُسجل Audit بنوع الممثل system مع السياق.
 */
final class DecideUpdateApprovalAction
{
    /**
     * @return array{approval: UpdateApproval, decision: string}
     */
    public function __invoke(string $approvalId, string $rawToken, string $decision, ?string $ip = null): array
    {
        if (! in_array($decision, [UpdateApprovalToken::DECISION_APPROVED, UpdateApprovalToken::DECISION_REJECTED], true)) {
            throw ValidationException::withMessages([
                'decision' => __('updates.invalid_decision'),
            ]);
        }

        /** @var UpdateApproval|null $approval */
        $approval = UpdateApproval::query()->find($approvalId);

        if ($approval === null) {
            throw ValidationException::withMessages([
                'token' => __('updates.approval_link_invalid'),
            ]);
        }

        /** @var UpdateApprovalToken|null $token */
        $token = UpdateApprovalToken::query()->where('approval_id', $approval->getKey())->first();

        if ($token === null || ! hash_equals($token->token_hash, UpdateApprovalLinks::hash($rawToken))) {
            // لا كشف عن سبب الرفض بالتحديد — رسالة واحدة للرمز الخاطئ والمستهلك والمنتهي
            throw ValidationException::withMessages([
                'token' => __('updates.approval_link_invalid'),
            ]);
        }

        if (! $token->isUsable()) {
            throw ValidationException::withMessages([
                'token' => __('updates.approval_link_invalid'),
            ]);
        }

        if ($approval->status !== UpdateApproval::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => __('updates.approval_link_invalid'),
            ]);
        }

        $targetStatus = $decision === UpdateApprovalToken::DECISION_APPROVED
            ? UpdateApproval::STATUS_APPROVED
            : UpdateApproval::STATUS_REJECTED;

        DB::transaction(function () use ($approval, $token, $decision, $targetStatus, $ip): void {
            // الاستهلاك الذري — سباق طلبين على نفس الرمز يفشل أحدهما حصراً
            $consumed = UpdateApprovalToken::query()
                ->whereKey($token->getKey())
                ->whereNull('consumed_at')
                ->update([
                    'consumed_at' => now(),
                    'consumed_ip' => $ip,
                    'decision' => $decision,
                ]);

            if ($consumed === 0) {
                throw ValidationException::withMessages([
                    'token' => __('updates.approval_link_invalid'),
                ]);
            }

            $oldStatus = $approval->status;

            $approval->forceFill([
                'status' => $targetStatus,
                'approved_via' => $decision === UpdateApprovalToken::DECISION_APPROVED
                    ? UpdateApproval::VIA_APPROVAL_LINK
                    : $approval->approved_via,
                'approved_at' => $decision === UpdateApprovalToken::DECISION_APPROVED ? now() : $approval->approved_at,
                'decided_ip' => $ip,
            ])->save();

            AuditLogger::log('updates.approval_'.$decision, UpdateApproval::class, (string) $approval->getKey(), [
                'status' => $oldStatus,
            ], [
                'status' => $targetStatus,
            ], [
                'via' => UpdateApproval::VIA_APPROVAL_LINK,
                'installation_uid' => $approval->installation?->uid,
                'release_version' => $approval->release?->version,
                'customer_contact_decision' => true,
            ], $ip, request()?->userAgent(), null, null);
        });

        return [
            'approval' => $approval->refresh(),
            'decision' => $decision,
        ];
    }
}
