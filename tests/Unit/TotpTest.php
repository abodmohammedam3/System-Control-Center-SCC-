<?php

namespace Tests\Unit;

use App\Modules\IAM\Services\Base32;
use App\Modules\IAM\Services\Totp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * متجهات اختبار RFC 6238 الرسمية (السر ASCII: 12345678901234567890).
 * القيم سداسية الأرقام مشتقة من متجهات الثمانية أرقام الرسمية.
 */
final class TotpTest extends TestCase
{
    private const RFC_SECRET_B32 = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    #[Test]
    public function rfc6238_test_vectors_sha1(): void
    {
        $vectors = [
            [59, '287082'],
            [1111111109, '081804'],
            [1234567890, '005924'],
            [2000000000, '279037'],
            [20000000000, '353130'], // من متجه الثمانية أرقام الرسمي 65353130
        ];

        foreach ($vectors as [$timestamp, $expected]) {
            $this->assertSame($expected, Totp::codeAt(self::RFC_SECRET_B32, Totp::stepAt($timestamp)), "TOTP code at T={$timestamp}");
        }
    }

    #[Test]
    public function verify_accepts_code_at_current_step(): void
    {
        $timestamp = 1234567890;
        $code = Totp::codeAt(self::RFC_SECRET_B32, Totp::stepAt($timestamp));

        $this->assertSame(Totp::stepAt($timestamp), Totp::verify(self::RFC_SECRET_B32, $code, null, $timestamp));
    }

    #[Test]
    public function verify_accepts_code_within_window(): void
    {
        $timestamp = 1234567890;
        $previousStepCode = Totp::codeAt(self::RFC_SECRET_B32, Totp::stepAt($timestamp) - 1);
        $nextStepCode = Totp::codeAt(self::RFC_SECRET_B32, Totp::stepAt($timestamp) + 1);

        $this->assertSame(Totp::stepAt($timestamp) - 1, Totp::verify(self::RFC_SECRET_B32, $previousStepCode, null, $timestamp));
        $this->assertSame(Totp::stepAt($timestamp) + 1, Totp::verify(self::RFC_SECRET_B32, $nextStepCode, null, $timestamp));
    }

    #[Test]
    public function verify_rejects_code_outside_window(): void
    {
        $timestamp = 1234567890;
        $farCode = Totp::codeAt(self::RFC_SECRET_B32, Totp::stepAt($timestamp) - 2);

        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, $farCode, null, $timestamp));
    }

    #[Test]
    public function verify_rejects_replayed_code_via_last_step(): void
    {
        $timestamp = 1234567890;
        $step = Totp::stepAt($timestamp);
        $code = Totp::codeAt(self::RFC_SECRET_B32, $step);

        $this->assertSame($step, Totp::verify(self::RFC_SECRET_B32, $code, null, $timestamp));
        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, $code, $step, $timestamp));
        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, $code, $step + 1, $timestamp));
    }

    #[Test]
    public function verify_accepts_newer_step_after_last_used(): void
    {
        $timestamp = 1234567890;
        $nextCode = Totp::codeAt(self::RFC_SECRET_B32, Totp::stepAt($timestamp) + 1);

        $this->assertSame(
            Totp::stepAt($timestamp) + 1,
            Totp::verify(self::RFC_SECRET_B32, $nextCode, Totp::stepAt($timestamp), $timestamp),
        );
    }

    #[Test]
    public function verify_rejects_malformed_code(): void
    {
        $timestamp = 1234567890;

        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, 'abcdef', null, $timestamp));
        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, '12345', null, $timestamp));
        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, '1234567', null, $timestamp));
        $this->assertNull(Totp::verify(self::RFC_SECRET_B32, '', null, $timestamp));
    }

    #[Test]
    public function generated_secret_roundtrips_through_base32(): void
    {
        $secret = Totp::generateSecret();

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertSame($secret, Base32::encode(Base32::decode($secret)));
    }

    #[Test]
    public function otpauth_uri_contains_required_parameters(): void
    {
        $uri = Totp::uri('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'admin@scc.local', 'SCC');

        $this->assertStringStartsWith('otpauth://totp/SCC%3Aadmin%40scc.local?', $uri);
        $this->assertStringContainsString('secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $uri);
        $this->assertStringContainsString('issuer=SCC', $uri);
        $this->assertStringContainsString('digits=6', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
