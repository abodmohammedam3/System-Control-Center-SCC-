<?php

namespace App\Modules\IAM\Http\Controllers;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Actions\AuthenticateUser;
use App\Modules\IAM\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class LoginController
{
    public function create(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(LoginRequest $request, AuthenticateUser $authenticate): RedirectResponse
    {
        $result = $authenticate->attempt(
            (string) $request->input('email'),
            (string) $request->input('password'),
            (string) $request->ip(),
            (string) $request->userAgent(),
        );

        if ($result->outcome === 'ok' && $result->user !== null) {
            Auth::login($result->user);
            $request->session()->regenerate();

            // توجيه مباشر وفق حالة 2FA؛ الوسيط iam.session يبقى خط الدفاع الخادمي.
            if ($result->user->hasTwoFactorEnabled()) {
                return redirect()->route('2fa.challenge');
            }

            if ($result->user->requiresTwoFactor()) {
                return redirect()->route('2fa.setup');
            }

            return redirect()->intended(route('dashboard'));
        }

        $errorKey = match ($result->outcome) {
            'locked' => 'iam.auth.locked',
            'disabled' => 'iam.auth.disabled',
            default => 'iam.auth.failed',
        };

        return back()
            ->withErrors(['email' => __($errorKey)])
            ->onlyInput('email');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            AuditLogger::log('auth.logout', User::class, (string) $user->getAuthIdentifier(), null, null, null, $request->ip(), $request->userAgent());
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
