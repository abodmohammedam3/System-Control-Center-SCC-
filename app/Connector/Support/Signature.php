<?php

namespace App\Connector\Support;

/**
 * صيغة التوقيع الموثقة (خطة التنفيذ §4.8، CONNECTOR_PROTOCOL.md §5 — SCC-ADR-021):
 *
 *   message = METHOD "\n" PATH "\n" TIMESTAMP "\n" NONCE "\n" SHA256HEX(BODY)
 *   signature = HMAC-SHA256(secret, message) — hex صغيرة
 *
 * - METHOD: الحرف الكبير (POST/GET).
 * - PATH: مسار الطلب بلا query string (مثل /api/connector/v1/heartbeat).
 * - BODY: جسم الطلب الخام بايتات؛ GET جسمه نص فارغ.
 * - المقارنة حصراً عبر hash_equals (ثابتة زمنياً — §4.8).
 */
final class Signature
{
    /** بناء نص الرسالة الموقعة. */
    public static function message(string $method, string $path, string $timestamp, string $nonce, string $body): string
    {
        return strtoupper($method)
            ."\n".$path
            ."\n".$timestamp
            ."\n".$nonce
            ."\n".hash('sha256', $body);
    }

    /** حساب التوقيع بسر الاعتماد. */
    public static function compute(string $message, string $secret): string
    {
        return hash_hmac('sha256', $message, $secret);
    }

    /** مقارنة آمنة زمنياً. */
    public static function matches(string $expected, string $provided): bool
    {
        return hash_equals($expected, $provided);
    }
}
