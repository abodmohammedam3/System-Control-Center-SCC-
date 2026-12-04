<?php

namespace Tests\Feature\Connector;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Devices\Models\Device;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use Database\Factories\LicenseFactory;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * نقاط الأجهزة على قناة Connector — M7 (خطة التنفيذ §4.11/§8-M7، مواصفات
 * البناء §6.3/§7.3، بند اختبارات §14: نجاح، توقيع خاطئ، Replay، Clock Skew،
 * تثبيت معلّق، جهاز محظور، تجاوز حدود).
 * مسار E2E C (خطة التنفيذ §9.2): تسجيل، فحص، حظر، إثبات رفض خادمي، استمرار جهاز آخر.
 */
final class DevicesEndpointTest extends TestCase
{
    use SignsConnectorRequests;

    private const REGISTER = '/api/connector/v1/devices/register';

    private const CHECK = '/api/connector/v1/devices/check';

    private const UNREGISTER = '/api/connector/v1/devices/unregister';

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

    /** @param  array<string, mixed>  $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'device_uid' => 'dev-unit-001',
            'type' => 'windows',
            'os_name' => 'Windows',
            'os_version' => '11',
            'app_version' => '2.4.1',
        ], $overrides);
    }

    private function postDevice(string $path, array $payload, ?string $idempotencyKey = null): TestResponse
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        if ($idempotencyKey !== null) {
            $headers['X-SCC-Idempotency-Key'] = $idempotencyKey;
        }

        return $this->postJson($path, $payload, $headers);
    }

    // ─── POST /devices/register ─────────────────────────────────────────────

    public function test_register_creates_active_device_and_reports_limits(): void
    {
        LicenseFactory::new()->active()->withLimits(5, null)->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.device.device_uid', 'dev-unit-001')
            ->assertJsonPath('data.device.status', 'active')
            ->assertJsonPath('data.device.registration', 'new')
            ->assertJsonPath('data.limits.max_devices', 5)
            ->assertJsonPath('data.limits.active_devices', 1);

        $device = Device::query()->firstOrFail();
        $this->assertSame('active', $device->status);
        $this->assertSame('windows', $device->type);
        $this->assertNotNull($device->first_seen_at);
        $this->assertNotNull($device->last_seen_at);
        $this->assertSame((string) $this->installation->id, (string) $device->installation_id);
    }

    public function test_register_refreshes_existing_active_device_without_capacity_check(): void
    {
        LicenseFactory::new()->active()->withLimits(1, null)->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::REGISTER, $this->payload())->assertStatus(200);

        $firstSeen = Device::query()->firstOrFail()->first_seen_at;
        $this->travel(10)->minutes();

        $this->postDevice(self::REGISTER, $this->payload(['app_version' => '2.5.0']))
            ->assertStatus(200)
            ->assertJsonPath('data.device.registration', 'refresh')
            ->assertJsonPath('data.limits.active_devices', 1);

        $device = Device::query()->firstOrFail();
        $this->assertSame('2.5.0', $device->app_version);
        $this->assertSame('active', $device->status);
        // first_seen لا يتغير أبداً (§4.11: أول ظهور)
        $this->assertTrue($device->first_seen_at->equalTo($firstSeen));
    }

    public function test_register_reactivates_unregistered_device_within_limit(): void
    {
        Device::factory()->unregistered()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-unit-001',
        ]);

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'active')
            ->assertJsonPath('data.device.registration', 're_registration');

        $this->assertSame('active', Device::query()->firstOrFail()->status);
    }

    public function test_register_blocked_device_is_rejected_and_audited(): void
    {
        Device::factory()->blocked()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-unit-001',
        ]);

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');

        // الجهاز المحظور لا يعيد تسجيل نفسه تلقائياً — لا انتقال ولا ازدواج
        $device = Device::query()->firstOrFail();
        $this->assertSame('blocked', $device->status);
        $this->assertSame(1, Device::query()->count());

        // المحاولة المرفوضة مسجلة في Audit (سجل عمليات)
        $this->assertSame(1, AuditLog::query()->where('action', 'devices.register_denied')->count());
    }

    public function test_register_new_device_exceeding_max_devices_is_rejected(): void
    {
        LicenseFactory::new()->active()->withLimits(2, null)->create(['installation_id' => $this->installation->id]);
        Device::factory()->count(2)->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::REGISTER, $this->payload(['device_uid' => 'dev-overflow']))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_LIMIT_REACHED')
            ->assertJsonPath('error.details.max_devices', 2)
            ->assertJsonPath('error.details.active_devices', 2);

        $this->assertSame(2, Device::query()->count());
    }

    public function test_register_reactivation_exceeding_limit_is_rejected(): void
    {
        LicenseFactory::new()->active()->withLimits(2, null)->create(['installation_id' => $this->installation->id]);
        Device::factory()->count(2)->create(['installation_id' => $this->installation->id]);
        Device::factory()->unregistered()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-unit-001',
        ]);

        // إعادة تسجيل جهاز unregistered تحتل مقعداً من جديد — الحد مفروض خادمياً
        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_LIMIT_REACHED');

        $this->assertSame('unregistered', Device::query()->where('device_uid', 'dev-unit-001')->firstOrFail()->status);
    }

    public function test_register_without_limits_is_unlimited(): void
    {
        // بلا ترخيص أو بترخيص بلا حد — لا إنفاذ (ADR-022) وبوابة التشغيل عند التفعيل
        $this->postDevice(self::REGISTER, $this->payload())->assertStatus(200);
        $this->postDevice(self::REGISTER, $this->payload(['device_uid' => 'dev-2']))->assertStatus(200);
        $this->postDevice(self::REGISTER, $this->payload(['device_uid' => 'dev-3']))->assertStatus(200);

        $this->assertSame(3, Device::query()->count());
        $this->assertNull(License::query()->first());
    }

    public function test_register_with_expired_license_is_rejected(): void
    {
        LicenseFactory::new()->expired()->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');

        $this->assertSame(0, Device::query()->count());
    }

    public function test_register_with_suspended_license_is_rejected(): void
    {
        LicenseFactory::new()->suspended()->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }

    public function test_register_with_grace_license_is_allowed(): void
    {
        LicenseFactory::new()->inGrace()->withLimits(10, null)->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'active')
            ->assertJsonPath('data.limits.max_devices', 10);
    }

    public function test_register_past_grace_end_is_rejected_even_if_evaluation_has_not_run(): void
    {
        // حارس زمني: ترخيص active تجاوز ends_at + السماح قبل مرور المقيّم اليومي
        $license = new License;
        $license->installation_id = (string) $this->installation->id;
        $license->forceFill([
            'status' => 'active',
            'starts_at' => Carbon::now()->utc()->subDays(40),
            'ends_at' => Carbon::now()->utc()->subDays(20),
            'grace_period_days' => 7,
            'limits' => ['max_devices' => 3],
            'version' => 1,
            'activated_at' => Carbon::now()->utc()->subDays(40),
        ])->save();

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }

    public function test_register_with_invalid_type_is_validation_error(): void
    {
        $this->postDevice(self::REGISTER, $this->payload(['type' => 'solaris']))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_register_idempotency_key_returns_cached_response(): void
    {
        $this->postDevice(self::REGISTER, $this->payload(), 'idem-dev-1')->assertStatus(200);
        // نفس الجسم نفسه مع نفس المفتاح — استجابة مخزنة (نفس مبدأ M6)
        $this->postDevice(self::REGISTER, $this->payload(), 'idem-dev-1')
            ->assertStatus(200)
            ->assertHeader('X-SCC-Idempotent-Replay');

        $this->assertSame(1, Device::query()->count());
    }

    // ─── المصادقة ووسيط القناة (أمثلة موثقة على نقطة الأجهزة) ───────────────

    public function test_register_with_bad_signature_is_rejected(): void
    {
        $payload = $this->payload();
        $headers = $this->signedHeaders($this->credential, 'POST', self::REGISTER, $this->connectorBody($payload));
        $headers['X-SCC-Signature'] = str_repeat('ab', 32);

        $this->postJson(self::REGISTER, $payload, $headers)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'INVALID_SIGNATURE');
    }

    public function test_register_with_replayed_nonce_is_rejected(): void
    {
        $payload = $this->payload();
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::REGISTER, $body, null, 'nonce-fixed-001');

        $this->postJson(self::REGISTER, $payload, $headers)->assertStatus(200);
        $this->postJson(self::REGISTER, $payload, $headers)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REPLAY_DETECTED');
    }

    public function test_register_with_stale_timestamp_is_rejected(): void
    {
        $payload = $this->payload();
        $headers = $this->signedHeaders($this->credential, 'POST', self::REGISTER, $this->connectorBody($payload), now()->getTimestamp() - 3600);

        $this->postJson(self::REGISTER, $payload, $headers)
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'CLOCK_SKEW');
    }

    public function test_suspended_installation_cannot_register_devices(): void
    {
        $this->installation->forceFill(['status' => 'suspended'])->save();

        $this->postDevice(self::REGISTER, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'INSTALLATION_SUSPENDED');
    }

    // ─── POST /devices/check ────────────────────────────────────────────────

    public function test_check_active_device_updates_last_seen(): void
    {
        $device = Device::factory()->create([
            'installation_id' => $this->installation->id,
            'last_seen_at' => now()->subHour(),
        ]);

        $this->postDevice(self::CHECK, ['device_uid' => $device->device_uid])
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.device.status', 'active');

        $this->assertTrue(Device::query()->firstOrFail()->last_seen_at->gt(now()->subMinute()));
    }

    public function test_check_blocked_device_is_rejected_and_audited(): void
    {
        $device = Device::factory()->blocked()->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::CHECK, ['device_uid' => $device->device_uid])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');

        $this->assertSame(1, AuditLog::query()->where('action', 'devices.check_denied')->count());
    }

    public function test_check_unregistered_device_is_not_found(): void
    {
        Device::factory()->unregistered()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-unreg',
        ]);

        $this->postDevice(self::CHECK, ['device_uid' => 'dev-unreg'])
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_check_unknown_device_is_not_found(): void
    {
        $this->postDevice(self::CHECK, ['device_uid' => 'dev-ghost'])
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_check_with_expired_license_is_rejected(): void
    {
        LicenseFactory::new()->expired()->create(['installation_id' => $this->installation->id]);
        $device = Device::factory()->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::CHECK, ['device_uid' => $device->device_uid])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'LICENSE_EXPIRED');
    }

    public function test_check_requires_device_uid(): void
    {
        $this->postDevice(self::CHECK, [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    // ─── POST /devices/unregister ───────────────────────────────────────────

    public function test_unregister_active_device_sets_unregistered_without_deletion(): void
    {
        $device = Device::factory()->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::UNREGISTER, ['device_uid' => $device->device_uid])
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'unregistered')
            ->assertJsonPath('data.unregistered', true);

        $device->refresh();
        $this->assertSame('unregistered', $device->status);
        // إلغاء التسجيل لا يمسح بيانات الجهاز (§4.11) — الصف كامل وأول ظهور باقٍ
        $this->assertNotNull($device->first_seen_at);
        $this->assertNotNull($device->os_name);
        $this->assertSame(1, Device::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'devices.unregistered')->count());
    }

    public function test_unregister_already_unregistered_is_idempotent(): void
    {
        $device = Device::factory()->unregistered()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-unreg',
        ]);

        $this->postDevice(self::UNREGISTER, ['device_uid' => 'dev-unreg'])
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'unregistered')
            ->assertJsonPath('data.unregistered', false);

        // لا انتقال ولا ازدواج سجل تدقيق
        $this->assertSame(0, AuditLog::query()->where('action', 'devices.unregistered')->count());
        $this->assertSame('unregistered', $device->refresh()->status);
    }

    public function test_unregister_blocked_device_is_rejected(): void
    {
        $device = Device::factory()->blocked()->create(['installation_id' => $this->installation->id]);

        $this->postDevice(self::UNREGISTER, ['device_uid' => $device->device_uid])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');

        $this->assertSame('blocked', $device->refresh()->status);
    }

    public function test_unregister_unknown_device_is_not_found(): void
    {
        $this->postDevice(self::UNREGISTER, ['device_uid' => 'dev-ghost'])
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ─── مسار E2E C (خطة التنفيذ §9.2): تسجيل، فحص، حظر، رفض خادمي، استمرار الآخر ──

    public function test_blocking_one_device_does_not_affect_sibling_devices(): void
    {
        $alpha = Device::factory()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-alpha',
        ]);
        $beta = Device::factory()->create([
            'installation_id' => $this->installation->id,
            'device_uid' => 'dev-beta',
        ]);

        // تسجيل كلا الجهازين يعمل
        $this->postDevice(self::CHECK, ['device_uid' => 'dev-alpha'])->assertStatus(200);
        $this->postDevice(self::CHECK, ['device_uid' => 'dev-beta'])->assertStatus(200);

        // حظر جهاز واحد إدارياً — confirmedAdmin: وسيط iam.session يشترط 2FA للمدير
        $admin = $this->confirmedAdmin();
        $this->asUser($admin)->post(route('devices.block', $alpha), ['reason' => 'جهاز مفقود — حظر أمني'])
            ->assertRedirect();

        $this->assertSame('blocked', $alpha->refresh()->status);
        $this->assertSame('active', $beta->refresh()->status);

        // إثبات الرفض الخادمي: المحظور يرفض check وregister — والشقيق يستمر
        $this->postDevice(self::CHECK, ['device_uid' => 'dev-alpha'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');
        $this->postDevice(self::REGISTER, $this->payload(['device_uid' => 'dev-alpha']))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'DEVICE_BLOCKED');

        $this->postDevice(self::CHECK, ['device_uid' => 'dev-beta'])
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'active');
        $this->postDevice(self::REGISTER, $this->payload(['device_uid' => 'dev-beta']))
            ->assertStatus(200)
            ->assertJsonPath('data.device.status', 'active');

        // الحظر لا يلمس حالة التثبيت ولا بقية أجهزته
        $this->assertSame('active', $this->installation->refresh()->status);
        $this->assertSame(2, Device::query()->count());
    }
}
