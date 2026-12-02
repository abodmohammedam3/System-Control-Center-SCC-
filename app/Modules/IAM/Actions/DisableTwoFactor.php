<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Services\Totp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * تعطيل 2FA — يتطلب كلمة المرور الحالية ورمز TOTP صالحاً.
 * إذا كان دور المستخدم مفروضاً عليه 2FA فسيُعاد توجيهه للتفعيل عند أول طلب تالٍ.
 */
final class DisableTwoFactor
{
    public function __invoke(User $user, string $currentPassword, string $code): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages([
                'two_factor' => __('iam.two_factor.not_enabled'),
            ]);
        }

        if (! Hash::check($currentPassword, $user->password)) {
            AuditLogger::log('iam.2fa.disable_failed', User::class, (string) $user->id, null, null, [
                'reason' => 'wrong_password',
            ]);

            throw ValidationException::withMessages([
                'current_password' => __('iam.two_factor.wrong_password'),
            ]);
        }

        $step = Totp::verify($user->two_factor_secret ?? '', $code, $user->last_totp_step);

        if ($step === null) {
            AuditLogger::log('iam.2fa.disable_failed', User::class, (string) $user->id, null, null, [
                'reason' => 'invalid_code',
            ]);

            throw ValidationException::withMessages([
                'code' => __('iam.two_factor.invalid_code'),
            ]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_enabled_at' => null,
            'two_factor_recovery_codes' => null,
            'last_totp_step' => null,
        ])->save();

        AuditLogger::log('iam.2fa.disabled', User::class, (string) $user->id);
    }
}
