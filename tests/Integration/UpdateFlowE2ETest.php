<?php

namespace Tests\Integration;

use App\Models\User;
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
use App\Modules\Updates\Models\UpdateReport;
use Database\Factories\ReleaseFactory;
use Illuminate\Support\Facades\Mail;
use Scc\Connector\Client\SccConnectorClient;
use Scc\Connector\Config\SccConnectorConfig;
use Tests\TestCase;

/**
 * E2E مسار التحديث عبر حزمة العميل الحقيقية — خطة التنفيذ §9.2 مسار E:
 * «إنشاء Release، عرضه، رفضه والتأكد من عدم التنفيذ، الموافقة، تسجيل بدء ونتيجة».
 * معيار قبول M9: لا يبدأ تحديث دون موافقة موثقة، وتظهر النتيجة والإصدار السابق
 * والمستهدف. لا تثبيت صامت.
 */
final class UpdateFlowE2ETest extends TestCase
{
    private Installation $installation;

    private Deployment $deployment;

    private InstallationCredential $credential;

    private SccConnectorClient $client;

    private User $ops;

    protected function setUp(): void
    {
        parent::setUp();

        // السلسلة متسقة: مكون → منتج واحد للتثبيت والنشر والإصدار
        $component = ProductComponent::factory()->create();

        $this->installation = Installation::factory()->active()->create([
            'product_id' => $component->product_id,
        ]);
        $this->deployment = Deployment::factory()->deployed()->create([
            'installation_id' => $this->installation->id,
            'component_id' => $component->id,
            'version' => '1.0.0',
        ]);
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);

        $this->client = (new SccConnectorClient(
            new SccConnectorConfig('http://scc.test', $this->credential->key_id, (string) $this->credential->secret_encrypted),
        ))->withTransport(function (string $method, string $path, array $headers, string $body) {
            $response = $this->call($method, $path, [], [], [], $this->transformHeadersToServerVars($headers), $body);

            return (array) $response->json();
        });

        $this->ops = $this->userWithRole('operations_manager', 'ops@test.local');

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@customer.example',
        ]);
    }

    private function publishRelease(string $version): Release
    {
        // التسجيل عبر لوحة الإدارة (وليس المصنع) — Audit الكامل: releases.created ثم status_changed
        $this->asUser($this->ops)->post(route('releases.store'), [
            'product_id' => $this->deployment->component->product_id,
            'component_id' => $this->deployment->component_id,
            'version' => $version,
            'channel' => 'stable',
            'notes' => 'تحسين أداء الاستعلامات وإصلاح مشكلة اتصال',
            'is_mandatory' => false,
            'mandatory_after' => null,
            'download_url' => null,
            'checksum_sha256' => null,
        ])->assertRedirect();

        $release = Release::query()
            ->where('component_id', $this->deployment->component_id)
            ->where('version', $version)
            ->firstOrFail();

        $this->asUser($this->ops)->post(route('releases.publish', $release))->assertRedirect();

        return $release->fresh();
    }

    private function requestApproval(Release $release): UpdateApproval
    {
        $this->asUser($this->ops)->post(route('updates.approvals.store'), [
            'installation_id' => $this->installation->id,
            'release_id' => $release->id,
        ])->assertRedirect();

        return UpdateApproval::query()
            ->where('release_id', $release->id)
            ->orderByDesc('created_at')
            ->firstOrFail();
    }

    private function grabApprovalUrl(): string
    {
        $approvalUrl = '';
        Mail::assertQueued(UpdateApprovalMail::class, function (UpdateApprovalMail $mail) use (&$approvalUrl): bool {
            $approvalUrl = $mail->approvalUrl;

            return $mail->hasTo('contact@customer.example');
        });

        return $approvalUrl;
    }

    public function test_path_e_create_show_reject_no_execution_then_approve_start_succeed(): void
    {
        Mail::fake();

        // 1) إنشاء Release ونشره
        $release = $this->publishRelease('1.1.0');

        // 2) عرضه — النبضة تعرضه متاحاً مع حالة الموافقة none والإصدار السابق والمستهدف
        $heartbeat = $this->client->heartbeat(['health' => 'ok']);
        $this->assertTrue($heartbeat['ok']);
        $updates = $heartbeat['data']['available_updates'];
        $this->assertCount(1, $updates);
        $this->assertSame('1.0.0', $updates[0]['current_version']);
        $this->assertSame('1.1.0', $updates[0]['target_version']);
        $this->assertSame('none', $updates[0]['approval_status']);
        $this->assertFalse($updates[0]['is_mandatory']);

        // 3) الرفض والتأكد من عدم التنفيذ — بند قبول M9
        $this->asUser($this->ops)->post(route('updates.approvals.store'), [
            'installation_id' => $this->installation->id,
            'release_id' => $release->id,
        ])->assertRedirect();
        $approvalUrl = $this->grabApprovalUrl();
        $this->assertNotSame('', $approvalUrl);

        $this->get($approvalUrl)->assertOk();
        $this->post($approvalUrl, ['decision' => 'reject']);
        $approval = $release->approvals()->sole();
        $this->assertSame(UpdateApproval::STATUS_REJECTED, $approval->status);

        // محاولة البدء بعد الرفض ترفض خادمياً — لا تنفيذ إطلاقاً
        $rejected = $this->client->reportUpdate($release->id, $this->deployment->component_id, 'started', null, 'e2e-reject');
        $this->assertFalse($rejected['ok']);
        $this->assertSame('UPDATE_NOT_APPROVED', $rejected['error']['code']);
        $this->assertSame(0, UpdateReport::query()->count());
        $this->assertSame('1.0.0', $this->deployment->fresh()->version);

        // 4) موافقة جديدة موثقة — القرار عبر الرابط (الموافقة الأولى مرفوضة؛
        //    نلتقط المعلقة الحية حصراً — created_at متساوية محتملة فلا نعتمد الترتيب)
        $this->asUser($this->ops)->post(route('updates.approvals.store'), [
            'installation_id' => $this->installation->id,
            'release_id' => $release->id,
        ])->assertRedirect();

        $secondApproval = UpdateApproval::query()
            ->where('release_id', $release->id)
            ->where('status', UpdateApproval::STATUS_PENDING)
            ->firstOrFail();
        $secondUrl = $this->grabApprovalUrl();
        $this->get($secondUrl)->assertOk()->assertSee('1.1.0');
        $this->post($secondUrl, ['decision' => 'approve']);
        $this->assertSame(UpdateApproval::STATUS_APPROVED, $secondApproval->fresh()->status);

        // النبضة تعرض الموافقة المعتمدة — القناة تعرف أنها جاهزة للبدء
        $heartbeat = $this->client->heartbeat(['health' => 'ok']);
        $this->assertSame('approved', $heartbeat['data']['available_updates'][0]['approval_status']);

        // 5) تسجيل البدء والنتيجة عبر حزمة العميل — الإصدار السابق والمستهدف في الاستجابة
        $started = $this->client->reportUpdate($release->id, $this->deployment->component_id, 'started', null, 'e2e-start');
        $this->assertTrue($started['ok']);
        $this->assertSame('1.0.0', $started['data']['previous_version']);
        $this->assertSame('1.1.0', $started['data']['target_version']);

        $succeeded = $this->client->reportUpdate($release->id, $this->deployment->component_id, 'succeeded', null, 'e2e-done');
        $this->assertTrue($succeeded['ok']);
        $this->assertSame('1.0.0', $succeeded['data']['previous_version']);
        $this->assertSame('1.1.0', $succeeded['data']['target_version']);

        // 6) النتيجة: النشر انتقل إلى الإصدار المستهدف وسجلت الموافقة استُهلكت
        $deployment = $this->deployment->fresh();
        $this->assertSame('1.1.0', $deployment->version);
        $this->assertSame($release->id, (string) $deployment->installed_release_id);
        $this->assertNotNull($secondApproval->fresh()->consumed_at);
        $this->assertSame(1, DeploymentReleaseHistory::query()->count());

        // النبضة بعد النجاح — لا تحديث متاح بعد الآن (نفس الإصدار)
        $heartbeat = $this->client->heartbeat(['health' => 'ok']);
        $this->assertSame([], $heartbeat['data']['available_updates']);

        // 7) Audit الكامل: طلب → رابط → رفض → طلب → رابط → موافقة → بدء → نجاح
        $actions = AuditLog::query()->pluck('action')->all();

        foreach ([
            'releases.created',
            'releases.status_changed',
            'updates.approval_requested',
            'updates.approval_link_issued',
            'updates.approval_rejected',
            'updates.approval_approved',
            'updates.report.started',
            'updates.report.succeeded',
        ] as $expected) {
            $this->assertContains($expected, $actions, "Audit ناقص: $expected");
        }
    }

    public function test_heartbeat_shows_mandatory_flag_and_checksum_when_distributed(): void
    {
        /** @var Release $release */
        $release = ReleaseFactory::new()->forComponent($this->deployment->component)->create([
            'version' => '2.0.0',
            'is_mandatory' => true,
            'mandatory_after' => now()->addDays(7),
            'download_url' => 'https://releases.example.com/demo-2.0.0.zip',
            'checksum_sha256' => str_repeat('cd', 32),
        ]);

        $this->asUser($this->ops)->post(route('releases.publish', $release))->assertRedirect();

        $heartbeat = $this->client->heartbeat(['health' => 'ok']);
        $updates = $heartbeat['data']['available_updates'];
        $this->assertCount(1, $updates);
        $this->assertTrue($updates[0]['is_mandatory']);
        $this->assertSame('https://releases.example.com/demo-2.0.0.zip', $updates[0]['download_url']);
        $this->assertSame(str_repeat('cd', 32), $updates[0]['checksum_sha256']);
    }
}
