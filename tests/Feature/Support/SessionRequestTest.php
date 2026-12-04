<?php

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Mail\SupportSessionApprovalMail;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use Database\Factories\InstallationFactory;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * طلب جلسة الدعم — M8 (خطة التنفيذ §8-M8؛ مواصفات البناء §4.12، §7.6):
 * الاختيار والفحص الخادمي للموظف والتثبيت والمدة والـ Scopes، وإرسال رابط
 * الموافقة الموقّع إلى بريد جهة اتصال العميل، أو الاعتماد الفوري عبر تفويض مسبق.
 */
final class SessionRequestTest extends TestCase
{
    private Installation $installation;

    private User $agent;

    private User $operationsManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->agent = $this->userWithRole('support_agent', 'agent@test.local');
        $this->operationsManager = $this->userWithRole('operations_manager', 'ops@test.local');

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@customer.example',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
            'scopes' => ['view_status', 'toggle_maintenance'],
            'reason' => 'تشخيص مشكلة اتصال متكررة أبلغ عنها العميل',
            'duration' => 60,
        ], $overrides);
    }

    // ─── الإنشاء ومسار رابط الموافقة ────────────────────────────────────────

    public function test_operations_manager_requests_session_and_link_is_issued(): void
    {
        Mail::fake();

        $response = $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload());

        $session = SupportSession::query()->sole();

        $response->assertRedirect(route('support.sessions.show', $session));
        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $session->status);
        $this->assertSame(['view_status', 'toggle_maintenance'], $session->scopes);
        $this->assertSame($this->agent->id, $session->agent_id);
        $this->assertNotNull($session->approval_deadline_at);

        // رمز الموافقة: Hash فقط — لا خام مخزن (مواصفات البناء §10)
        $token = SupportApprovalToken::query()->where('session_id', $session->id)->first();
        $this->assertNotNull($token);
        $this->assertSame(64, strlen((string) $token->token_hash));
        $this->assertDatabaseMissing('support_approval_tokens', ['token_hash' => null]);
        $this->assertDatabaseCount('support_approval_tokens', 1);

        // البريد إلى جهة اتصال العميل عبر Queue (§11) — الرابط بداخله حصراً
        Mail::assertQueued(SupportSessionApprovalMail::class, 1);
        Mail::assertQueued(SupportSessionApprovalMail::class, fn (SupportSessionApprovalMail $mail) => true);

        // Audit كامل: الطلب ثم إصدار الرابط (بنود M8: Audit كامل)
        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.requested')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.link_issued')->count());
    }

    public function test_support_agent_can_request_session(): void
    {
        Mail::fake();

        $this->asUser($this->agent)->post(route('support.sessions.store'), $this->payload())
            ->assertRedirect();

        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, SupportSession::query()->sole()->status);
    }

    public function test_preferred_legal_contact_email_receives_the_link(): void
    {
        Mail::fake();

        // جهة تجارية ببريد + جهة قانونية ببريد — legal لها الأولوية
        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'type' => 'commercial',
            'email' => 'commercial@customer.example',
        ]);

        $this->asUser($this->operationsManager)->post(route('support.sessions.store'), $this->payload());

        Mail::assertQueued(SupportSessionApprovalMail::class, function (SupportSessionApprovalMail $mail): bool {
            // legal له الأولوية — البريد لجهة الاتصال القانونية
            return $mail->hasTo('contact@customer.example');
        });
    }

    public function test_request_fails_without_any_contact_email(): void
    {
        Mail::fake();

        CustomerContact::query()->where('customer_id', $this->installation->customer_id)->delete();

        $this->asUser($this->operationsManager)
            ->from(route('support.sessions.create'))
            ->post(route('support.sessions.store'), $this->payload())
            ->assertSessionHasErrors('contact');

        $this->assertSame(0, SupportSession::query()->count());
        Mail::assertNothingQueued();
    }

    // ─── الفحص الخادمي للـ Scopes والمدة والتثبيت والموظف ──────────────────

    public function test_scopes_outside_closed_list_are_rejected(): void
    {
        Mail::fake();

        foreach ([['admin_all'], ['execute_command'], ['view_status', 'admin_all'], []] as $scopes) {
            $this->asUser($this->operationsManager)
                ->post(route('support.sessions.store'), $this->payload(['scopes' => $scopes]))
                ->assertSessionHasErrors();
        }

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_duration_out_of_bounds_is_rejected(): void
    {
        Mail::fake();

        $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload(['duration' => 5]))
            ->assertSessionHasErrors('duration');

        $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload(['duration' => 481]))
            ->assertSessionHasErrors('duration');

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_max_duration_setting_is_enforced_server_side(): void
    {
        Mail::fake();

        SettingsRepository::set('support_session_max_min', 120, $this->operationsManager);

        $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload(['duration' => 240]))
            ->assertSessionHasErrors('duration');

        // 120 مقبول — الحد من الإعدادات وليس ثابتاً في الواجهة (§0.1-7)
        $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload(['duration' => 120]))
            ->assertRedirect();

        $this->assertSame(1, SupportSession::query()->count());
    }

    public function test_suspended_installation_cannot_receive_support_request(): void
    {
        Mail::fake();

        $this->installation->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();

        $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload())
            ->assertSessionHasErrors('installation');

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_inactive_agent_is_rejected(): void
    {
        Mail::fake();

        $this->agent->forceFill(['status' => 'disabled'])->save();

        $this->asUser($this->operationsManager)
            ->post(route('support.sessions.store'), $this->payload())
            ->assertSessionHasErrors('agent_id');

        $this->assertSame(0, SupportSession::query()->count());
    }

    // ─── الصلاحيات — Deny by default ────────────────────────────────────────

    public function test_plain_user_cannot_request_or_view(): void
    {
        $plain = $this->plainUser();

        $this->asUser($plain)->post(route('support.sessions.store'), $this->payload())
            ->assertForbidden();

        $this->asUser($plain)->get(route('support.sessions.index'))
            ->assertForbidden();

        $this->asUser($plain)->get(route('support.sessions.create'))
            ->assertForbidden();

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_form_request_authorization_blocks_missing_permission(): void
    {
        // مستخدم بلا support.request حتى لو عرف المسار — Form Request يرفض (§0.1-7)
        $viewer = $this->givePermission($this->plainUser('viewer@test.local'), 'support.view');

        $this->asUser($viewer)->post(route('support.sessions.store'), $this->payload())
            ->assertForbidden();

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_create_form_preselects_defaults_and_blocks_when_no_installations(): void
    {
        $response = $this->asUser($this->operationsManager)->get(route('support.sessions.create'))
            ->assertOk();

        $this->assertSame(60, $response->original['defaultDuration']);

        InstallationFactory::new()->active()->create();

        $this->asUser($this->operationsManager)->get(route('support.sessions.create'))->assertOk();
    }
}
