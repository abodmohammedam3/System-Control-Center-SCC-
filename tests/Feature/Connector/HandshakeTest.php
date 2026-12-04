<?php

namespace Tests\Feature\Connector;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Monitoring\Models\ConnectionStatusHistory;
use Database\Factories\LicenseFactory;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * POST /handshake — أول ربط (خطة التنفيذ §8-M6، مواصفات البناء §7.3/§6.1).
 */
final class HandshakeTest extends TestCase
{
    use SignsConnectorRequests;

    private const PATH = '/api/connector/v1/handshake';

    private Installation $installation;

    private InstallationCredential $credential;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->create();
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
    }

    public function test_valid_handshake_stores_connector_info_and_goes_online(): void
    {
        $payload = [
            'connector_version' => '1.0.0',
            'components' => [
                ['name' => 'System Core API', 'type' => 'backend_api', 'version' => '2.4.1'],
                ['name' => 'Admin Web', 'type' => 'web', 'version' => '2.4.0'],
            ],
            'environment' => [
                'php_version' => '8.4.28',
                'os' => 'Linux',
                'os_version' => '6.1.0',
                'hostname' => 'client-host-01',
                'secret' => 'يجب تنقيحه من الأرشفة',
            ],
        ];

        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.installation.uid', $this->installation->uid)
            ->assertJsonPath('data.installation.status', 'pending_activation')
            ->assertJsonPath('data.installation.activated', false)
            ->assertJsonPath('data.settings.heartbeat_interval_sec', 300)
            ->assertJsonPath('data.settings.offline_after_missed', 3)
            ->assertJsonPath('data.settings.clock_skew_sec', 300)
            ->assertJsonPath('data.license.algorithm', 'EdDSA')
            ->assertJsonPath('data.commands.types.0', 'refresh_license');

        $this->installation->refresh();

        $this->assertSame('1.0.0', $this->installation->connector_version);
        $this->assertCount(2, $this->installation->connector_components);
        $this->assertNotNull($this->installation->handshake_at);
        $this->assertArrayNotHasKey('secret', $this->installation->environment_meta ?? []); // تنقيح البيئة المغلقة
        $this->assertSame('online', $this->installation->connection_status);
        $this->assertSame(1, ConnectionStatusHistory::query()->where('installation_id', (string) $this->installation->id)->where('status', 'online')->count());

        $auditExists = AuditLog::query()
            ->where('actor_type', 'connector')
            ->where('action', 'connector.handshake')
            ->where('entity_id', (string) $this->installation->id)
            ->exists();
        $this->assertTrue($auditExists);
    }

    public function test_handshake_activates_pending_installation_with_valid_license(): void
    {
        LicenseFactory::new()->active()->create([
            'installation_id' => $this->installation->id,
        ]);

        $payload = ['connector_version' => '1.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.installation.status', 'active')
            ->assertJsonPath('data.installation.activated', true);

        $this->installation->refresh();
        $this->assertSame('active', $this->installation->status);
        $this->assertNotNull($this->installation->activated_at);

        $activationLogged = AuditLog::query()
            ->where('actor_type', 'connector')
            ->where('action', 'installations.status_changed')
            ->where('entity_id', (string) $this->installation->id)
            ->exists();
        $this->assertTrue($activationLogged);
    }

    public function test_handshake_does_not_activate_without_license(): void
    {
        $payload = ['connector_version' => '1.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.installation.status', 'pending_activation')
            ->assertJsonPath('data.installation.activated', false);

        $this->assertSame('pending_activation', $this->installation->refresh()->status);
    }

    public function test_handshake_does_not_activate_with_expired_license(): void
    {
        LicenseFactory::new()->expired()->create([
            'installation_id' => $this->installation->id,
        ]);

        $payload = ['connector_version' => '1.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.installation.activated', false);

        $this->assertSame('pending_activation', $this->installation->refresh()->status);
    }

    public function test_handshake_with_suspended_license_does_not_activate(): void
    {
        LicenseFactory::new()->suspended()->create([
            'installation_id' => $this->installation->id,
        ]);

        $payload = ['connector_version' => '1.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.installation.activated', false);
    }

    public function test_invalid_component_type_is_validation_error(): void
    {
        $payload = [
            'connector_version' => '1.0.0',
            'components' => [['name' => 'evil', 'type' => 'sql_shell']],
        ];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_components_limit_is_enforced(): void
    {
        $components = [];

        for ($i = 0; $i < 21; $i++) {
            $components[] = ['name' => 'c'.$i, 'type' => 'web'];
        }

        $payload = ['connector_version' => '1.0.0', 'components' => $components];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_repeated_handshake_with_idempotency_key_replays_response(): void
    {
        $payload = ['connector_version' => '1.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]];
        $body = $this->connectorBody($payload);

        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);
        $headers['X-SCC-Idempotency-Key'] = 'handshake-once-0001';

        $first = $this->postJson(self::PATH, $payload, $headers)->assertStatus(200);
        $this->assertSame(1, DB::table('idempotency_records')->count());

        // إعادة المحاولة الحقيقية توقّع بـ nonce جديد مع نفس مفتاح Idempotency
        $retryHeaders = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);
        $retryHeaders['X-SCC-Idempotency-Key'] = 'handshake-once-0001';

        $second = $this->postJson(self::PATH, $payload, $retryHeaders)->assertStatus(200);

        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame('true', $second->headers->get('X-SCC-Idempotent-Replay'));
    }

    public function test_idempotency_key_with_different_body_conflicts(): void
    {
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH,
            '{"connector_version":"1.0.0","components":[{"name":"core","type":"backend_api"}]}');
        $headers['X-SCC-Idempotency-Key'] = 'handshake-once-0002';

        $this->postJson(self::PATH, ['connector_version' => '1.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]], $headers)
            ->assertStatus(200);

        $headers2 = $this->signedHeaders($this->credential, 'POST', self::PATH,
            '{"connector_version":"2.0.0","components":[{"name":"core","type":"backend_api"}]}');
        $headers2['X-SCC-Idempotency-Key'] = 'handshake-once-0002';

        $this->postJson(self::PATH, ['connector_version' => '2.0.0', 'components' => [['name' => 'core', 'type' => 'backend_api']]], $headers2)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'IDEMPOTENCY_CONFLICT');
    }
}
