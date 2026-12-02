<?php

namespace App\Modules\IAM\Http\Middleware;

use App\Modules\Audit\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * إنكار افتراضي (Deny by default) — يمرر فقط إذا امتلك المستخدم إحدى الصلاحيات المطلوبة.
 * محاولات الرفض المصرح بها تُسجَّل في Audit (auth.access.denied).
 */
final class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user !== null) {
            foreach ($permissions as $permission) {
                if ($user->can($permission)) {
                    return $next($request);
                }
            }
        }

        AuditLogger::log('auth.access.denied', 'route', $request->getPathInfo(), null, null, [
            'required_permissions' => $permissions,
            'method' => $request->method(),
        ], $request->ip(), $request->userAgent());

        abort(403, __('iam.auth.forbidden'));
    }
}
