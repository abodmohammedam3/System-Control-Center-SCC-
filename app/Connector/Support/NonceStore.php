<?php

namespace App\Connector\Support;

use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * مخزن Nonces — منع إعادة الإرسال (خطة التنفيذ §4.8):
 * - الإدعاء الذرّي: إدخال (key_id, nonce) بقيود فريدة؛ تعارض الإدخال يعني
 *   إعادة إرسال مُلتقطة (REPLAY_DETECTED) — آمن حتى مع طلبات متزامنة.
 * - حياة الـ nonce = max(2 × clock_skew_sec, 600) ثانية — تضمن تغطية نافذة
 *   انحراف الساعة كاملة حتى مع ضبط الانحراف أعلى من الافتراضي (SCC-ADR-021).
 * - التنظيف المجدول يحذف المنتهية يومياً (§11).
 */
final class NonceStore
{
    /** حياة الـ nonce بالثواني وفق الإعداد الحالي. */
    public static function ttlSeconds(): int
    {
        $skew = (int) SettingsRepository::get('clock_skew_sec', 300);

        return max($skew * 2, 600);
    }

    /** إدعاء الـ nonce ذرياً — false يعني إعادة إرسال. */
    public static function claim(string $keyId, string $nonce): bool
    {
        try {
            DB::table('api_nonces')->insert([
                'id' => (string) Str::ulid(),
                'key_id' => $keyId,
                'nonce' => $nonce,
                'expires_at' => now()->addSeconds(self::ttlSeconds()),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
