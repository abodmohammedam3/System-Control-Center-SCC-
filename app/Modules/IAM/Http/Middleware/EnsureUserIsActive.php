<?php

namespace App\Modules\IAM\Http\Middleware;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * المستخدم الذي أصبح غير نشط (disabled) أثناء الجلسة يُسجَّل خروجه فوراً.
 */
final class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            AuditLogger::log('auth.session_invalidated', User::class, (string) $user->id, null, null, [
                'reason' => 'user_disabled',
            ], $request->ip(), $request->userAgent());

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', __('iam.auth.account_disabled'));
        }

        return $next($request);
    }
}
