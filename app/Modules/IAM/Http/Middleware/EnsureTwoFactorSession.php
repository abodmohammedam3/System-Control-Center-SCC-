<?php

namespace App\Modules\IAM\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * بوابة جلسة IAM بعد الدخول:
 * - مستخدم مفعّل 2FA ولم يثبت رمزاً في الجلسة → تحدي 2FA.
 * - مستخدم من دور حساس بلا 2FA → تفعيل إجباري.
 * المسارات المستثناة تُعرَّف في EXCEPT لتجنب حلقات التوجيه.
 */
final class EnsureTwoFactorSession
{
    private const EXCEPT = [
        '2fa.challenge',
        '2fa.verify',
        '2fa.setup',
        '2fa.confirm',
        '2fa.codes',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if ($routeName !== null && in_array($routeName, self::EXCEPT, true)) {
            return $next($request);
        }

        if ($user->hasTwoFactorEnabled() && ! $request->session()->has('iam.2fa.confirmed_at')) {
            return redirect()->route('2fa.challenge');
        }

        if (! $user->hasTwoFactorEnabled() && $user->requiresTwoFactor()) {
            return redirect()->route('2fa.setup');
        }

        return $next($request);
    }
}
