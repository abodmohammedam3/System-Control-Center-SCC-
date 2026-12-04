<?php

namespace Tests\E2E;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Devices\Models\Device;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Database\Factories\LicenseFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * E2E-C — الجهاز (خطة التنفيذ §9.2-C):
 * «تسجيل، فحص، حظر، إثبات رفض خادمي، استمرار جهاز آخر» — فرض حد max_devices
 * خادمياً (FR-LIC-008) والحظر المعزول بأمر إداري مستقل.
 */
final class DeviceLifecycleE2ETest extends TestCase
{
    use SignsConnectorRequests;

    private const REGISTER = '/api/connector/v1/devices/register';

    private const CHECK = '/api/connector/v1/devices/check';

    private const UNREGISTER = '/api/connector/v1/devices/unregister';

    #[Test]
    public function register_then_block_rejects_server_side_while_other_device_continues(): void
    {
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        // ترخيص بحد جهازين — فرض الحد خادمياً عند التسجيل (FR-LIC-008)
        LicenseFactory::new()->active()->withLimits(2, null)->create(['installation_id' => $installation->id]);

        $devicePayload = static fn (string $uid): array => [
            'device_uid' => $uid,
            'type' => 'windows',
            'os_name' => 'Windows',
            'os_version' => '11',
            'app_version' => '2.4.1',
        ];

        // ─── 1) تسجيل جهاز أول وفحصه ─────────────────────────────────────
        $this->signedPost(self::REGISTER, $credential, $devicePayload('e2e-unit-001'))
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.device.status', 'active')
            ->assertJsonPath('data.limits.max_devices', 2);

        $device1 = Device::query()->where('device_uid', 'e2e-unit-001')->firstOrFail();

        $this->signedPost(self::CHECK, $credential, $devicePayload('e2e-unit-001'))
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.device.status', 'active')
            ->assertJsonPath('data.device.device_uid', 'e2e-unit-001');

        // ─── 2) تسجيل جهاز ثانٍ ثم ثالث يرفض تجاوزاً للحد الخادمي ────────
        $this->signedPost(self::REGISTER, $credential, $devicePayload('e2e-unit-002'))
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'active');

        $this->signedPost(self::REGISTER, $credential, $devicePayload('e2e-unit-003'))
            ->assertStatus(403)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'DEVICE_LIMIT_REACHED');

        // ─── 3) حظر إداري معزول بجهاز واحد بسبب إلزامي ────────────────────
        $manager = $this->userWithRole('operations_manager', 'e2e-device-ops@test.local');

        $this->asUser($manager)->post(route('devices.block', $device1), [
            'reason' => 'جهاز مسرور — إيقاف فوري',
        ])->assertRedirect();

        $this->assertSame('blocked', $device1->refresh()->status);
        $this->assertSame('جهاز مسرور — إيقاف فوري', $device1->block_reason);

        // ─── 4) الرفض الخادمي للجهاز المحظور: فحص وإعادة تسجيل → 403 ─────
        $this->signedPost(self::CHECK, $credential, $devicePayload('e2e-unit-001'))
            ->assertStatus(403)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');

        $this->signedPost(self::REGISTER, $credential, $devicePayload('e2e-unit-001'))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');

        // الرفض الخادمي موثق في Audit
        $this->assertGreaterThanOrEqual(1,
            AuditLog::query()->where('action', 'devices.check_denied')->count());

        // ─── 5) استمرار الجهاز الآخر — الحظر معزول بجهاز واحد ─────────────
        $this->signedPost(self::CHECK, $credential, $devicePayload('e2e-unit-002'))
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'active');

        // ─── 6) تسجيل خروج الجهاز الثاني (idempotent) ثم الحذف ───────────
        $this->signedPost(self::UNREGISTER, $credential, $devicePayload('e2e-unit-002'))
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        $this->signedPost(self::UNREGISTER, $credential, $devicePayload('e2e-unit-002'))
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        // unregister حالة (unregistered) لا حذف فعلي — الجهاز الثاني خرج، الأول محظور
        $this->assertSame('unregistered', Device::query()->where('device_uid', 'e2e-unit-002')->firstOrFail()->status);
        $this->assertSame('blocked', Device::query()->where('device_uid', 'e2e-unit-001')->firstOrFail()->status);
        $this->assertSame(2, Device::query()->count());

        // ─── 7) أثر الحظر الإداري موثق ───────────────────────────────────
        $this->assertNotNull(
            AuditLog::query()->where('action', 'devices.blocked')->where('entity_id', (string) $device1->id)->first(),
        );
    }

    /** POST موقّع — الجسم مطابق حرفياً لما يوقّعه Connector */
    private function signedPost(string $path, InstallationCredential $credential, array $payload)
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', $path, $body);

        return $this->postJson($path, $payload, $headers);
    }
}
