<?php

namespace Tests\Unit;

use App\Modules\Audit\Services\AuditLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AuditRedactionTest extends TestCase
{
    #[Test]
    public function redacts_sensitive_keys_at_top_level(): void
    {
        $result = AuditLogger::redact([
            'email' => 'a@b.c',
            'password' => 'super-secret',
            'current_password' => 'another',
            'two_factor_secret' => 'GEZD',
        ]);

        $this->assertSame('a@b.c', $result['email']);
        $this->assertSame('[REDACTED]', $result['password']);
        $this->assertSame('[REDACTED]', $result['current_password']);
        $this->assertSame('[REDACTED]', $result['two_factor_secret']);
    }

    #[Test]
    public function redacts_nested_values(): void
    {
        $result = AuditLogger::redact([
            'user' => [
                'name' => 'Ali',
                'auth_meta' => ['token' => 'tok-1', 'note' => 'safe'],
            ],
        ]);

        $this->assertSame('Ali', $result['user']['name']);
        $this->assertSame('[REDACTED]', $result['user']['auth_meta']['token']);
        $this->assertSame('safe', $result['user']['auth_meta']['note']);
    }

    #[Test]
    public function handles_null(): void
    {
        $this->assertNull(AuditLogger::redact(null));
    }

    #[Test]
    public function case_insensitive_key_matching(): void
    {
        $result = AuditLogger::redact(['PASSWORD' => 'x', 'Password' => 'y']);

        $this->assertSame('[REDACTED]', $result['PASSWORD']);
        $this->assertSame('[REDACTED]', $result['Password']);
    }
}
