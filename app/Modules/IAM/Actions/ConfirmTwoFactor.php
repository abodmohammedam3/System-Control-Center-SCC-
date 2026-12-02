<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Services\Totp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * تأكيد تفعيل 2FA برمز صحيح: يفعّل الميزة ويولّد رموز استرداد أحادية الاستخدام.
 * رموز الاسترداد تُخزَّن HASHED فقط (sha256) وتُعرض نصاً مرة واحدة.
 */
final class ConfirmTwoFactor
{
    public function __invoke(User $user, string $code): array
    {
        if ($user->hasTwoFactorEnabled() || $user->two_factor_secret === null) {
            throw ValidationException::withMessages([
                'code' => __('iam.two_factor.no_pending_setup'),
            ]);
        }

        $step = Totp::verify($user->two_factor_secret, $code);

        if ($step === null) {
            AuditLogger::log('iam.2fa.confirm_failed', User::class, (string) $user->id);

            throw ValidationException::withMessages([
                'code' => __('iam.two_factor.invalid_code'),
            ]);
        }

        $plainCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_enabled_at' => now(),
            'last_totp_step' => $step,
            'two_factor_recovery_codes' => collect($plainCodes)
                ->map(fn (string $plain): string => $this->hashForStorage($plain))
                ->values()
                ->all(),
        ])->save();

        AuditLogger::log('iam.2fa.enabled', User::class, (string) $user->id);

        return $plainCodes;
    }

    /**
     * إعادة توليد رموز الاسترداد — تتطلب التحقق من كلمة المرور الحالية.
     *
     * @return list<string>
     */
    public function regenerate(User $user, string $currentPassword): array
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('iam.two_factor.wrong_password'),
            ]);
        }

        $plainCodes = $this->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => collect($plainCodes)
                ->map(fn (string $plain): string => $this->hashForStorage($plain))
                ->values()
                ->all(),
        ])->save();

        AuditLogger::log('iam.2fa.recovery_codes_regenerated', User::class, (string) $user->id);

        return $plainCodes;
    }

    /**
     * استهلاك رمز استرداد أحادي الاستخدام. يعيد true إن نجح.
     */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $hashes = collect($user->two_factor_recovery_codes ?? []);
        $target = $this->hashForStorage($code);

        if (! $hashes->contains($target)) {
            return false;
        }

        $remaining = $hashes->reject(fn (string $hash): bool => hash_equals($hash, $target))->values()->all();

        $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();

        AuditLogger::log('iam.2fa.recovery_code_used', User::class, (string) $user->id, null, null, [
            'remaining_codes' => count($remaining),
        ]);

        return true;
    }

    /** @return list<string> */
    private function generateRecoveryCodes(): array
    {
        $count = (int) config('scc.iam.recovery_codes_count', 8);
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4))).'-'.strtoupper(bin2hex(random_bytes(4)));
        }

        return $codes;
    }

    /**
     * التخزين والمقارنة كلاهما على الصيغة الموحدة (بلا شرطة، أحرف كبيرة) — لا نص خام أبداً.
     */
    private function hashForStorage(string $code): string
    {
        return hash('sha256', $this->normalize($code));
    }

    private function normalize(string $code): string
    {
        return strtoupper(str_replace('-', '', trim($code)));
    }
}
