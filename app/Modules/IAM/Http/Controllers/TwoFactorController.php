<?php

namespace App\Modules\IAM\Http\Controllers;

use App\Modules\IAM\Actions\ConfirmTwoFactor;
use App\Modules\IAM\Actions\DisableTwoFactor;
use App\Modules\IAM\Actions\EnableTwoFactor;
use App\Modules\IAM\Actions\VerifyTwoFactorChallenge;
use App\Modules\IAM\Http\Requests\DisableTwoFactorRequest;
use App\Modules\IAM\Http\Requests\RegenerateRecoveryCodesRequest;
use App\Modules\IAM\Http\Requests\TwoFactorConfirmRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class TwoFactorController
{
    public function setup(Request $request, EnableTwoFactor $enable): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $data = $enable($user);

        return view('iam.setup_2fa', [
            'secret' => $data['secret'],
            'uri' => $data['uri'],
        ]);
    }

    public function confirm(TwoFactorConfirmRequest $request, ConfirmTwoFactor $confirm): RedirectResponse
    {
        $codes = $confirm($request->user(), (string) $request->input('code'));

        $request->session()->put('iam.2fa.confirmed_at', now()->toIso8601String());
        $request->session()->flash('iam.recovery_codes.once', $codes);

        return redirect()->route('2fa.codes');
    }

    public function codes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get('iam.recovery_codes.once');

        if ($codes === null) {
            return redirect()->route('dashboard');
        }

        $request->session()->forget('iam.recovery_codes.once');

        return view('iam.recovery_codes', ['codes' => $codes]);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('dashboard');
        }

        return view('auth.two_factor_challenge');
    }

    public function verify(Request $request, VerifyTwoFactorChallenge $verify): RedirectResponse
    {
        $verify($request->user(), (string) $request->input('code'));

        $request->session()->put('iam.2fa.confirmed_at', now()->toIso8601String());

        return redirect()->intended(route('dashboard'));
    }

    public function disable(DisableTwoFactorRequest $request, DisableTwoFactor $disable): RedirectResponse
    {
        $disable(
            $request->user(),
            (string) $request->input('current_password'),
            (string) $request->input('code'),
        );

        $request->session()->forget('iam.2fa.confirmed_at');

        return redirect()->route('dashboard')->with('status', __('iam.two_factor.disabled_ok'));
    }

    public function regenerate(RegenerateRecoveryCodesRequest $request, ConfirmTwoFactor $confirm): RedirectResponse
    {
        $codes = $confirm->regenerate($request->user(), (string) $request->input('current_password'));

        $request->session()->flash('iam.recovery_codes.once', $codes);

        return redirect()->route('2fa.codes');
    }
}
