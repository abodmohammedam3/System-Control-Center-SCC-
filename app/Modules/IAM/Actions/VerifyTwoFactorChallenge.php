<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Services\Totp;
use Illuminate\Validation\ValidationException;

/**
 * تحقق تحدي TOTP عند الدخول (أو التحقق المستمر)، مع منع إعادة استخدام نفس الرمز
 * عبر last_totp_step، ودعم رموز الاسترداد الأحادية.
 */
final class VerifyTwoFactorChallenge
{
    public function __invoke(User $user, string $code): void
    {
        $trimmed = trim($code);

        // رمز استرداد بصيغة XXXX-XXXX (أو 16 حرفاً بلا شرطة)
        if (! preg_match('/^\d{'.Totp::DIGITS.'}$/', $trimmed)) {
            $confirmed = app(ConfirmTwoFactor::class)->consumeRecoveryCode($user, $trimmed);

            if (! $confirmed) {
                AuditLogger::log('iam.2fa.challenge_failed', User::class, (string) $user->id, null, null, [
                    'reason' => 'invalid_recovery_code',
                ]);

                throw ValidationException::withMessages([
                    'code' => __('iam.two_factor.invalid_code'),
                ]);
            }

            return;
        }

        $step = Totp::verify($user->two_factor_secret ?? '', $trimmed, $user->last_totp_step);

        if ($step === null) {
            AuditLogger::log('iam.2fa.challenge_failed', User::class, (string) $user->id, null, null, [
                'reason' => 'invalid_code',
            ]);

            throw ValidationException::withMessages([
                'code' => __('iam.two_factor.invalid_code'),
            ]);
        }

        $user->forceFill(['last_totp_step' => $step])->save();

        AuditLogger::log('iam.2fa.challenge_success', User::class, (string) $user->id);
    }
}
