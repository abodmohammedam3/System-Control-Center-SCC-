<?php

namespace App\Modules\IAM\Services;

/**
 * توليد/تحقق TOTP وفق RFC 6238: HMAC-SHA1، فترة 30 ثانية، 6 أرقام، نافذة ±1.
 * حماية إعادة الاستخدام (Replay): لا يُقبل خطوة زمنية ≤ آخر خطوة مستخدمة (last_totp_step).
 * القرار: SCC-ADR-012 — تنفيذ داخلي مُختبَر بمتجهات RFC بدل حزمة خارجية.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    public const WINDOW = 1;

    public static function generateSecret(): string
    {
        return Base32::encode(random_bytes(20));
    }

    public static function uri(string $secret, string $email, string $issuer = 'SCC'): string
    {
        $label = rawurlencode($issuer.':'.$email);
        $issuerParam = rawurlencode($issuer);

        return 'otpauth://totp/'.$label.'?secret='.$secret.'&issuer='.$issuerParam
            .'&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::PERIOD;
    }

    public static function stepAt(int $timestamp): int
    {
        return intdiv($timestamp, self::PERIOD);
    }

    public static function codeAt(string $secret, int $step): string
    {
        $decoded = Base32::decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $decoded, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);
        $modulus = 10 ** self::DIGITS;

        return str_pad((string) ($value % $modulus), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * تحقق من الرمز مقابل النافذة المسموحة. يعيد الخطوة الزمنية المقبولة أو null.
     * يستخدم hash_equals لمقاومة تحليل التوقيت، ويرفض أي خطوة ≤ lastStep (منع إعادة الاستخدام).
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $timestamp = null, int $window = self::WINDOW): ?int
    {
        $code = trim($code);

        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $code)) {
            return null;
        }

        $currentStep = self::stepAt($timestamp ?? time());

        for ($offset = -$window; $offset <= $window; $offset++) {
            $candidate = $currentStep + $offset;

            if ($candidate <= 0) {
                continue;
            }

            if (hash_equals(self::codeAt($secret, $candidate), $code)) {
                if ($lastStep !== null && $candidate <= $lastStep) {
                    return null;
                }

                return $candidate;
            }
        }

        return null;
    }
}
