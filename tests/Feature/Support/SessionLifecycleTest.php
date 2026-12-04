<?php

namespace Tests\Feature\Support;

use App\Connector\Models\ConnectorCommand;
use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Actions\ExpireSupportSessionsAction;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use Database\Factories\SupportSessionFactory;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * دورة حياة الجلسة — M8 (خطة التنفيذ §8-M8؛ مواصفات البناء §6.4، §7.6، §9.2):
 * البدء للموظف المكلَّف حصراً، الإنهاء اليدوي للموظف، الإنهاء الإداري يصرف أمر
 * end_support_session من القائمة البيضاء، الإلغاء قبل البدء، والانتهاء التلقائي
 * المجدول (بند M8: «الجلسة تنتهي تلقائياً») مع وصف الرمز المحلي.
 */
final class SessionLifecycleTest extends TestCase
{
    private Installation $installation;

    private SupportSession $session;

    private User $agent;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->agent = $this->userWithRole('support_agent', 'agent@test.local');
        $this->admin = $this->userWithRole('operations_manager', 'ops@test.local');

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'email' => 'contact@customer.example',
        ]);

        Mail::fake();

        // جلسة معتمدة جاهزة للبدء — عبر التفويض المسبق المعطل مسار الرابط المباشر:
        // نعتمد عبر Factory ثم نختبر البدء والانتهاء
        $this->session = SupportSessionFactory::new()
            ->approved()
            ->withScopes(['view_status', 'manage_devices'])
            ->create([
                'installation_id' => $this->installation->id,
                'requested_by' => $this->agent->id,
                'agent_id' => $this->agent->id,
            ]);
    }

    // ─── البدء ──────────────────────────────────────────────────────────────

    public function test_assigned_agent_starts_the_session(): void
    {
        $this->asUser($this->agent)
            ->post(route('support.sessions.start', $this->session))
            ->assertRedirect();

        $this->session->refresh();
        $this->assertSame(SupportSession::STATUS_ACTIVE, $this->session->status);
        $this->assertNotNull($this->session->started_at);
        $this->assertNotNull($this->session->expires_at);

        // المدة من الدقيقة المطلوبة (60) — إطار زمني خادمي (Carbon 3: الفرق موقّع)
        $this->assertGreaterThanOrEqual(59,
            abs($this->session->started_at->diffInSeconds($this->session->expires_at)),
        );

        // رمز الجلسة المستقل قصير العمر — مشفر في السكون (Laravel Crypt §1-10):
        // المخزن JSON مشفر base64 (eyJ...) ولا يطابق النص المفكوك أبداً
        $this->assertNotNull($this->session->session_token_encrypted);
        $stored = (string) $this->session->getRawOriginal('session_token_encrypted');
        $this->assertStringStartsWith('eyJ', $stored);
        $this->assertNotSame($this->session->session_token_encrypted, $stored);

        // Audit كامل (بنود M8)
        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.started')
            ->where('entity_id', (string) $this->session->id)->count());
    }

    public function test_non_assigned_agent_cannot_start(): void
    {
        $other = $this->userWithRole('support_agent', 'other@test.local');

        $this->asUser($other)
            ->post(route('support.sessions.start', $this->session))
            ->assertSessionHasErrors('session');

        $this->assertSame(SupportSession::STATUS_APPROVED, $this->session->fresh()->status);
    }

    public function test_awaiting_or_requested_session_cannot_start_directly(): void
    {
        $requested = SupportSessionFactory::new()->create([
            'installation_id' => $this->installation->id,
            'requested_by' => $this->agent->id,
            'agent_id' => $this->agent->id,
        ]);

        $this->asUser($this->agent)
            ->post(route('support.sessions.start', $requested))
            ->assertSessionHasErrors('status');

        $this->assertSame(SupportSession::STATUS_REQUESTED, $requested->fresh()->status);
        // المحاولة المرفوضة مسجلة (§7: سجل الانتقال الناجح، والرفض موثق أيضاً)
        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.status_rejected')->count());
    }

    // ─── الإنهاء اليدوي من الموظف ───────────────────────────────────────────

    public function test_assigned_agent_ends_active_session(): void
    {
        $this->session = SupportSessionFactory::new()->active()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        $this->asUser($this->agent)
            ->post(route('support.sessions.end', $this->session))
            ->assertRedirect();

        $this->session->refresh();
        $this->assertSame(SupportSession::STATUS_ENDED, $this->session->status);
        $this->assertSame($this->agent->id, $this->session->ended_by);
        $this->assertSame(SupportSession::END_REASON_MANUAL, $this->session->ended_reason);

        // الرمز ينتهي تلقائياً عند الإنهاء (§7.6)
        $this->assertNull($this->session->session_token_encrypted);
    }

    // ─── الإنهاء الإداري — يصرف أمر القائمة البيضاء ─────────────────────────

    public function test_admin_terminate_issues_end_support_session_command(): void
    {
        $this->session = SupportSessionFactory::new()->active()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        $this->asUser($this->admin)
            ->post(route('support.sessions.terminate', $this->session), [
                'reason' => 'إنهاء بسبب نزاع على الصلاحيات',
            ])
            ->assertRedirect();

        $this->session->refresh();
        $this->assertSame(SupportSession::STATUS_TERMINATED, $this->session->status);
        $this->assertSame($this->admin->id, $this->session->ended_by);
        $this->assertNull($this->session->session_token_encrypted);

        // أمر end_support_session من القائمة البيضاء المغلقة (§7.4)
        $command = ConnectorCommand::query()->where('installation_id', $this->installation->id)
            ->where('type', 'end_support_session')->first();
        $this->assertNotNull($command);
        $this->assertSame('pending', $command->status);
        $this->assertSame((string) $this->session->id, $command->payload['session_id']);
    }

    public function test_support_agent_cannot_terminate(): void
    {
        // support.terminate لموظف الدعم غير موجودة (§9.2) — Deny by default
        $this->session = SupportSessionFactory::new()->active()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        $this->asUser($this->agent)
            ->post(route('support.sessions.terminate', $this->session), ['reason' => 'x'])
            ->assertForbidden();

        $this->assertSame(SupportSession::STATUS_ACTIVE, $this->session->fresh()->status);
    }

    public function test_terminated_session_cannot_be_ended_again(): void
    {
        $this->session = SupportSessionFactory::new()->terminated()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        $this->asUser($this->agent)
            ->post(route('support.sessions.end', $this->session))
            ->assertSessionHasErrors('status');

        $this->assertSame(SupportSession::STATUS_TERMINATED, $this->session->fresh()->status);
    }

    // ─── الإلغاء قبل البدء ──────────────────────────────────────────────────

    public function test_agent_cancels_pending_session_and_token_is_consumed(): void
    {
        $this->session = SupportSessionFactory::new()->awaitingApproval()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        $token = SupportApprovalToken::factory()->create([
            'session_id' => $this->session->id,
            'expires_at' => now()->addHours(24),
        ]);

        $this->asUser($this->agent)
            ->post(route('support.sessions.cancel', $this->session))
            ->assertRedirect();

        $this->session->refresh();
        $this->assertSame(SupportSession::STATUS_CANCELLED, $this->session->status);

        $token->refresh();
        $this->assertNotNull($token->consumed_at);
    }

    // ─── الانتهاء التلقائي المجدول ──────────────────────────────────────────

    public function test_overdue_active_session_auto_ends_with_local_stop_command(): void
    {
        $overdue = SupportSessionFactory::new()->overdue()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        $counts = app(ExpireSupportSessionsAction::class)();

        $this->assertSame(1, $counts['auto_ended']);

        $overdue->refresh();
        $this->assertSame(SupportSession::STATUS_ENDED, $overdue->status);
        $this->assertSame(SupportSession::END_REASON_AUTO_EXPIRED, $overdue->ended_reason);
        $this->assertNull($overdue->ended_by); // نظام
        $this->assertNull($overdue->session_token_encrypted);

        // أمر إيقاف الرمز المحلي
        $this->assertSame(1, ConnectorCommand::query()
            ->where('type', 'end_support_session')
            ->where('installation_id', $this->installation->id)->count());

        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.ended')
            ->where('entity_id', (string) $overdue->id)->count());
    }

    public function test_overdue_awaiting_approval_expires(): void
    {
        $pending = SupportSessionFactory::new()->awaitingApproval()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
            'approval_deadline_at' => now()->subMinutes(10),
        ]);

        $counts = app(ExpireSupportSessionsAction::class)();

        $this->assertSame(1, $counts['expired_approvals']);
        $this->assertSame(SupportSession::STATUS_EXPIRED, $pending->fresh()->status);
    }

    public function test_approved_but_never_started_expires_after_deadline(): void
    {
        $approved = SupportSessionFactory::new()->approved()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
            'approved_at' => now()->subHours(25), // بعد مهلة 24 ساعة
        ]);

        $counts = app(ExpireSupportSessionsAction::class)();

        $this->assertSame(1, $counts['expired_approved']);
        $this->assertSame(SupportSession::STATUS_EXPIRED, $approved->fresh()->status);
    }

    public function test_active_session_within_duration_is_not_ended(): void
    {
        $this->session = SupportSessionFactory::new()->active()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
        ]);

        app(ExpireSupportSessionsAction::class)();

        $this->assertSame(SupportSession::STATUS_ACTIVE, $this->session->fresh()->status);
    }
}
