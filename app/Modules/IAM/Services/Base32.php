<?php

namespace App\Modules\IAM\Services;

/**
 * ترميز/فك Base32 وفق RFC 4648 (أبجدية A-Z2-7) — مستخدم من طرف TOTP فقط.
 */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $bytes): string
    {
        $output = '';
        $bits = 0;
        $value = 0;
        $length = strlen($bytes);

        for ($i = 0; $i < $length; $i++) {
            $value = ($value << 8) | ord($bytes[$i]);
            $bits += 8;

            while ($bits >= 5) {
                $output .= self::ALPHABET[($value >> ($bits - 5)) & 31];
                $bits -= 5;
            }
        }

        if ($bits > 0) {
            $output .= self::ALPHABET[($value << (5 - $bits)) & 31];
        }

        return $output;
    }

    public static function decode(string $encoded): string
    {
        // الفواصل الشائعة تُسقط بهدوء (شرطة، مسافة، الحشوة '='), وأي حرف آخر خارج الأبجدية استثناء.
        $clean = strtoupper((string) preg_replace('/[\s\-=]/', '', $encoded));
        $bits = 0;
        $value = 0;
        $output = '';

        for ($i = 0, $n = strlen($clean); $i < $n; $i++) {
            $position = strpos(self::ALPHABET, $clean[$i]);

            if ($position === false) {
                throw new \InvalidArgumentException('Invalid Base32 character: '.$clean[$i]);
            }

            $value = ($value << 5) | $position;
            $bits += 5;

            if ($bits >= 8) {
                $output .= chr(($value >> ($bits - 8)) & 255);
                $bits -= 8;
            }
        }

        return $output;
    }
}
