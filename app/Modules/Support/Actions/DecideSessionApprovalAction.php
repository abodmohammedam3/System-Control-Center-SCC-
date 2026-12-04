<?php

namespace App\Modules\Support\Actions;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use App\Modules\Support\Services\SupportApprovalLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * قرار العميل على رابط الموافقة — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §7.6):
 * قبول/رفض دون حساب دخول عبر رابط موقّع أحادي الاستخدام يعرض الصلاحيات والمدة.
 * الضوابط الخادمية (بنود اختبارات M8):
 * - الرمز أحادي الاستخدام: الاستهلاك ذري (تحديث شرطي consumed_at IS NULL) —
 *   الاستخدام الثاني يفشل حتى لو صح التوقيع والرمز.
 * - المنتهي الصلاحية يرفض: مهلة الرمز نفسها ومهلة التوقيع الموقّع.
 * - الجلسة يجب أن تكون awaiting_approval حصراً (§6.4) — وإلا انتقال مرفض.
 * الفاعل هنا جهة العميل دون حساب — يُسجل Audit بنوع الممثل system مع السياق.
 */
final class DecideSessionApprovalAction
{
    /**
     * @return array{session: SupportSession, decision: string}
     */
    public function __invoke(string $sessionId, string $rawToken, string $decision, ?string $ip = null): array
    {
        if (! in_array($decision, [SupportApprovalToken::DECISION_APPROVED, SupportApprovalToken::DECISION_REJECTED], true)) {
            throw ValidationException::withMessages([
                'decision' => __('support.invalid_decision'),
            ]);
        }

        /** @var SupportSession|null $session */
        $session = SupportSession::query()->find($sessionId);

        if ($session === null) {
            throw ValidationException::withMessages([
                'token' => __('support.approval_link_invalid'),
            ]);
        }

        /** @var SupportApprovalToken|null $token */
        $token = SupportApprovalToken::query()->where('session_id', $session->getKey())->first();

        if ($token === null || ! hash_equals($token->token_hash, SupportApprovalLinks::hash($rawToken))) {
            // لا كشف عن سبب الرفض بالتحديد — رسالة واحدة للرمز الخاطئ والمستهلك والمنتهي
            throw ValidationException::withMessages([
                'token' => __('support.approval_link_invalid'),
            ]);
        }

        if (! $token->isUsable()) {
            throw ValidationException::withMessages([
                'token' => __('support.approval_link_invalid'),
            ]);
        }

        if ($session->status !== SupportSession::STATUS_AWAITING_APPROVAL) {
            throw ValidationException::withMessages([
                'status' => __('support.approval_link_invalid'),
            ]);
        }

        $targetStatus = $decision === SupportApprovalToken::DECISION_APPROVED
            ? SupportSession::STATUS_APPROVED
            : SupportSession::STATUS_REJECTED;

        DB::transaction(function () use ($session, $token, $decision, $targetStatus, $ip): void {
            // الاستهلاك الذري — سباق طلبين على نفس الرمز يفشل أحدهما حصراً
            $consumed = SupportApprovalToken::query()
                ->whereKey($token->getKey())
                ->whereNull('consumed_at')
                ->update([
                    'consumed_at' => now(),
                    'consumed_ip' => $ip,
                    'decision' => $decision,
                ]);

            if ($consumed === 0) {
                throw ValidationException::withMessages([
                    'token' => __('support.approval_link_invalid'),
                ]);
            }

            $oldStatus = $session->status;
            $session->forceFill([
                'status' => $targetStatus,
                'approved_via' => $decision === SupportApprovalToken::DECISION_APPROVED
                    ? SupportSession::VIA_APPROVAL_LINK
                    : $session->approved_via,
                'approved_at' => $decision === SupportApprovalToken::DECISION_APPROVED ? now() : $session->approved_at,
            ])->save();

            AuditLogger::log('support.session.'.$decision, SupportSession::class, (string) $session->getKey(), [
                'status' => $oldStatus,
            ], [
                'status' => $targetStatus,
            ], [
                'via' => SupportSession::VIA_APPROVAL_LINK,
                'installation_uid' => $session->installation?->uid,
                'customer_contact_decision' => true,
            ], $ip, request()?->userAgent(), null, null);
        });

        return [
            'session' => $session->refresh(),
            'decision' => $decision,
        ];
    }
}
