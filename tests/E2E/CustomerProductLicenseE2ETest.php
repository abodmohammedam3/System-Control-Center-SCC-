<?php

namespace Tests\E2E;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

use function sprintf;

/**
 * E2E-A — عميل وتثبيت وترخيص (خطة التنفيذ §9.2-A):
 * «إنشاء عميل ومنتج ومكون وتثبيت وترخيص، ربط Demo Connector، Heartbeat،
 * تعليق، تجديد، إعادة تفعيل».
 *
 * المسار كاملاً عبر مسارات HTTP الفعلية ثم القناة الموقعة (HMAC) كما يفعل
 * Connector الحقيقي — كل حلقة موثقة في Audit.
 */
final class CustomerProductLicenseE2ETest extends TestCase
{
    use SignsConnectorRequests;

    private const HANDSHAKE = '/api/connector/v1/handshake';

    private const HEARTBEAT = '/api/connector/v1/heartbeat';

    private const LICENSE = '/api/connector/v1/license';

    #[Test]
    public function full_lifecycle_from_customer_to_reactivated_license(): void
    {
        $admin = $this->confirmedAdmin();

        // ─── 1) إنشاء العميل والمنتج والمكون والتثبيت عبر الواجهة الفعلية ──
        $this->asUser($admin)->post(route('customers.store'), [
            'name' => 'شركة الحلول الكاملة',
            'legal_name' => 'شركة الحلول الكاملة المحدودة',
            'email' => 'ops@fullsolutions.example',
            'phone' => '+967771000000',
            'country' => 'اليمن',
        ])->assertRedirect();

        $customer = Customer::query()->where('email', 'ops@fullsolutions.example')->firstOrFail();

        $this->asUser($admin)->post(route('products.store'), [
            'code' => 'e2e_sys',
            'name' => 'نظام E2E',
            'description' => 'منتج المسار الشامل',
            'current_version' => '2.0.0',
        ])->assertRedirect();

        $product = Product::query()->where('code', 'E2E_SYS')->firstOrFail();

        // المنتج يبدأ draft — الاعتماد شرط إنشاء التثبيت (آلة الحالة M2)
        $this->asUser($admin)->patch(route('products.status', $product), [
            'status' => 'active',
            'reason' => 'اعتماد المنتج للبيع',
        ])->assertRedirect();

        $this->asUser($admin)->post(route('products.components.store', $product), [
            'name' => 'مكون الخدمة',
            'type' => ProductComponent::TYPES[0],
        ])->assertRedirect();

        $component = $product->components()->firstOrFail();

        $this->asUser($admin)->post(route('installations.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => 'تثبيت الإنتاج — العميل الكامل',
            'db_strategy' => 'shared_database',
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
        ])->assertRedirect();

        $installation = Installation::query()->where('name', 'تثبيت الإنتاج — العميل الكامل')->firstOrFail();

        // ─── 2) اعتماد Connector — السر معروض مرة واحدة عبر الجلسة ────────
        $this->asUser($admin)->post(route('installations.credentials.store', $installation), [])->assertRedirect();
        $secret = (string) session('secret_once');
        $this->assertSame(64, mb_strlen($secret));

        $credential = InstallationCredential::query()
            ->where('installation_id', $installation->id)
            ->latest('id')
            ->firstOrFail();

        // ─── 3) إصدار الترخيص وتفعيله ─────────────────────────────────────
        $manager = $this->userWithRole('operations_manager', 'ops-license@test.local');

        $this->asUser($manager)->post(route('licenses.store', $installation), [
            'starts_at' => now()->utc()->format('Y-m-d\TH:i'),
            'ends_at' => now()->utc()->addYear()->format('Y-m-d\TH:i'),
            'grace_period_days' => 7,
            'max_devices' => 10,
            'max_users' => 50,
        ])->assertRedirect();

        $license = License::query()->where('installation_id', $installation->id)->firstOrFail();
        $this->assertSame('draft', $license->status);

        $this->asUser($manager)->post(route('licenses.activate', $license))->assertRedirect();
        $license->refresh();
        $this->assertSame('active', $license->status);
        $this->assertNotNull($license->signed_token);

        // ─── 4) ربط Connector — التفعيل الآلي (§6.1) والنبضة الأولى ───────
        $handshakePayload = [
            'connector_version' => '1.0.0',
            'components' => [
                ['name' => 'مكون الخدمة', 'type' => $component->type, 'version' => '2.0.0'],
            ],
            'environment' => ['php_version' => '8.4', 'hostname' => 'e2e-host'],
        ];

        $this->signedPost(self::HANDSHAKE, $credential, $handshakePayload)
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.installation.activated', true)
            ->assertJsonPath('data.license.algorithm', 'EdDSA');

        $heartbeatPayload = [
            'connector_version' => '1.0.0',
            'app_version' => '2.0.0',
            'health' => 'ok',
            'metrics' => ['cpu_pct' => 9.5],
        ];

        $this->signedPost(self::HEARTBEAT, $credential, $heartbeatPayload)
            ->assertStatus(200)
            ->assertJsonPath('data.installation.connection_status', 'online')
            ->assertJsonPath('data.license.status', 'active');

        // ─── 5) تعليق الترخيص — القناة تعكس الحالة الخادمية ───────────────
        $this->asUser($manager)->post(route('licenses.suspend', $license), ['reason' => 'انتهاء مهلة السداد'])
            ->assertRedirect();
        $this->assertSame('suspended', $license->refresh()->status);

        $this->signedGet(self::LICENSE, $credential)
            ->assertStatus(200)
            ->assertJsonPath('data.license.status', 'suspended');

        // ─── 6) تجديد — فترة جديدة وإصدار أعلى للرمز ─────────────────────
        $oldEndsAt = $license->ends_at->copy();
        $versionBeforeRenew = $license->version;

        $this->asUser($manager)->post(route('licenses.renew', $license), [
            'duration_days' => 365,
            'reason' => 'تجديد سنوي بعد السداد',
        ])->assertRedirect();

        $license->refresh();
        $this->assertGreaterThan($versionBeforeRenew, $license->version); // كل انتقال يرفع الإصدار
        $this->assertTrue($license->ends_at->gt($oldEndsAt));

        // ─── 7) إعادة التفعيل — الاستئناف يعيد الخدمة عبر القناة ─────────
        $this->asUser($manager)->post(route('licenses.resume', $license), ['reason' => 'تم السداد'])
            ->assertRedirect();
        $this->assertSame('active', $license->refresh()->status);

        $this->signedPost(self::HEARTBEAT, $credential, $heartbeatPayload)
            ->assertStatus(200)
            ->assertJsonPath('data.license.status', 'active')
            ->assertJsonPath('data.installation.connection_status', 'online');

        // ─── 8) المسار موثق في Audit من الطرف إلى الطرف ──────────────────
        // الانتقالات الإدارية (تفعيل/تعليق/استئناف) توثق كلها licenses.status_changed
        foreach (['customers.created', 'products.created', 'installations.created', 'credentials.created', 'licenses.issued', 'licenses.status_changed', 'licenses.renewed'] as $action) {
            $this->assertTrue(
                AuditLog::query()->where('action', $action)->exists(),
                sprintf('Audit action [%s] missing on the E2E path', $action),
            );
        }

        // أحداث القناة بممثل connector
        $this->assertTrue(
            AuditLog::query()->where('actor_type', 'connector')->where('action', 'connector.handshake')->exists(),
        );
    }

    /** POST موقّع — الجسم مطابق حرفياً لما يوقّعه Connector */
    private function signedPost(string $path, InstallationCredential $credential, array $payload)
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', $path, $body);

        return $this->postJson($path, $payload, $headers);
    }

    private function signedGet(string $path, InstallationCredential $credential)
    {
        // get() لا getJson(): getJson يرسل جسم JSON فارغاً ولا يطابق sha256('') الموقَّع
        $headers = $this->signedHeaders($credential, 'GET', $path);

        return $this->get($path, $headers);
    }
}
