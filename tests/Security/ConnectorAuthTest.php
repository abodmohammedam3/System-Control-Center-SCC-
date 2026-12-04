<?php

namespace Tests\Security;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * اختبارات أمن قناة Connector — بنود اختبارات M6 الصريحة (خطة التنفيذ §8-M6):
 * توقيع خاطئ، Nonce مكرر (Replay)، Timestamp قديم، Key ملغى، Installation ID مزيف،
 * حد المعدل، والتثبيت المعلق. كل الرفض عبر الغلاف الموحد بالأكواد الثابتة.
 */
final class ConnectorAuthTest extends TestCase
{
    use SignsConnectorRequests;

    private const HEARTBEAT_PATH = '/api/connector/v1/heartbeat';

    private Installation $installation;

    private InstallationCredential $credential;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
    }

    public function test_missing_headers_are_rejected(): void
    {
        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'])
            ->assertStatus(400)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'MISSING_HEADERS');
    }

    public function test_malformed_headers_are_rejected(): void
    {
        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], [
            'X-SCC-Key-Id' => str_repeat('a', 65),
            'X-SCC-Timestamp' => (string) now()->getTimestamp(),
            'X-SCC-Nonce' => bin2hex(random_bytes(16)),
            'X-SCC-Signature' => str_repeat('0', 64),
        ])->assertStatus(401)->assertJsonPath('error.code', 'INVALID_SIGNATURE');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], [
            'X-SCC-Key-Id' => $this->credential->key_id,
            'X-SCC-Timestamp' => 'not-a-number',
            'X-SCC-Nonce' => bin2hex(random_bytes(16)),
            'X-SCC-Signature' => str_repeat('0', 64),
        ])->assertStatus(401)->assertJsonPath('error.code', 'INVALID_SIGNATURE');
    }

    public function test_unknown_key_id_is_rejected_without_leaking_existence(): void
    {
        $unknown = InstallationCredential::factory()->make(['key_id' => 'scc_missing_key']);
        $unknown->setRelation('installation', $this->installation);

        $headers = $this->signedHeaders($unknown, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'INVALID_SIGNATURE')
            ->assertJsonPath('error.message', 'مصادقة Connector فشلت.');
    }

    public function test_revoked_key_is_rejected(): void
    {
        $this->credential->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_reason' => 'اختبار الإلغاء',
        ])->save();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'CREDENTIAL_UNUSABLE');
    }

    public function test_expired_rotating_key_is_rejected(): void
    {
        $this->credential->forceFill(['status' => 'rotating', 'expires_at' => now()->subHour()])->save();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'CREDENTIAL_UNUSABLE');
    }

    public function test_rotating_key_within_overlap_is_accepted(): void
    {
        $this->credential->forceFill(['status' => 'rotating', 'expires_at' => now()->addHours(24)])->save();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(200)
            ->assertJsonPath('ok', true);
    }

    public function test_wrong_signature_is_rejected(): void
    {
        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');
        $headers['X-SCC-Signature'] = str_repeat('f', 64);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'INVALID_SIGNATURE');

        // توقيع بسر خاطئ تماماً (اعتماد تثبيت آخر)
        $other = InstallationCredential::factory()->create([
            'installation_id' => Installation::factory()->active()->create()->id,
        ]);

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}', null, null, $other->secret_encrypted);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'INVALID_SIGNATURE');
    }

    public function test_replayed_request_is_detected_even_with_valid_signature(): void
    {
        $body = json_encode(['health' => 'ok'], JSON_UNESCAPED_SLASHES);
        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, $body);

        $this->postJson(self::HEARTBEAT_PATH, json_decode($body, true), $headers)->assertStatus(200);

        // إعادة الإرسال بنفس الترويسات والجسم — التوقيع صحيح لكن الـ nonce مستهلك
        $this->postJson(self::HEARTBEAT_PATH, json_decode($body, true), $headers)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REPLAY_DETECTED');
    }

    public function test_same_nonce_across_requests_is_rejected(): void
    {
        $nonce = bin2hex(random_bytes(16));
        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}', null, $nonce);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(200);

        // نفس الـ nonce مع جسم مختلف وتوقيع صحيح — ما يزال Replay
        $headers2 = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"degraded"}', null, $nonce);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'degraded'], $headers2)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REPLAY_DETECTED');
    }

    public function test_stale_timestamp_is_rejected_as_clock_skew(): void
    {
        $stale = now()->getTimestamp() - 301; // الافتراضي 300 ثانية

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}', $stale);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'CLOCK_SKEW');
    }

    public function test_future_timestamp_beyond_skew_is_rejected(): void
    {
        $future = now()->getTimestamp() + 400;

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}', $future);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'CLOCK_SKEW');
    }

    public function test_clock_skew_setting_is_respected(): void
    {
        SettingsRepository::set('clock_skew_sec', 3600);

        // ±330 ثانية مقبولة الآن بعد رفع الإعداد
        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}', now()->getTimestamp() - 330);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(200);
    }

    public function test_suspended_installation_is_rejected_after_authentication(): void
    {
        $this->installation->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspend_reason' => 'مخالفة'])->save();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'INSTALLATION_SUSPENDED')
            ->assertJsonPath('error.details.status', 'suspended');
    }

    public function test_expired_installation_is_rejected_after_authentication(): void
    {
        $this->installation->forceFill(['status' => 'expired'])->save();

        $headers = $this->signedHeaders($this->credential, 'GET', '/api/connector/v1/license');

        $this->get('/api/connector/v1/license', $headers)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'INSTALLATION_SUSPENDED');
    }

    public function test_maintenance_installation_still_connects(): void
    {
        $this->installation->forceFill([
            'status' => 'maintenance',
            'maintenance_started_at' => now(),
            'maintenance_reason' => 'صيانة مجدولة',
        ])->save();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(200);
    }

    public function test_body_installation_id_is_ignored_binding_comes_from_key(): void
    {
        // محاولة تزوير: جسم الطلب يدّعي تثبيتاً آخر — الربط من key_id حصراً (§4.8)
        $otherInstallation = Installation::factory()->active()->create();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH,
            json_encode(['health' => 'ok', 'installation_id' => $otherInstallation->id, 'uid' => $otherInstallation->uid], JSON_UNESCAPED_SLASHES));

        $this->postJson(self::HEARTBEAT_PATH, [
            'health' => 'ok',
            'installation_id' => $otherInstallation->id,
            'uid' => $otherInstallation->uid,
        ], $headers)->assertStatus(200);

        $this->assertSame($this->installation->refresh()->connection_status, 'online');
        $this->assertSame($otherInstallation->refresh()->connection_status, 'never_connected');
        $this->assertSame($otherInstallation->heartbeats()->count(), 0);
        $this->assertSame($this->installation->heartbeats()->count(), 1);
    }

    public function test_rate_limit_per_key_id_is_enforced(): void
    {
        SettingsRepository::set('api_rate_limit_per_min', 3);
        RateLimiter::clear('connector:'.$this->credential->key_id);

        for ($i = 0; $i < 3; $i++) {
            $headers = $this->signedHeaders($this->credential, 'GET', '/api/connector/v1/license');
            $this->get('/api/connector/v1/license', $headers)->assertStatus(403); // لا ترخيص — لكن المصادقة نجحت
        }

        $headers = $this->signedHeaders($this->credential, 'GET', '/api/connector/v1/license');

        $response = $this->get('/api/connector/v1/license', $headers);

        $response->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
        $this->assertNotNull($response->headers->get('Retry-After'));
    }

    public function test_rate_limit_is_per_credential_not_global(): void
    {
        SettingsRepository::set('api_rate_limit_per_min', 1);
        RateLimiter::clear('connector:'.$this->credential->key_id);

        $headers = $this->signedHeaders($this->credential, 'GET', '/api/connector/v1/license');
        $this->get('/api/connector/v1/license', $headers);

        // اعتماد تثبيت آخر له عدّاده الخاص — لا يتأثر
        $other = InstallationCredential::factory()->create([
            'installation_id' => Installation::factory()->active()->create()->id,
        ]);
        $otherHeaders = $this->signedHeaders($other, 'GET', '/api/connector/v1/license');

        $this->get('/api/connector/v1/license', $otherHeaders)
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }

    public function test_successful_authentication_updates_last_used_at(): void
    {
        $this->credential->forceFill(['last_used_at' => now()->subHours(5)])->save();

        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(200);

        $this->assertTrue($this->credential->refresh()->last_used_at->gt(now()->subMinute()));
    }

    public function test_failed_authentication_is_not_audited_as_connector_action(): void
    {
        $headers = $this->signedHeaders($this->credential, 'POST', self::HEARTBEAT_PATH, '{"health":"ok"}');
        $headers['X-SCC-Signature'] = str_repeat('f', 64);

        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(401);

        $connectorActions = AuditLog::query()->where('actor_type', 'connector')->count();
        $this->assertSame(0, $connectorActions);
    }
}
