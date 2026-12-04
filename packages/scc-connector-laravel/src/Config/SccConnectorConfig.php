<?php

namespace Scc\Connector\Config;

/**
 * إعدادات اتصال Connector — تُحمَّل من config('scc-connector') أو env مباشرة.
 * السر (HMAC secret) لا يُسجل ولا يُعرض أبداً — يُقرأ مرة عند البناء.
 */
final class SccConnectorConfig
{
    public function __construct(
        public readonly string $baseUrl,
        public readonly string $keyId,
        public readonly string $secret,
        public readonly int $timeoutSeconds = 10,
        public readonly bool $verifyTls = true,
    ) {}

    /** بناء من مصفوفة (config file) — المفاتيح: base_url, key_id, secret, timeout, verify. */
    public static function fromArray(array $config): self
    {
        foreach (['base_url', 'key_id', 'secret'] as $required) {
            if (empty($config[$required])) {
                throw new \InvalidArgumentException("SCC connector config missing [{$required}].");
            }
        }

        return new self(
            rtrim((string) $config['base_url'], '/'),
            (string) $config['key_id'],
            (string) $config['secret'],
            (int) ($config['timeout'] ?? 10),
            (bool) ($config['verify'] ?? true),
        );
    }

    public static function fromEnv(): self
    {
        return self::fromArray([
            'base_url' => (string) env('SCC_BASE_URL', ''),
            'key_id' => (string) env('SCC_KEY_ID', ''),
            'secret' => (string) env('SCC_SECRET', ''),
            'timeout' => (int) env('SCC_TIMEOUT', 10),
            'verify' => (bool) env('SCC_VERIFY_TLS', true),
        ]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'base_url' => $this->baseUrl,
            'key_id' => $this->keyId,
            'secret' => $this->secret,
            'timeout' => $this->timeoutSeconds,
            'verify' => $this->verifyTls,
        ];
    }
}
