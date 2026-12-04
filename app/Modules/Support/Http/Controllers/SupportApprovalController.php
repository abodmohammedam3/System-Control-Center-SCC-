<?php

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Actions\DecideSessionApprovalAction;
use App\Modules\Support\Http\Requests\SupportDecisionRequest;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use App\Modules\Support\Services\SupportApprovalLinks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * مسار الموافقة العام — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §7.6):
 * موافقة جهة اتصال العميل عبر رابط موقّع أحادي الاستخدام صالح 24 ساعة دون حساب دخول.
 * الدفاع مزدوج: توقيع Laravel Signed URL (يغطي المسار والمعرف والرمز والمهلة) +
 * رمز عشوائي يخزن Hash حصراً ويستهلك ذرياً — أي تلاعب بأي جزء يرفض (تهديد §10:
 * تزوير رابط الموافقة). الصفحة تعرض الصلاحيات والمدة والسبب قبل القرار (§7.6).
 */
final class SupportApprovalController
{
    public function show(Request $request, SupportSession $session, string $token): View
    {
        /** @var SupportApprovalToken|null $approvalToken */
        $approvalToken = SupportApprovalToken::query()->where('session_id', $session->getKey())->first();

        // حامل الرابط الصحيح (مطابقة الـ Hash) يرى حالته بصدق — من دون مطابقة يرى صفحة موحدة
        $tokenOk = $approvalToken !== null
            && hash_equals($approvalToken->token_hash, SupportApprovalLinks::hash($token));

        if (! $tokenOk) {
            return view('support.approval', ['state' => 'invalid', 'session' => null]);
        }

        // نتيجة قرار مسجلة للتو — عرض التأكيد لحامل الرابط الشرعي
        $finalDecision = session('approval_decision');

        if ($finalDecision !== null) {
            return view('support.approval', [
                'state' => 'decided',
                'session' => $session->load(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name', 'agent:id,name']),
                'finalDecision' => (string) $finalDecision,
            ]);
        }

        if ($approvalToken->consumed_at !== null) {
            return view('support.approval', ['state' => 'consumed', 'session' => null]);
        }

        if (! $approvalToken->isUsable()) {
            return view('support.approval', ['state' => 'expired', 'session' => null]);
        }

        if ($session->status !== SupportSession::STATUS_AWAITING_APPROVAL) {
            return view('support.approval', ['state' => 'invalid', 'session' => null]);
        }

        return view('support.approval', [
            'state' => 'decide',
            'session' => $session->load(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name', 'agent:id,name']),
            'decideUrl' => SupportApprovalLinks::decideUrl($session, $token, $approvalToken->expires_at),
        ]);
    }

    public function decide(SupportDecisionRequest $request, SupportSession $session, string $token, DecideSessionApprovalAction $action): RedirectResponse
    {
        $decision = $request->input('decision') === 'approve'
            ? SupportApprovalToken::DECISION_APPROVED
            : SupportApprovalToken::DECISION_REJECTED;

        try {
            $outcome = $action($session->getKey(), $token, $decision, $request->ip());

            return redirect()
                ->route('support.approval.show', ['session' => $session->getKey(), 'token' => $token])
                ->with('approval_decision', $outcome['decision']);
        } catch (ValidationException) {
            // سباق استهلاك أو حالة غير قابلة للقرار — العودة لصفحة الرابط التي تعرض الحالة الفعلية
            return redirect()
                ->route('support.approval.show', ['session' => $session->getKey(), 'token' => $token]);
        }
    }
}
