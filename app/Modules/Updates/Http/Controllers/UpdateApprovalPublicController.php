<?php

namespace App\Modules\Updates\Http\Controllers;

use App\Modules\Updates\Actions\DecideUpdateApprovalAction;
use App\Modules\Updates\Http\Requests\UpdateDecisionRequest;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateApprovalToken;
use App\Modules\Updates\Services\UpdateApprovalLinks;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * مسار الموافقة العام على التحديث — M9 (خطة التنفيذ §1.3/§4.13؛ نمط M8 §7.6):
 * موافقة جهة اتصال العميل عبر رابط موقّع أحادي الاستخدام دون حساب دخول،
 * خارج وسيط الإدارة بالكامل. الدفاع مزدوج: توقيع Laravel Signed URL (يغطي
 * المسار والمعرف والرمز والمهلة) + رمز عشوائي يخزن Hash حصراً ويستهلك ذرياً —
 * أي تلاعب بأي جزء يرفض (تهديد §10: تزوير رابط الموافقة). الصفحة تعرض
 * الإصدار الحالي والمستهدف والملاحظات والإلزامية قبل القرار (§4.13).
 */
final class UpdateApprovalPublicController
{
    public function show(Request $request, UpdateApproval $approval, string $token): View
    {
        /** @var UpdateApprovalToken|null $approvalToken */
        $approvalToken = UpdateApprovalToken::query()->where('approval_id', $approval->getKey())->first();

        // حامل الرابط الصحيح (مطابقة الـ Hash) يرى حالته بصدق — من دون مطابقة يرى صفحة موحدة
        $tokenOk = $approvalToken !== null
            && hash_equals($approvalToken->token_hash, UpdateApprovalLinks::hash($token));

        if (! $tokenOk) {
            return view('updates.approval', ['state' => 'invalid', 'approval' => null]);
        }

        // نتيجة قرار مسجلة للتو — عرض التأكيد لحامل الرابط الشرعي
        $finalDecision = session('approval_decision');

        if ($finalDecision !== null) {
            return view('updates.approval', [
                'state' => 'decided',
                'approval' => $approval->load(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name', 'release:id,version,channel,notes,is_mandatory,mandatory_after', 'release.component:id,name']),
                'finalDecision' => (string) $finalDecision,
            ]);
        }

        if ($approvalToken->consumed_at !== null) {
            return view('updates.approval', ['state' => 'consumed', 'approval' => null]);
        }

        if (! $approvalToken->isUsable()) {
            return view('updates.approval', ['state' => 'expired', 'approval' => null]);
        }

        if ($approval->status !== UpdateApproval::STATUS_PENDING) {
            return view('updates.approval', ['state' => 'invalid', 'approval' => null]);
        }

        return view('updates.approval', [
            'state' => 'decide',
            'approval' => $approval->load(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name', 'release:id,version,channel,notes,is_mandatory,mandatory_after', 'release.component:id,name']),
            'decideUrl' => UpdateApprovalLinks::decideUrl($approval, $token, $approvalToken->expires_at),
        ]);
    }

    public function decide(UpdateDecisionRequest $request, UpdateApproval $approval, string $token, DecideUpdateApprovalAction $action): RedirectResponse
    {
        $decision = $request->input('decision') === 'approve'
            ? UpdateApprovalToken::DECISION_APPROVED
            : UpdateApprovalToken::DECISION_REJECTED;

        // صفحة التأكيد بعد القرار تعاد على رابط موقّع جديد لنفس الرمز —
        // إعادة توجيه غير موقعة ترفضها وسيط signed عند متابعة العميل (نمط M8)
        $showUrl = UpdateApprovalLinks::showUrl($approval, $token);

        try {
            $outcome = $action($approval->getKey(), $token, $decision, $request->ip());

            return redirect()
                ->to($showUrl)
                ->with('approval_decision', $outcome['decision']);
        } catch (ValidationException) {
            // سباق استهلاك أو حالة غير قابلة للقرار — العودة لصفحة الرابط التي تعرض الحالة الفعلية
            return redirect()->to($showUrl);
        }
    }
}
