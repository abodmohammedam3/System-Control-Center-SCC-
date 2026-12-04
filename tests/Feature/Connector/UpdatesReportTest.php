<?php

namespace Tests\Feature\Connector;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\DeploymentReleaseHistory;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateReport;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * POST /updates/report — M9 (خطة التنفيذ §4.9/§8-M9؛ مسار E2E-E).
 * القاعدة الحاكمة: «لا يبدأ تحديث دون موافقة موثقة — لا تثبيت صامت»:
 * - started/succeeded بدون موافقة معتمدة صالحة → UPDATE_NOT_APPROVED.
 * - النجاح يحدّث إصدار النشر ويقيد التاريخ ويستهلك الموافقة ذرّياً.
 * - النجاح المكرر → UPDATE_ALREADY_INSTALLED؛ الفشل لا يمنع إعادة المحاولة.
 * - الإصدار غير المعروف/المسحوب والمكون الغريب ترفض (IDOR-safe).
 */
final class UpdatesReportTest extends TestCase
{
    use SignsConnectorRequests;

    private const REPORT = '/api/connector/v1/updates/report';

    private Installation $installation;

    private InstallationCredential $credential;

    private Deployment $deployment;

    private Release $release;

    protected function setUp(): void
    {
        parent::setUp();

        // السلسلة متسقة: مكون → منتج واحد للتثبيت والنشر والإصدار
        $component = ProductComponent::factory()->create();

        $this->installation = Installation::factory()->active()->create([
            'product_id' => $component->product_id,
        ]);
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
        $this->deployment = Deployment::factory()->deployed()->create([
            'installation_id' => $this->installation->id,
            'component_id' => $component->id,
            'version' => '1.0.0',
        ]);
        $this->release = Release::factory()->forComponent($component)->released()->create([
            'version' => '1.1.0',
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'release_id' => $this->release->id,
            'component_id' => $this->deployment->component_id,
            'status' => 'started',
        ], $overrides);
    }

    private function report(array $payload, ?string $idempotencyKey = null): TestResponse
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', self::REPORT, $body);

        if ($idempotencyKey !== null) {
            $headers['X-SCC-Idempotency-Key'] = $idempotencyKey;
        }

        return $this->postJson(self::REPORT, $payload, $headers);
    }

    // ─── لا تثبيت صامت — بند قبول M9 الحاكم ─────────────────────────────────

    public function test_started_without_any_approval_is_rejected(): void
    {
        $response = $this->report($this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');

        $this->assertSame(0, UpdateReport::query()->count());
        $this->assertSame('1.0.0', $this->deployment->fresh()->version);
    }

    public function test_started_with_pending_only_approval_is_rejected(): void
    {
        UpdateApproval::factory()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');
    }

    public function test_started_with_rejected_approval_is_rejected(): void
    {
        UpdateApproval::factory()->rejected()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');
    }

    public function test_started_with_expired_approval_is_rejected(): void
    {
        UpdateApproval::factory()->approved()->pastDeadline()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');
    }

    public function test_started_with_approved_unconsumed_approval_is_accepted(): void
    {
        $approval = UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload(), 'upd-start-1')
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.report.status', 'started')
            ->assertJsonPath('data.previous_version', '1.0.0')
            ->assertJsonPath('data.target_version', '1.1.0');

        $report = UpdateReport::query()->sole();
        $this->assertSame($approval->id, $report->update_approval_id);

        // البدء لا يغير إصدار النشر — فقط النجاح يغيره
        $this->assertNull($this->deployment->fresh()->installed_release_id);
        $this->assertSame('1.0.0', $this->deployment->fresh()->version);
        $this->assertNull($approval->fresh()->consumed_at);

        $this->assertSame(1, AuditLog::query()->where('action', 'updates.report.started')->count());
    }

    // ─── النجاح: تحديث النشر + التاريخ + استهلاك الموافقة ────────────────────

    public function test_succeeded_updates_deployment_version_history_and_consumes_approval(): void
    {
        $approval = UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        // بدء ثم نجاح — نفس الموافقة (إعادة المحاولة المسموحة قبل النتيجة النهائية)
        $this->report($this->payload(['status' => 'started']), 'upd-start-1')->assertStatus(200);
        $this->report($this->payload(['status' => 'succeeded']), 'upd-done-1')
            ->assertStatus(200)
            ->assertJsonPath('data.report.status', 'succeeded')
            ->assertJsonPath('data.previous_version', '1.0.0')
            ->assertJsonPath('data.target_version', '1.1.0');

        $deployment = $this->deployment->fresh();
        $this->assertSame($this->release->id, (string) $deployment->installed_release_id);
        $this->assertSame('1.1.0', $deployment->version);

        $history = DeploymentReleaseHistory::query()->sole();
        $this->assertSame($this->deployment->id, $history->deployment_id);
        $this->assertNull($history->from_release_id);
        $this->assertSame($this->release->id, $history->to_release_id);
        $this->assertNotNull($history->update_report_id);

        $this->assertNotNull($approval->fresh()->consumed_at);

        $this->assertSame(1, AuditLog::query()->where('action', 'updates.report.succeeded')->count());

        // لا حوار قصير: from_release يسجل عند تقرير النجاح بإشارة النشر الحالي
        $succeededReport = UpdateReport::query()->where('status', 'succeeded')->sole();
        $this->assertNull($succeededReport->from_release_id);
    }

    public function test_succeeded_from_older_release_records_from_release(): void
    {
        // نشر مثبت على إصدار 0.9.0 (linked) ثم ترقية إلى 1.1.0
        /** @var Release $previous */
        $previous = Release::factory()->released()->create([
            'product_id' => $this->release->product_id,
            'component_id' => $this->release->component_id,
            'version' => '0.9.0',
        ]);

        $this->deployment->forceFill([
            'installed_release_id' => $previous->id,
            'version' => '0.9.0',
        ])->save();

        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload(['status' => 'succeeded']))->assertStatus(200);

        $history = DeploymentReleaseHistory::query()->sole();
        $this->assertSame($previous->id, $history->from_release_id);
        $this->assertSame($this->release->id, $history->to_release_id);
    }

    public function test_second_succeeded_report_is_rejected_with_already_installed(): void
    {
        // النجاح الأول: موافقة مستهلكة + تقرير ناجح + نشر محدث
        $first = UpdateApproval::factory()->consumed()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        UpdateReport::factory()->succeeded()->create([
            'installation_id' => $this->installation->id,
            'component_id' => $this->deployment->component_id,
            'to_release_id' => $this->release->id,
            'update_approval_id' => $first->id,
            'reported_at' => now()->subMinutes(5),
        ]);
        $this->deployment->forceFill([
            'installed_release_id' => $this->release->id,
            'version' => '1.1.0',
        ])->save();

        // موافقة ثانية معتمدة وغير مستهلكة (طلب لاحق مسموح) — لكن النجاح مكرر
        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload(['status' => 'succeeded']))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'UPDATE_ALREADY_INSTALLED');

        $this->assertSame(1, UpdateReport::query()->where('status', 'succeeded')->count());
    }

    public function test_failed_report_records_summary_and_allows_retry(): void
    {
        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        // فشل — لا يشترط قيداً إضافياً لأنه لا ينفذ شيئاً، ويسجل الملخص
        $this->report($this->payload([
            'status' => 'failed',
            'error_summary' => 'فشل استخراج الحزمة: checksum mismatch',
        ]), 'upd-fail-1')
            ->assertStatus(200)
            ->assertJsonPath('data.report.status', 'failed');

        $failed = UpdateReport::query()->where('status', 'failed')->sole();
        $this->assertStringContainsString('checksum mismatch', (string) $failed->error_summary);
        $this->assertNull($failed->update_approval_id);

        $this->assertNull($this->deployment->fresh()->installed_release_id);

        // إعادة المحاولة بعد الفشل تعمل — نجاح فعلي
        $this->report($this->payload(['status' => 'started']), 'upd-start-2')->assertStatus(200);
        $this->report($this->payload(['status' => 'succeeded']), 'upd-done-2')->assertStatus(200);

        $this->assertSame('1.1.0', $this->deployment->fresh()->version);
    }

    // ─── التحقق من الإصدار والمكون (IDOR-safe) ──────────────────────────────

    public function test_unknown_release_is_rejected(): void
    {
        $this->report($this->payload(['release_id' => str_repeat('0', 26)]))
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_RELEASE_UNKNOWN');
    }

    public function test_release_of_another_product_is_rejected_as_unknown(): void
    {
        /** @var Release $foreign */
        $foreign = Release::factory()->released()->create();

        $this->report($this->payload(['release_id' => $foreign->id]))
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_RELEASE_UNKNOWN');
    }

    public function test_withdrawn_release_is_rejected(): void
    {
        $this->release->forceFill(['status' => Release::STATUS_WITHDRAWN])->save();

        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->report($this->payload())
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_RELEASE_UNKNOWN');
    }

    public function test_component_without_deployment_is_rejected(): void
    {
        // مكون ثانٍ لنفس المنتج بلا نشر في هذا التثبيت — الإصدار صالح والموافقة معتمدة
        $orphanComponent = ProductComponent::factory()->create([
            'product_id' => $this->release->product_id,
        ]);

        $orphanRelease = Release::factory()->released()->create([
            'product_id' => $this->release->product_id,
            'component_id' => $orphanComponent->id,
            'version' => '3.0.0',
        ]);

        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $orphanRelease->id,
        ]);

        $this->report($this->payload([
            'release_id' => $orphanRelease->id,
            'component_id' => $orphanComponent->id,
        ]))
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_COMPONENT_UNKNOWN');
    }

    public function test_component_mismatching_release_component_is_rejected(): void
    {
        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        /** @var Release $other */
        $other = Release::factory()->released()->create();

        $this->report($this->payload(['component_id' => $other->component_id]))
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_COMPONENT_UNKNOWN');
    }

    public function test_decommissioned_deployment_is_rejected(): void
    {
        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->deployment->forceFill(['status' => 'decommissioned'])->save();

        $this->report($this->payload())
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'UPDATE_COMPONENT_UNKNOWN');
    }

    // ─── Idempotency — إعادة الإرسال آمنة (§4.8) ────────────────────────────

    public function test_idempotency_replay_returns_same_response(): void
    {
        UpdateApproval::factory()->approved()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $first = $this->report($this->payload(['status' => 'succeeded']), 'upd-same-key')->assertStatus(200);
        $replay = $this->report($this->payload(['status' => 'succeeded']), 'upd-same-key')->assertStatus(200);

        $this->assertSame($first->json('data.report.id'), $replay->json('data.report.id'));
        $this->assertSame(1, UpdateReport::query()->count());
    }

    public function test_invalid_status_is_validation_error(): void
    {
        $this->report($this->payload(['status' => 'installed']))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }
}
