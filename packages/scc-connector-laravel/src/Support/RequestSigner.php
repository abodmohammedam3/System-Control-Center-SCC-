<?php

namespace Scc\Connector\Support;

/**
 * صيغة توقيع طلبات Connector — المطابق لبروتوكول SCC (SCC-ADR-021):
 * message = METHOD "\n" PATH "\n" TIMESTAMP "\n" NONCE "\n" SHA256HEX(BODY)
 * signature = HMAC-SHA256(secret, message) hex صغيرة.
 *
 * PATH هو مسار الطلب بعد الـ host بلا query string، ويشمل الإصدار:
 * /api/connector/v1/heartbeat
 */
final class RequestSigner
{
    public static function message(string $method, string $path, string $timestamp, string $nonce, string $body): string
    {
        return strtoupper($method)
            ."\n".$path
            ."\n".$timestamp
            ."\n".$nonce
            ."\n".hash('sha256', $body);
    }

    public static function sign(string $message, string $secret): string
    {
        return hash_hmac('sha256', $message, $secret);
    }
}
