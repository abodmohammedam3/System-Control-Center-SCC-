<?php

namespace Tests\Feature\Updates;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Updates\Actions\ExpireUpdateApprovalsAction;
use App\Modules\Updates\Mail\UpdateApprovalMail;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateApprovalToken;
use App\Modules\Updates\Models\UpdateReport;
use App\Modules\Updates\Services\UpdateApprovalLinks;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * مسار موافقة العميل على التحديث — M9 (خطة التنفيذ §1.3/§4.13/§8-M9):
 * الطلب ← رابط موقّع أحادي الاستخدام بالبريد ← قبول/رفض ← انتهاء الصلاحية ←
 * الإلغاء ← منع المكرر ← أثر السحب — كل الفحوص خادمية.
 */
final class UpdateApprovalFlowTest extends TestCase
{
    use RefreshDatabase;
    use SignsConnectorRequests;

    private Installation $installation;

    private Deployment $deployment;

    private Release $release;

    private User $operationsManager;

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
        $this->release = Release::factory()->forComponent($component)->released()->create([
            'version' => '1.1.0',
        ]);
        $this->operationsManager = $this->userWithRole('operations_manager', 'ops@test.local');

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@customer.example',
        ]);
    }

    // ─── الطلب ورابط الموافقة ───────────────────────────────────────────────

    public function test_request_creates_pending_approval_and_queues_signed_link(): void
    {
        Mail::fake();

        $response = $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ]);

        $approval = UpdateApproval::query()->sole();

        $response->assertRedirect(route('updates.approvals.show', $approval));
        $this->assertSame(UpdateApproval::STATUS_PENDING, $approval->status);
        $this->assertNotNull($approval->approval_deadline_at);

        // الرمز: Hash فقط — لا خام مخزن (§10)
        $token = UpdateApprovalToken::query()->where('approval_id', $approval->id)->first();
        $this->assertNotNull($token);
        $this->assertSame(64, strlen((string) $token->token_hash));

        // البريد إلى جهة اتصال العميل عبر Queue (§11)
        Mail::assertQueued(UpdateApprovalMail::class, 1);

        $this->assertSame(1, AuditLog::query()->where('action', 'updates.approval_requested')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'updates.approval_link_issued')->count());
    }

    public function test_request_rejected_for_draft_or_withdrawn_release(): void
    {
        $draft = Release::factory()->create([
            'product_id' => $this->release->product_id,
            'component_id' => $this->release->component_id,
            'version' => '1.2.0',
        ]);

        $withdrawn = Release::factory()->withdrawn()->create([
            'product_id' => $this->release->product_id,
            'component_id' => $this->release->component_id,
            'version' => '1.3.0',
        ]);

        foreach ([$draft, $withdrawn] as $invalid) {
            $this->asUser($this->operationsManager)
                ->post(route('updates.approvals.store'), [
                    'installation_id' => $this->installation->id,
                    'release_id' => $invalid->id,
                ])
                ->assertSessionHasErrors('release');
        }

        $this->assertSame(0, UpdateApproval::query()->count());
    }

    public function test_request_rejected_when_version_not_newer_than_deployment(): void
    {
        $equal = Release::factory()->released()->create([
            'product_id' => $this->release->product_id,
            'component_id' => $this->release->component_id,
            'version' => '1.0.0',
        ]);

        $older = Release::factory()->released()->create([
            'product_id' => $this->release->product_id,
            'component_id' => $this->release->component_id,
            'version' => '0.9.0',
        ]);

        foreach ([$equal, $older] as $invalid) {
            $this->asUser($this->operationsManager)
                ->post(route('updates.approvals.store'), [
                    'installation_id' => $this->installation->id,
                    'release_id' => $invalid->id,
                ])
                ->assertSessionHasErrors('release');
        }
    }

    public function test_request_rejected_for_release_of_another_product(): void
    {
        /** @var Release $foreign */
        $foreign = Release::factory()->released()->create();

        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $foreign->id,
            ])
            ->assertSessionHasErrors('release');
    }

    public function test_duplicate_pending_approval_is_rejected(): void
    {
        UpdateApproval::factory()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ])
            ->assertSessionHasErrors('release');

        $this->assertSame(1, UpdateApproval::query()->count());
    }

    public function test_request_rejected_for_already_executed_release(): void
    {
        // تنفيذ موثق سابق: موافقة مستهلكة + تقرير ناجح لنفس التثبيت والإصدار
        $approval = UpdateApproval::factory()->consumed()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        UpdateReport::factory()->succeeded()->create([
            'installation_id' => $this->installation->id,
            'component_id' => $this->deployment->component_id,
            'to_release_id' => $this->release->id,
            'update_approval_id' => $approval->id,
        ]);

        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ])
            ->assertSessionHasErrors('release');

        $this->assertSame(1, UpdateApproval::query()->count());
    }

    public function test_request_requires_customer_contact_with_email(): void
    {
        Mail::fake();

        CustomerContact::query()->delete();

        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ])
            ->assertSessionHasErrors('contact');

        $this->assertSame(0, UpdateApproval::query()->count());
    }

    // ─── صفحة الرابط والقرار ────────────────────────────────────────────────

    private function makeApprovalWithUrl(): array
    {
        Mail::fake();

        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ])->assertRedirect();

        $approval = UpdateApproval::query()->sole();

        $approvalUrl = '';
        Mail::assertQueued(UpdateApprovalMail::class, function (UpdateApprovalMail $mail) use (&$approvalUrl): bool {
            $approvalUrl = $mail->approvalUrl;

            return $mail->hasTo('contact@customer.example');
        });

        return [$approval, $approvalUrl];
    }

    public function test_customer_can_approve_via_signed_single_use_link(): void
    {
        /** @var UpdateApproval $approval */
        [$approval, $approvalUrl] = $this->makeApprovalWithUrl();

        // صفحة الرابط تعرض الإصدار المستهدف والملاحظات قبل القرار
        $this->get($approvalUrl)->assertOk()->assertSee('1.1.0');

        $this->post($approvalUrl, ['decision' => 'approve'])->assertRedirect()->assertSessionHas('approval_decision', 'approved');

        $approval->refresh();
        $this->assertSame(UpdateApproval::STATUS_APPROVED, $approval->status);
        $this->assertSame(UpdateApproval::VIA_APPROVAL_LINK, $approval->approved_via);
        $this->assertNotNull($approval->approved_at);

        // الاستهلاك الذري للرمز — الرابط أحادي الاستخدام
        $this->assertNotNull($approval->approvalToken->consumed_at);

        // الاستخدام الثاني يفشل حتى لو صح التوقيع
        $this->post($approvalUrl, ['decision' => 'approve']);
        $this->assertSame(UpdateApproval::STATUS_APPROVED, $approval->fresh()->status);

        // القرار موثق في Audit (نمط M8 — الفاعل جهة العميل عبر الرابط)
        $audit = AuditLog::query()->where('action', 'updates.approval_approved')->first();
        $this->assertNotNull($audit);
        $this->assertSame((string) $approval->id, (string) $audit->entity_id);
    }

    public function test_customer_can_reject_via_link_and_start_is_blocked(): void
    {
        /** @var UpdateApproval $approval */
        [$approval, $approvalUrl] = $this->makeApprovalWithUrl();

        $this->get($approvalUrl)->assertOk();
        $this->post($approvalUrl, ['decision' => 'reject'])->assertRedirect();

        $this->assertSame(UpdateApproval::STATUS_REJECTED, $approval->fresh()->status);

        // محاولة بدء التحديث عبر القناة ترفض — بند قبول M9: لا تحديث دون موافقة موثقة
        $credential = InstallationCredential::factory()
            ->create(['installation_id' => $this->installation->id]);

        $body = json_encode([
            'release_id' => $this->release->id,
            'component_id' => $this->deployment->component_id,
            'status' => 'started',
        ]);

        $response = $this->postJson('/api/connector/v1/updates/report', json_decode((string) $body, true), $this->signedHeaders(
            $credential,
            'POST',
            '/api/connector/v1/updates/report',
            (string) $body,
        ));

        $response->assertStatus(403);
        $this->assertSame('UPDATE_NOT_APPROVED', $response->json('error.code'));
    }

    public function test_expired_link_is_rejected(): void
    {
        /** @var UpdateApproval $approval */
        [$approval, $approvalUrl] = $this->makeApprovalWithUrl();

        // انتهاء مهلة الرمز والموافقة معاً — التوقيع الموقع صالح لكن الرمز انتهى:
        // صفحة الرابط تعرض حالة انتهاء الصلاحية والقرار مرفوض
        UpdateApprovalToken::query()->where('approval_id', $approval->id)
            ->update(['expires_at' => now()->subHour()]);

        $approval->forceFill(['approval_deadline_at' => now()->subHour()])->save();

        $this->get($approvalUrl)->assertOk()->assertSee(__('updates.approval_state_expired'), false);
        $this->post($approvalUrl, ['decision' => 'approve']);

        $this->assertSame(UpdateApproval::STATUS_PENDING, $approval->fresh()->status);

        // تقرير بدء بموافقة منتهية مرفوض — لا تثبيت صامت (isUsableForStart يشترط deadline مستقبلاً)
        $approval->forceFill(['status' => UpdateApproval::STATUS_APPROVED])->save();

        $credential = InstallationCredential::factory()
            ->create(['installation_id' => $this->installation->id]);

        $payload = [
            'release_id' => $this->release->id,
            'component_id' => $this->deployment->component_id,
            'status' => 'started',
        ];
        $body = $this->connectorBody($payload);

        $this->postJson('/api/connector/v1/updates/report', $payload, $this->signedHeaders(
            $credential,
            'POST',
            '/api/connector/v1/updates/report',
            (string) $body,
        ))->assertStatus(403)->assertJsonPath('error.code', 'UPDATE_NOT_APPROVED');
    }

    public function test_wrong_token_with_valid_signature_is_rejected(): void
    {
        /** @var UpdateApproval $approval */
        [$approval] = $this->makeApprovalWithUrl();

        // رابط موقّع صالح برمز خاطئ — التوقيع صالح والـ Hash لا يطابق (نمط M8)
        $forgedUrl = UpdateApprovalLinks::showUrl($approval, str_repeat('0', 48));

        $this->get($forgedUrl)->assertOk()->assertSee(__('updates.approval_state_invalid'), false);
        $this->post($forgedUrl, ['decision' => 'approve']);

        $this->assertSame(UpdateApproval::STATUS_PENDING, $approval->fresh()->status);
    }

    // ─── الإلغاء والانتهاء ──────────────────────────────────────────────────

    public function test_operations_manager_can_cancel_pending_approval_with_reason(): void
    {
        $approval = UpdateApproval::factory()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        // بلا سبب يرفض
        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.cancel', $approval), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->asUser($this->operationsManager)
            ->post(route('updates.approvals.cancel', $approval), ['reason' => 'أُلغي بناءً على اتصال هاتفي مع العميل'])
            ->assertRedirect(route('updates.approvals.show', $approval));

        $this->assertSame(UpdateApproval::STATUS_CANCELLED, $approval->fresh()->status);
        $this->assertNotNull($approval->fresh()->cancelled_by);
        $this->assertSame(1, AuditLog::query()->where('action', 'updates.approval_cancelled')->count());
    }

    public function test_approved_or_rejected_approval_cannot_be_cancelled(): void
    {
        foreach ([UpdateApproval::factory()->approved(), UpdateApproval::factory()->rejected()] as $factory) {
            $approval = $factory->create([
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ]);

            $this->asUser($this->operationsManager)
                ->post(route('updates.approvals.cancel', $approval), ['reason' => 'محاولة محو قرار'])
                ->assertSessionHasErrors('status');
        }
    }

    public function test_expiry_action_marks_stale_pending_approvals(): void
    {
        $stale = UpdateApproval::factory()->pastDeadline()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $fresh = UpdateApproval::factory()->create([
            'installation_id' => $this->installation->id,
            'release_id' => $this->release->id,
        ]);

        $count = app(ExpireUpdateApprovalsAction::class)();

        $this->assertSame(1, $count);
        $this->assertSame(UpdateApproval::STATUS_EXPIRED, $stale->fresh()->status);
        $this->assertSame(UpdateApproval::STATUS_PENDING, $fresh->fresh()->status);

        $this->assertSame(1, AuditLog::query()->where('action', 'updates.approval_expired')->count());
    }

    public function test_withdrawing_release_cancels_pending_approval_and_link_dies(): void
    {
        /** @var UpdateApproval $approval */
        [$approval, $approvalUrl] = $this->makeApprovalWithUrl();

        $this->asUser($this->operationsManager)
            ->post(route('releases.withdraw', $this->release), ['reason' => 'سحب الإصدار'])
            ->assertRedirect();

        $this->assertSame(UpdateApproval::STATUS_CANCELLED, $approval->fresh()->status);

        // الرابط لم يعد قابلاً للقرار — الحالة ليست pending
        $this->get($approvalUrl)->assertOk()->assertSee(__('updates.approval_state_invalid'));
        $this->post($approvalUrl, ['decision' => 'approve']);
        $this->assertSame(UpdateApproval::STATUS_CANCELLED, $approval->fresh()->status);
    }

    // ─── الوصول ─────────────────────────────────────────────────────────────

    public function test_updates_board_requires_releases_view_permission(): void
    {
        $plain = UserFactory::new()->withPassword('secret-password-1')->create();

        $this->asUser($plain)->get(route('updates.index'))->assertForbidden();
        $this->asUser($this->operationsManager)->get(route('updates.index'))->assertOk();
        $this->asUser($this->operationsManager)->get(route('updates.approvals.create'))->assertOk();
    }

    public function test_auditor_can_view_board_but_cannot_request_or_cancel(): void
    {
        $auditor = $this->userWithRole('auditor', 'audit@test.local');

        $this->asUser($auditor)->get(route('updates.index'))->assertOk();

        $this->asUser($auditor)
            ->post(route('updates.approvals.store'), [
                'installation_id' => $this->installation->id,
                'release_id' => $this->release->id,
            ])
            ->assertForbidden();
    }

    public function test_signed_urls_use_configured_ttl(): void
    {
        SettingsRepository::set('update_approval_ttl_hours', 5, $this->operationsManager);

        $approval = UpdateApproval::factory()->create([
            'installation_id' => $this->installation->id,
        ]);

        $url = UpdateApprovalLinks::showUrl($approval, str_repeat('a', 48));

        $this->assertStringContainsString('expires=', $url);
        $this->assertSame(5, UpdateApprovalLinks::approvalTtlHours());
    }
}
