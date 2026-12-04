<?php

namespace Tests\Feature\Connector;

use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use App\Modules\Monitoring\Models\Heartbeat;
use Database\Factories\LicenseFactory;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * POST /heartbeat — النبضة الدورية (خطة التنفيذ §8-M6، مواصفات البناء §7.3).
 */
final class HeartbeatTest extends TestCase
{
    use SignsConnectorRequests;

    private const PATH = '/api/connector/v1/heartbeat';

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

    public function test_valid_heartbeat_records_row_and_goes_online(): void
    {
        $payload = [
            'connector_version' => '1.0.0',
            'app_version' => '2.4.1',
            'health' => 'ok',
            'metrics' => ['cpu_pct' => 12.5, 'mem_mb' => 512],
        ];

        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.installation.status', 'active')
            ->assertJsonPath('data.installation.connection_status', 'online')
            ->assertJsonPath('data.settings.heartbeat_interval_sec', 300)
            ->assertJsonPath('data.available_updates', [])
            ->assertJsonPath('data.pending_commands', []);

        $this->assertSame(1, Heartbeat::query()->where('installation_id', (string) $this->installation->id)->count());
        $this->assertSame('ok', Heartbeat::query()->first()->health);
        $this->assertSame('online', $this->installation->refresh()->connection_status);
        $this->assertNotNull($this->installation->last_heartbeat_at);
        $this->assertSame('2.4.1', $this->installation->last_heartbeat_at === null ? null : Heartbeat::query()->first()->app_version);
    }

    public function test_heartbeat_returns_license_token_only_when_kid_changed(): void
    {
        LicenseFactory::new()->active()->create(['installation_id' => $this->installation->id]);

        /** @var License $license */
        $license = $this->installation->currentLicense()->first();

        // أول نبضة بلا kid معلوم → الرمز يعاد
        $body = $this->connectorBody(['health' => 'ok', 'connector_version' => '1.0.0']);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, ['health' => 'ok', 'connector_version' => '1.0.0'], $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.license.kid', $license->last_issued_token_kid)
            ->assertJsonPath('data.license.status', 'active');

        // نبضة تالية بنفس kid → الرمز لا يعاد (توفير عرض النطاق)
        $headers2 = $this->signedHeaders($this->credential, 'POST', self::PATH,
            $this->connectorBody(['health' => 'ok', 'license_kid' => $license->last_issued_token_kid]));

        $this->postJson(self::PATH, ['health' => 'ok', 'license_kid' => $license->last_issued_token_kid], $headers2)
            ->assertStatus(200)
            ->assertJsonPath('data.license', null);
    }

    public function test_heartbeat_activates_pending_installation_with_valid_license(): void
    {
        LicenseFactory::new()->active()->create(['installation_id' => $this->installation->id]);
        $this->installation->forceFill(['status' => 'pending_activation'])->save();

        $body = $this->connectorBody(['health' => 'ok']);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, ['health' => 'ok'], $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.installation.status', 'active')
            ->assertJsonPath('data.activated_on_heartbeat', true);
    }

    public function test_degraded_health_is_accepted(): void
    {
        $body = $this->connectorBody(['health' => 'degraded']);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, ['health' => 'degraded'], $headers)
            ->assertStatus(200);

        $this->assertSame('degraded', Heartbeat::query()->first()->health);
    }

    public function test_invalid_health_is_validation_error(): void
    {
        $body = $this->connectorBody(['health' => 'excellent']);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, ['health' => 'excellent'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertSame(0, Heartbeat::query()->count());
    }

    public function test_metrics_over_size_limit_are_rejected(): void
    {
        $metrics = [];

        for ($i = 0; $i < 35; $i++) {
            $metrics['key_'.$i] = str_repeat('x', 200);
        }

        $body = $this->connectorBody(['health' => 'ok', 'metrics' => $metrics]);
        $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

        $this->postJson(self::PATH, ['health' => 'ok', 'metrics' => $metrics], $headers)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertSame(0, Heartbeat::query()->count());
    }

    public function test_repeated_heartbeat_is_a_new_row_not_idempotency_conflict(): void
    {
        // النبضات بدون X-SCC-Idempotency-Key هي نبضات مستقلة مقصودة — كل واحدة صف جديد
        for ($i = 0; $i < 3; $i++) {
            $body = $this->connectorBody(['health' => 'ok']);
            $headers = $this->signedHeaders($this->credential, 'POST', self::PATH, $body);

            $this->postJson(self::PATH, ['health' => 'ok'], $headers)->assertStatus(200);
        }

        $this->assertSame(3, Heartbeat::query()->count());
    }
}
