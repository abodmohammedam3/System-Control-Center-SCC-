<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\DTOs\AuthenticationResult;
use Illuminate\Support\Facades\Hash;

/**
 * محاولة دخول موظف إدارة:
 * - تحقق كلمات المرور عبر Hash::check فقط (التحقق في الخادم).
 * - قفل مؤقت بعد العدد الأقصى للمحاولات الفاشلة (config/scc.iam).
 * - كل محاولة ناجحة أو فاشلة تُسجَّل في Audit دون أي كلمة مرور أو سر.
 */
final class AuthenticateUser
{
    public function attempt(string $email, string $password, string $ip, string $userAgent): AuthenticationResult
    {
        $user = User::query()->where('email', mb_strtolower($email))->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            if ($user !== null) {
                $this->registerFailure($user, $ip, $userAgent, 'bad_password');
            } else {
                AuditLogger::log('auth.login.failed', User::class, null, null, null, [
                    'reason' => 'unknown_email',
                    'email' => mb_strtolower($email),
                ], $ip, $userAgent);
            }

            return AuthenticationResult::failed();
        }

        if ($user->status !== 'active') {
            AuditLogger::log('auth.login.failed', User::class, (string) $user->id, null, null, [
                'reason' => 'user_disabled',
            ], $ip, $userAgent);

            return AuthenticationResult::disabled();
        }

        if ($user->isLocked()) {
            AuditLogger::log('auth.login.failed', User::class, (string) $user->id, null, null, [
                'reason' => 'account_locked',
                'locked_until' => $user->locked_until?->toIso8601String(),
            ], $ip, $userAgent);

            return AuthenticationResult::locked();
        }

        $user->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        AuditLogger::log('auth.login.success', User::class, (string) $user->id, null, null, null, $ip, $userAgent, null, $user);

        return AuthenticationResult::success($user);
    }

    private function registerFailure(User $user, string $ip, string $userAgent, string $reason): void
    {
        $maxAttempts = (int) config('scc.iam.max_failed_logins', 5);
        $attempts = $user->failed_login_count + 1;
        $lockedUntil = $attempts >= $maxAttempts
            ? now()->addMinutes((int) config('scc.iam.lockout_minutes', 15))
            : $user->locked_until;

        $user->forceFill([
            'failed_login_count' => $attempts,
            'locked_until' => $lockedUntil,
        ])->save();

        AuditLogger::log('auth.login.failed', User::class, (string) $user->id, null, null, [
            'reason' => $reason,
            'attempt' => $attempts,
            'locked' => $lockedUntil !== null,
        ], $ip, $userAgent);
    }
}
