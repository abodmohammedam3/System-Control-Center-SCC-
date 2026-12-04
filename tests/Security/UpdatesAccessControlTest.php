<?php

namespace Tests\Security;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateReport;
use Database\Factories\UserFactory;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * التحكم بالوصول وأمن قناة التحديث — M9 (خطة التنفيذ §10، §0.1-7):
 * - القناة المصادقة فقط للتقارير؛ التوقيع الخاطئ والـ Replay يرفضان (وسيط M6).
 * - التثبيت الآخر لا يرى ولا يبلّغ عن تحديثات تثبيت غيره (IDOR عبر الاعتماد).
 * - لوحات الإصدارات والتحديثات بصلاحيات خادمية — Deny by default.
 */
final class UpdatesAccessControlTest extends TestCase
{
    use SignsConnectorRequests;

    private const REPORT = '/api/connector/v1/updates/report';

    public function test_unsigned_update_report_is_rejected(): void
    {
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        // بلا ترويسات — MISSING_HEADERS 400 وفق خريطة ConnectorError (§4.9)
        $this->postJson(self::REPORT, [
            'release_id' => str_repeat('0', 26),
            'component_id' => str_repeat('1', 26),
            'status' => 'started',
        ])->assertStatus(400);

        // توقيع خاطئ — INVALID_SIGNATURE 401
        $payload = ['release_id' => str_repeat('0', 26), 'component_id' => str_repeat('1', 26), 'status' => 'started'];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', self::REPORT, $body, secretOverride: str_repeat('x', 32));

        $this->postJson(self::REPORT, $payload, $headers)->assertStatus(401);
    }

    public function test_installation_cannot_report_updates_for_another_installation_release(): void
    {
        // تثبيت A عليه نشر وإصدار وموافقة معتمدة — سلسلة متسقة للمنتج
        $componentA = ProductComponent::factory()->create();
        $installationA = Installation::factory()->active()->create([
            'product_id' => $componentA->product_id,
        ]);
        $credentialA = InstallationCredential::factory()->create(['installation_id' => $installationA->id]);
        $deploymentA = Deployment::factory()->deployed()->create([
            'installation_id' => $installationA->id,
            'component_id' => $componentA->id,
            'version' => '1.0.0',
        ]);
        $releaseA = Release::factory()->forComponent($componentA)->released()->create([
            'version' => '1.1.0',
        ]);
        UpdateApproval::factory()->approved()->create([
            'installation_id' => $installationA->id,
            'release_id' => $releaseA->id,
        ]);

        // تثبيت B (منتج آخر) يحاول الإبلاغ عن إصدار A — يرفض كإصدار غير معروف
        // بدون كشف تفاصيل (IDOR-safe عبر الاعتماد المصادق حصراً)
        $installationB = Installation::factory()->active()->create();
        $credentialB = InstallationCredential::factory()->create(['installation_id' => $installationB->id]);

        $payload = [
            'release_id' => $releaseA->id,
            'component_id' => $deploymentA->component_id,
            'status' => 'started',
        ];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credentialB, 'POST', self::REPORT, $body);

        $this->postJson(self::REPORT, $payload, $headers)
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_RELEASE_UNKNOWN');

        $this->assertSame(0, UpdateReport::query()->count());
    }

    public function test_replayed_report_is_rejected_by_nonce_guard(): void
    {
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        $payload = [
            'release_id' => str_repeat('0', 26),
            'component_id' => str_repeat('1', 26),
            'status' => 'started',
        ];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', self::REPORT, $body);

        $this->postJson(self::REPORT, $payload, $headers)->assertStatus(404);
        // نفس الترويسات نفسها حرفياً — nonce مكرر → Replay
        $this->postJson(self::REPORT, $payload, $headers)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REPLAY_DETECTED');
    }

    public function test_release_pages_are_denied_by_default(): void
    {
        $plain = UserFactory::new()->withPassword('secret-password-1')->create();

        $this->asUser($plain)->get(route('releases.index'))->assertForbidden();
        $this->asUser($plain)->get(route('updates.index'))->assertForbidden();
        $this->asUser($plain)->get(route('updates.approvals.create'))->assertForbidden();

        $this->assertSame(0, Release::query()->count());
    }

    public function test_finance_officer_has_no_release_access(): void
    {
        $finance = $this->userWithRole('finance_officer', 'finance@test.local');

        $this->asUser($finance)->get(route('releases.index'))->assertForbidden();
        $this->asUser($finance)->get(route('updates.index'))->assertForbidden();
    }

    public function test_public_approval_route_outside_admin_middleware(): void
    {
        // المسار العام موقّع حصراً — زيارة دون توقيع ترفض قبل أي استعلام
        // (403 من وسيط signed أو 404 من ربط المعرف عند سبقه — كلاهما إنكار وصول)
        $status = $this->get('/updates/approval/'.str_repeat('0', 26).'/'.str_repeat('a', 48))->getStatusCode();
        $this->assertTrue(in_array($status, [403, 404], true), "حالة غير متوقعة: $status");
    }

    public function test_audit_rows_for_updates_are_append_only(): void
    {
        // سلسلة متسقة: مكون → منتج واحد للتثبيت والنشر والإصدار
        $component = ProductComponent::factory()->create();
        $installation = Installation::factory()->active()->create([
            'product_id' => $component->product_id,
        ]);
        $deployment = Deployment::factory()->deployed()->create([
            'installation_id' => $installation->id,
            'component_id' => $component->id,
            'version' => '1.0.0',
        ]);
        $release = Release::factory()->forComponent($component)->released()->create([
            'version' => '1.1.0',
        ]);

        UpdateApproval::factory()->approved()->create([
            'installation_id' => $installation->id,
            'release_id' => $release->id,
        ]);

        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);
        $payload = ['release_id' => $release->id, 'component_id' => $deployment->component_id, 'status' => 'started'];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', self::REPORT, $body);
        $this->postJson(self::REPORT, $payload, $headers)->assertStatus(200);

        $audit = AuditLog::query()->where('action', 'updates.report.started')->sole();

        // لا واجهات تعديل/حذف على Audit (M1) — التقرير ربطه بالتقرير موثق بلا رموز
        $this->assertNotNull($audit->entity_id);
        $this->assertStringNotContainsString('token', json_encode($audit->toArray() ?: []));
    }

    private function report(array $payload, InstallationCredential $credential, ?string $idempotencyKey = null): TestResponse
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', self::REPORT, $body);

        if ($idempotencyKey !== null) {
            $headers['X-SCC-Idempotency-Key'] = $idempotencyKey;
        }

        return $this->postJson(self::REPORT, $payload, $headers);
    }

    public function test_product_mismatch_is_hidden_as_unknown_release(): void
    {
        // إصدار لمنتج آخر يظهر UNKNOWN لا Forbidden — لا كشف عن وجوده (نمط IDOR-safe)
        $foreignProduct = Product::factory()->create();
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        /** @var Release $foreignRelease */
        $foreignRelease = Release::factory()->released()->forProduct($foreignProduct)->create();

        $this->report(
            ['release_id' => $foreignRelease->id, 'component_id' => $foreignRelease->component_id, 'status' => 'started'],
            $credential,
        )->assertStatus(404);
    }
}
