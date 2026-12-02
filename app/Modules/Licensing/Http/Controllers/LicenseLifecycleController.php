<?php

namespace App\Modules\Licensing\Http\Controllers;

use App\Modules\Licensing\Actions\ActivateLicenseAction;
use App\Modules\Licensing\Actions\EvaluateLicenseStatusAction;
use App\Modules\Licensing\Actions\ExtendLicenseAction;
use App\Modules\Licensing\Actions\RenewLicenseAction;
use App\Modules\Licensing\Actions\ResumeLicenseAction;
use App\Modules\Licensing\Actions\RevokeLicenseAction;
use App\Modules\Licensing\Actions\SuspendLicenseAction;
use App\Modules\Licensing\Http\Requests\LicenseReasonRequest;
use App\Modules\Licensing\Http\Requests\RenewExtendLicenseRequest;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Services\LicenseVerifier;
use App\Modules\Licensing\Services\SigningKeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * انتقالات آلة حالة الترخيص عبر Actions حصرًا (خطة التنفيذ §7) —
 * لا تعديل مباشر للحالة من المتحكمات أو الواجهة.
 */
final class LicenseLifecycleController
{
    /** التفعيل لا يحتاج سببًا — مسودة → نشط مع التوقيع. */
    public function activate(Request $request, License $license, ActivateLicenseAction $action): RedirectResponse
    {
        $action($request->user(), $license);

        return back()->with('status', __('licensing.activated'));
    }

    public function renew(RenewExtendLicenseRequest $request, License $license, RenewLicenseAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $license,
            (int) $request->input('duration_days'),
            null,
            $request->input('reason'),
        );

        return back()->with('status', __('licensing.renewed'));
    }

    public function extend(RenewExtendLicenseRequest $request, License $license, ExtendLicenseAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $license,
            (int) $request->input('duration_days'),
            $request->input('reason'),
        );

        return back()->with('status', __('licensing.extended'));
    }

    public function suspend(LicenseReasonRequest $request, License $license, SuspendLicenseAction $action): RedirectResponse
    {
        $action($request->user(), $license, (string) $request->input('reason'));

        return back()->with('status', __('licensing.suspended'));
    }

    public function resume(LicenseReasonRequest $request, License $license, ResumeLicenseAction $action): RedirectResponse
    {
        $action($request->user(), $license, (string) $request->input('reason'));

        return back()->with('status', __('licensing.resumed'));
    }

    public function revoke(LicenseReasonRequest $request, License $license, RevokeLicenseAction $action): RedirectResponse
    {
        $action($request->user(), $license, (string) $request->input('reason'));

        return back()->with('status', __('licensing.revoked'));
    }

    /** تقييم فوري (يُشغّله الجدول اليومي أيضًا §11) — إعادة توجيه صريحة لصفحة الترخيص. */
    public function evaluate(Request $request, License $license, EvaluateLicenseStatusAction $action): RedirectResponse
    {
        $action($request->user(), $license);

        return redirect()->route('licenses.show', $license)->with('status', __('licensing.evaluated'));
    }

    /**
     * تحقق محلي من آخر رمز موقّع — عرض نتيجة القرار (active/grace/expired...)
     * مع فحص الربط بالتثبيت. المحرك لا يحتاج شبكة (خطة التنفيذ §4.8).
     */
    public function verify(License $license): RedirectResponse
    {
        $token = (string) $license->signed_token;

        if ($token === '') {
            return back()->with('error', __('licensing.no_signed_token'));
        }

        $key = $license->last_issued_token_kid !== null
            ? SigningKeyService::byKid($license->last_issued_token_kid)
            : SigningKeyService::ensureActive();

        if ($key === null) {
            return back()->with('error', __('licensing.signing_key_missing'));
        }

        $decision = LicenseVerifier::verify(
            $token,
            $key->publicKeyBytes(),
            Carbon::now(),
            $license->installation->uid,
        );

        return redirect()->route('licenses.show', $license)
            ->with('verify_decision', $decision->decision)
            ->with('verify_warnings', $decision->warnings);
    }

    /** عرض آخر رمز موقّع (JWS) عبر الجلسة — معلن وقابل للتحقق بالمفتاح العام؛ لا كشف لأسرار. */
    public function token(License $license): RedirectResponse
    {
        if ((string) $license->signed_token === '') {
            return back()->with('error', __('licensing.no_signed_token'));
        }

        return back()->with('license_token', (string) $license->signed_token);
    }
}
