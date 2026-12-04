<?php

namespace Tests\E2E;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Mail\UpdateApprovalMail;
use App\Modules\Updates\Models\DeploymentReleaseHistory;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * E2E-E — التحديث (خطة التنفيذ §9.2-E):
 * «إنشاء Release، عرضه، رفضه والتأكد من عدم التنفيذ، الموافقة، تسجيل بدء
 * ونتيجة» — القاعدة الحاكمة: لا تثبيت صامت؛ الموافقة تستهلك عند النجاح فقط.
 */
final class UpdateReleaseE2ETest extends TestCase
{
    use SignsConnectorRequests;

    private const REPORT = '/api/connector/v1/updates/report';

    #[Test]
    public function rejected_approval_blocks_execution_then_approved_flow_installs_and_consumes(): void
    {
        $component = ProductComponent::factory()->create();
        $installation = Installation::factory()->active()->create(['product_id' => $component->product_id]);
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        // نشر قائم بإصدار أقدم — الهدف للترقية
        $deployment = Deployment::factory()->deployed()->create([
            'installation_id' => $installation->id,
            'component_id' => $component->id,
            'version' => '1.0.0',
        ]);

        CustomerContact::factory()->create([
            'customer_id' => $installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@e2e-updates.example',
        ]);

        $ops = $this->userWithRole('operations_manager', 'e2e-updates-ops@test.local');

        // ─── 1) إنشاء الإصدار عبر الواجهة ثم نشره ─────────────────────────
        $this->asUser($ops)->post(route('releases.store'), [
            'product_id' => (string) $component->product_id,
            'component_id' => (string) $component->id,
            'version' => '1.1.0',
            'channel' => 'stable',
            'notes' => 'إصلاح مشكلة اتصال وتحسين الأداء',
            'is_mandatory' => false,
            'mandatory_after' => null,
            'download_url' => 'https://downloads.example.com/e2e-1.1.0.zip',
            'checksum_sha256' => hash('sha256', 'e2e-1.1.0-payload'),
        ])->assertRedirect(route('releases.show', Release::query()->sole()));

        $release = Release::query()->sole();
        $this->assertSame(Release::STATUS_DRAFT, $release->status);

        $this->asUser($ops)->post(route('releases.publish', $release))->assertRedirect();
        $this->assertSame(Release::STATUS_RELEASED, $release->refresh()->status);
        $this->assertNotNull($release->released_at);

        // ─── 2) طلب موافقة التحديث → رابط موقّع أحادي الاستخدام ───────────
        Mail::fake();

        $this->asUser($ops)->post(route('updates.approvals.store'), [
            'installation_id' => $installation->id,
            'release_id' => $release->id,
        ])->assertRedirect();

        $approval = UpdateApproval::query()->sole();
        $this->assertSame(UpdateApproval::STATUS_PENDING, $approval->status);

        $approvalUrl = '';
        Mail::assertQueued(UpdateApprovalMail::class, function (UpdateApprovalMail $mail) use (&$approvalUrl): bool {
            $approvalUrl = $mail->approvalUrl;

            return true;
        });
        $this->assertNotEmpty($approvalUrl);

        // ─── 3) العميل يرفض — لا تنفيذ إطلاقاً ────────────────────────────
        $this->get($approvalUrl)->assertOk()->assertSee('1.1.0');
        $this->post($approvalUrl, ['decision' => 'reject'])->assertRedirect();
        $this->assertSame(UpdateApproval::STATUS_REJECTED, $approval->refresh()->status);

        // تقرير Connector بموافقة مرفوضة → UPDATE_NOT_APPROVED (لا تثبيت صامت)
        $this->report($credential, [
            'release_id' => $release->id,
            'component_id' => $deployment->component_id,
            'status' => 'started',
        ], 'e2e-reject-start')->assertStatus(403)
            ->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');

        $this->assertSame('1.0.0', $deployment->fresh()->version); // لم يُمس النشر

        // ─── 4) موافقة جديدة → بدء → نجاح يستهلك الموافقة ويحدّث النشر ───
        Mail::fake();

        $this->asUser($ops)->post(route('updates.approvals.store'), [
            'installation_id' => $installation->id,
            'release_id' => $release->id,
        ])->assertRedirect();

        $approval2 = UpdateApproval::query()->where('id', '!=', $approval->id)->sole();
        $approvalUrl2 = '';
        Mail::assertQueued(UpdateApprovalMail::class, function (UpdateApprovalMail $mail) use (&$approvalUrl2): bool {
            $approvalUrl2 = $mail->approvalUrl;

            return true;
        });

        $this->post($approvalUrl2, ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(UpdateApproval::STATUS_APPROVED, $approval2->refresh()->status);

        $this->report($credential, [
            'release_id' => $release->id,
            'component_id' => $deployment->component_id,
            'status' => 'started',
        ], 'e2e-start-1')->assertStatus(200)
            ->assertJsonPath('data.report.status', 'started');

        $this->report($credential, [
            'release_id' => $release->id,
            'component_id' => $deployment->component_id,
            'status' => 'succeeded',
        ], 'e2e-done-1')->assertStatus(200)
            ->assertJsonPath('data.report.status', 'succeeded')
            ->assertJsonPath('data.previous_version', '1.0.0')
            ->assertJsonPath('data.target_version', '1.1.0');

        $deployment->refresh();
        $this->assertSame('1.1.0', $deployment->version);
        $this->assertSame($release->id, (string) $deployment->installed_release_id);

        // الموافقة استُهلكت عند النجاح (استهلاك ذري — §M9)
        $this->assertNotNull($approval2->fresh()->consumed_at);

        // ─── 5) نجاح مكرر بلا موافقة جديدة → UPDATE_NOT_APPROVED ──────────
        // الموافقة استُهلكت: أي نجاح لاحق يحتاج موافقة عميل جديدة — لا تثبيت صامت
        $this->report($credential, [
            'release_id' => $release->id,
            'component_id' => $deployment->component_id,
            'status' => 'succeeded',
        ], 'e2e-done-2')->assertStatus(403)
            ->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');

        // ─── 6) المسار موثق في Audit ─────────────────────────────────────
        // قرار العميل يوثق updates.approval_rejected ثم updates.approval_approved
        foreach (['releases.created', 'updates.approval_requested', 'updates.approval_rejected', 'updates.approval_approved'] as $action) {
            $this->assertNotNull(
                AuditLog::query()->where('action', $action)->first(),
                "Audit action [$action] missing on the updates E2E path",
            );
        }

        // سجل تنفيذ النشر مقيد
        $this->assertSame(
            1,
            DeploymentReleaseHistory::query()
                ->where('deployment_id', $deployment->id)->count(),
        );
    }

    /** تقرير تحديث موقّع مع مفتاح Idempotency */
    private function report(InstallationCredential $credential, array $payload, string $idempotencyKey)
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', self::REPORT, $body);
        $headers['X-SCC-Idempotency-Key'] = $idempotencyKey;

        return $this->postJson(self::REPORT, $payload, $headers);
    }
}
