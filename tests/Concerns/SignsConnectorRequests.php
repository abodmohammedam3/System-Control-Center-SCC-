<?php

namespace Tests\Concerns;

use App\Modules\Installations\Models\InstallationCredential;

/**
 * مساعد توقيع طلبات Connector في الاختبارات — نفس صيغة SCC-ADR-021:
 * HMAC-SHA256 على METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256HEX(BODY).
 */
trait SignsConnectorRequests
{
    /**
     * ترميز جسم الطلب — يجب أن يطابق ما يرسله عميل JSON حرفياً:
     * json_encode الافتراضي (لا UNESCAPED flags) كما يفعل Laravel's postJson.
     */
    protected function connectorBody(array $payload): string
    {
        return (string) json_encode($payload);
    }

    /** ترويسات طلب موقّع صحيح. */
    protected function signedHeaders(
        InstallationCredential $credential,
        string $method,
        string $path,
        string $body = '',
        ?int $timestamp = null,
        ?string $nonce = null,
        ?string $secretOverride = null,
    ): array {
        $timestamp ??= now()->getTimestamp();
        $nonce ??= bin2hex(random_bytes(16));

        $message = strtoupper($method)."\n".$path."\n".$timestamp."\n".$nonce."\n".hash('sha256', $body);
        $signature = hash_hmac('sha256', $message, $secretOverride ?? (string) $credential->secret_encrypted);

        return [
            'X-SCC-Key-Id' => $credential->key_id,
            'X-SCC-Timestamp' => (string) $timestamp,
            'X-SCC-Nonce' => $nonce,
            'X-SCC-Signature' => $signature,
        ];
    }
}
