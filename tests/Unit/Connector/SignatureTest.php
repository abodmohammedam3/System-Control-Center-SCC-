<?php

namespace Tests\Unit\Connector;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\Envelope;
use App\Connector\Support\Signature;
use Tests\TestCase;

/**
 * صيغة توقيع قناة Connector — SCC-ADR-021 (خطة التنفيذ §4.8):
 * message = METHOD\nPATH\nTIMESTAMP\nNONCE\nSHA256HEX(BODY)
 * (TestCase المشروع مطلوب لأن Envelope يستخدم حاوية التطبيق للاستجابات).
 */
final class SignatureTest extends TestCase
{
    public function test_message_format_is_exact(): void
    {
        $body = '{"health":"ok"}';
        $expected = "POST\n/api/connector/v1/heartbeat\n1700000000\nabc12345\n".hash('sha256', $body);

        $this->assertSame(
            $expected,
            Signature::message('POST', '/api/connector/v1/heartbeat', '1700000000', 'abc12345', $body),
        );
    }

    public function test_method_is_uppercased(): void
    {
        $message = Signature::message('get', '/x', '1', 'abcdefgh', '');

        $this->assertStringStartsWith("GET\n", $message);
    }

    public function test_empty_body_hashes_sha256_of_empty_string(): void
    {
        $message = Signature::message('GET', '/x', '1', 'abcdefgh', '');

        $this->assertStringEndsWith(hash('sha256', ''), $message);
    }

    public function test_compute_and_match_roundtrip(): void
    {
        $message = Signature::message('POST', '/x', '1', 'abcdefgh', 'payload');
        $secret = 'top-secret-material';

        $signature = Signature::compute($message, $secret);

        $this->assertTrue(Signature::matches($signature, $signature));
        $this->assertSame(64, strlen($signature));
    }

    public function test_tampered_message_does_not_match(): void
    {
        $secret = 'top-secret-material';
        $signature = Signature::compute(Signature::message('POST', '/x', '1', 'abcdefgh', 'payload'), $secret);

        $tampered = Signature::compute(Signature::message('POST', '/y', '1', 'abcdefgh', 'payload'), $secret);

        $this->assertFalse(Signature::matches($signature, $tampered));
    }

    public function test_wrong_secret_does_not_match(): void
    {
        $message = Signature::message('POST', '/x', '1', 'abcdefgh', 'payload');

        $this->assertFalse(
            Signature::matches(
                Signature::compute($message, 'secret-a'),
                Signature::compute($message, 'secret-b'),
            ),
        );
    }

    public function test_error_codes_map_to_documented_http_statuses(): void
    {
        $this->assertSame(401, ConnectorError::InvalidSignature->status());
        $this->assertSame(401, ConnectorError::CredentialUnusable->status());
        $this->assertSame(409, ConnectorError::ReplayDetected->status());
        $this->assertSame(400, ConnectorError::ClockSkew->status());
        $this->assertSame(403, ConnectorError::InstallationSuspended->status());
        $this->assertSame(403, ConnectorError::LicenseExpired->status());
        $this->assertSame(429, ConnectorError::RateLimited->status());
        $this->assertSame(422, ConnectorError::ValidationError->status());
        $this->assertSame(404, ConnectorError::NotFound->status());
        $this->assertSame(409, ConnectorError::IdempotencyConflict->status());
        $this->assertSame(409, ConnectorError::CommandExpired->status());
    }

    public function test_envelope_shapes_are_uniform(): void
    {
        $ok = Envelope::ok(['a' => 1]);
        $fail = Envelope::fail(ConnectorError::ReplayDetected, 'مكرر');

        $okData = json_decode($ok->getContent(), true);
        $failData = json_decode($fail->getContent(), true);

        $this->assertTrue($okData['ok']);
        $this->assertSame(['a' => 1], $okData['data']);
        $this->assertNull($okData['error']);
        $this->assertArrayHasKey('server_time', $okData);

        $this->assertFalse($failData['ok']);
        $this->assertNull($failData['data']);
        $this->assertSame('REPLAY_DETECTED', $failData['error']['code']);
        $this->assertSame(409, $fail->getStatusCode());
        $this->assertArrayHasKey('server_time', $failData);
    }
}
