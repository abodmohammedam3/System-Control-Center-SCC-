<?php

namespace Tests\Integration;

use App\Connector\Actions\QueueConnectorCommandAction;
use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Monitoring\Models\Heartbeat;
use Database\Factories\LicenseFactory;
use Scc\Connector\Client\SccConnectorClient;
use Scc\Connector\Config\SccConnectorConfig;
use Scc\Connector\License\LicenseVerifier;
use Tests\TestCase;

/**
 * E2E قناة Connector عبر حزمة العميل الحقيقية (خطة التنفيذ §8-M6: «Demo App يتصل
 * فعلياً ويظهر Online/Offline وتنجح اختبارات التوقيع»، §9.1 Integration):
 * عميل scc/scc-connector-laravel يوقّع ويُرسل عبر طبقة نقل داخلية تمر بحاوية
 * HTTP الفعلية لـ SCC — مسار التوقيع والتحقق والغلاف حقيقي بالكامل بلا TCP.
 * الاتصال عبر TCP الحقيقي مغطى في Demo Target App (demo/target-app) وخطوات RUNBOOK.
 */
final class ConnectorPackageE2ETest extends TestCase
{
    private Installation $installation;

    private InstallationCredential $credential;

    private string $secret;

    private SccConnectorClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->create();
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
        $this->secret = (string) $this->credential->secret_encrypted;

        $this->client = (new SccConnectorClient(
            new SccConnectorConfig('http://scc.test', $this->credential->key_id, $this->secret),
        ))->withTransport(function (string $method, string $path, array $headers, string $body) {
            $response = $this->call($method, $path, [], [], [], $this->transformHeadersToServerVars($headers), $body);

            return (array) $response->json();
        });
    }

    public function test_full_lifecycle_handshake_license_heartbeat_commands(): void
    {
        // 1) Handshake — أول ربط بترخيص صالح → التفعيل الآلي
        LicenseFactory::new()->active()->create(['installation_id' => $this->installation->id]);

        $handshake = $this->client->handshake([
            ['name' => 'System_qat API', 'type' => 'backend_api', 'version' => '1.2.0'],
            ['name' => 'System_qat Web', 'type' => 'web'],
        ], ['php_version' => '8.4.28', 'os' => 'Linux']);

        $this->assertTrue($handshake['ok']);
        $this->assertSame('active', $handshake['data']['installation']['status']);
        $this->assertTrue($handshake['data']['installation']['activated']);
        $this->assertNotEmpty($handshake['data']['license']['public_key']);

        // 2) جلب الترخيص والتحقق المحلي — بلا أي اتصال إضافي (بند قبول M4)
        $license = $this->client->fetchLicense();
        $this->assertTrue($license['ok']);

        $decision = LicenseVerifier::verify(
            (string) $license['data']['license']['token'],
            hex2bin((string) $license['data']['public_key']),
            null,
            $this->installation->uid,
        );
        $this->assertTrue($decision->isOperational());

        // 3) Heartbeat — online
        $heartbeat = $this->client->heartbeat([
            'health' => 'ok',
            'connector_version' => '1.0.0',
            'app_version' => '1.2.0',
            'license_kid' => $license['data']['license']['kid'],
        ]);
        $this->assertTrue($heartbeat['ok']);
        $this->assertSame('online', $heartbeat['data']['installation']['connection_status']);
        $this->assertNull($heartbeat['data']['license']); // نفس kid — الرمز لا يعاد

        // 4) Polling فارغ
        $empty = $this->client->pollCommands();
        $this->assertTrue($empty['ok']);
        $this->assertSame([], $empty['data']['commands']);

        // 5) طلب أمر من الإدارة → سحب عبر العميل → تقرير نتيجة
        $admin = User::factory()->create();
        $command = app(QueueConnectorCommandAction::class)(
            $admin, $this->installation, 'refresh_license', ['reason' => 'demo'], 'e2e-cmd-1',
        );

        $polled = $this->client->pollCommands();
        $this->assertTrue($polled['ok']);
        $this->assertCount(1, $polled['data']['commands']);
        $this->assertSame($command->id, $polled['data']['commands'][0]['id']);

        $reported = $this->client->reportCommandResult($command->id, 'succeeded', ['refreshed' => true]);
        $this->assertTrue($reported['ok']);
        $this->assertSame('succeeded', $reported['data']['command']['status']);

        // تكرار التقرير عبر العميل — يُرجع الاستجابة المخزنة حرفياً (Idempotency قياسي)
        // والحالة النهائية لا تتكرر في التدقيق (بند M6: تكرار أمر).
        $first = $this->client->reportCommandResult($command->id, 'succeeded', ['refreshed' => true]);
        $replay = $this->client->reportCommandResult($command->id, 'succeeded', ['refreshed' => true]);

        $this->assertSame('succeeded', $replay['data']['command']['status']);
        $this->assertSame($first['data']['command']['result_at'], $replay['data']['command']['result_at']);
        $this->assertSame(1, AuditLog::query()
            ->where('action', 'connector.command.result')
            ->where('entity_id', (string) $command->id)->count());
    }

    public function test_client_signs_each_request_with_fresh_nonce(): void
    {
        $this->client->handshake([['name' => 'core', 'type' => 'backend_api']]);

        // نبضتان متتاليتان بنجاح = nonce فريد لكل طلب لا يرفض كـ Replay
        $this->assertTrue($this->client->heartbeat(['health' => 'ok'])['ok']);
        $this->assertTrue($this->client->heartbeat(['health' => 'ok'])['ok']);
        $this->assertSame(2, Heartbeat::query()->where('installation_id', (string) $this->installation->id)->count());
    }

    public function test_client_secret_mismatch_fails_authentication(): void
    {
        $rogue = (new SccConnectorClient(
            new SccConnectorConfig('http://scc.test', $this->credential->key_id, str_repeat('f', 64)),
        ))->withTransport(function (string $method, string $path, array $headers, string $body) {
            $response = $this->call($method, $path, [], [], [], $this->transformHeadersToServerVars($headers), $body);

            return (array) $response->json();
        });

        $envelope = $rogue->heartbeat(['health' => 'ok']);

        $this->assertFalse($envelope['ok']);
        $this->assertSame('INVALID_SIGNATURE', $envelope['error']['code']);
    }
}
