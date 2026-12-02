<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Services\Totp;
use Illuminate\Validation\ValidationException;

/**
 * بدء تفعيل 2FA: توليد سر جديد (يُخزَّن مشفراً) وإرجاعه + otpauth URI مرة واحدة.
 * التفعيل لا يكتمل إلا عبر ConfirmTwoFactor.
 */
final class EnableTwoFactor
{
    /**
     * @return array{secret: string, uri: string}
     */
    public function __invoke(User $user): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages([
                'two_factor' => __('iam.two_factor.already_enabled'),
            ]);
        }

        // السر المعلق (بلا تفعيل) يُعاد استخدامه — تحديث الصفحة لا يبطل ما مسحه المستخدم
        if ($user->two_factor_secret !== null) {
            return [
                'secret' => $user->two_factor_secret,
                'uri' => Totp::uri($user->two_factor_secret, $user->email),
            ];
        }

        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_enabled_at' => null,
            'two_factor_recovery_codes' => null,
            'last_totp_step' => null,
        ])->save();

        AuditLogger::log('iam.2fa.setup_started', User::class, (string) $user->id);

        return [
            'secret' => $secret,
            'uri' => Totp::uri($secret, $user->email),
        ];
    }
}
