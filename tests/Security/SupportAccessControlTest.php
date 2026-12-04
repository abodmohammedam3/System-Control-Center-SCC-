<?php

namespace Tests\Security;

use App\Connector\Models\ConnectorCommand;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Actions\RecordSupportEventAction;
use App\Modules\Support\Models\SupportSession;
use Database\Factories\SupportSessionFactory;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * مراقبة الوصول لوحدة الدعم — M8 (مواصفات البناء §9.1 أمنية: IDOR وتصعيد
 * الصلاحيات، §9.2 مصفوفة الأدوار). Deny by default والمحاولات المرفوضة مسجلة.
 */
final class SupportAccessControlTest extends TestCase
{
    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
    }

    // ─── مصفوفة الأدوار §9.2 ────────────────────────────────────────────────

    public function test_operations_manager_has_full_support_access(): void
    {
        $ops = $this->userWithRole('operations_manager');

        $this->asUser($ops)->get(route('support.sessions.index'))->assertOk();
        $this->asUser($ops)->get(route('support.sessions.create'))->assertOk();
        $this->asUser($ops)->get(route('support.sessions.show', SupportSessionFactory::new()->create([
            'installation_id' => $this->installation->id,
        ])))->assertOk();
    }

    public function test_support_agent_cannot_access_authorizations_module(): void
    {
        $agent = $this->userWithRole('support_agent');

        $this->asUser($agent)->get(route('support.authorizations.index'))->assertForbidden();

        $this->assertSame(1, AuditLog::query()->where('action', 'auth.access.denied')->count());
    }

    public function test_auditor_is_read_only(): void
    {
        $auditor = $this->userWithRole('auditor');

        $this->asUser($auditor)->get(route('support.sessions.index'))->assertOk();

        // لا طلب ولا إنهاء إداري للمدقق
        $this->asUser($auditor)->post(route('support.sessions.store'), [
            'installation_id' => $this->installation->id,
            'agent_id' => $auditor->id,
            'scopes' => ['view_status'],
            'reason' => 'محاولة مدقق لطلب جلسة',
            'duration' => 60,
        ])->assertForbidden();

        $session = SupportSessionFactory::new()->active()->create([
            'installation_id' => $this->installation->id,
        ]);

        $this->asUser($auditor)
            ->post(route('support.sessions.terminate', $session), ['reason' => 'x'])
            ->assertForbidden();

        $this->assertSame(SupportSession::STATUS_ACTIVE, $session->fresh()->status);
        $this->assertSame(0, ConnectorCommand::query()->where('type', 'end_support_session')->count());
    }

    public function test_finance_officer_has_no_support_access(): void
    {
        $finance = $this->userWithRole('finance_officer');

        $this->asUser($finance)->get(route('support.sessions.index'))->assertForbidden();
    }

    // ─── لا جلسة دون موافقة/تفويض ───────────────────────────────────────────

    public function test_no_session_becomes_active_without_approval_or_authorization(): void
    {
        Mail::fake();

        $agent = $this->userWithRole('support_agent', 'agent@test.local');
        $ops = $this->userWithRole('operations_manager', 'ops@test.local');

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'email' => 'contact@customer.example',
        ]);

        // مسار الرابط: requested → awaiting_approval — لا يمكن القفز إلى active
        $this->asUser($ops)->post(route('support.sessions.store'), [
            'installation_id' => $this->installation->id,
            'agent_id' => $agent->id,
            'scopes' => ['view_status'],
            'reason' => 'جلسة تنتظر موافقة العميل عبر الرابط',
            'duration' => 60,
        ]);

        $session = SupportSession::query()->sole();
        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $session->status);

        $this->asUser($agent)->post(route('support.sessions.start', $session))->assertSessionHasErrors();

        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $session->fresh()->status);
    }

    // ─── Audit كامل وغير قابل للتعديل ───────────────────────────────────────

    public function test_support_events_cannot_delete_or_modify_audit(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $event = RecordSupportEventAction::class;

        // أحداث الجلسة تكتب Audit append-only — لا تعديل ولا حذف من أي مسار
        $auditCount = AuditLog::query()->count();

        app($event)($this->installation, (string) $session->id, 'status.viewed', null);

        $this->assertGreaterThan($auditCount, AuditLog::query()->count());

        // محاولة تعديل صف Audit عبر النموذج ترمي استثناء (M1 — Append-only)
        $entry = AuditLog::query()->orderByDesc('id')->first();
        $this->expectException(\RuntimeException::class);
        $entry->action = 'tampered';
        $entry->save();
    }

    public function test_denied_session_transition_attempts_are_audited(): void
    {
        $agent = $this->userWithRole('support_agent', 'agent@test.local');

        $ended = SupportSessionFactory::new()->ended()->create([
            'installation_id' => $this->installation->id,
            'agent_id' => $agent->id,
        ]);

        // «لا يعود أي تبدّل إلى active بعد ended» — المحاولة ترفض وتُسجل (§7)
        $this->asUser($agent)->post(route('support.sessions.start', $ended))->assertSessionHasErrors();

        $this->assertSame(1, AuditLog::query()
            ->where('action', 'support.session.status_rejected')
            ->where('entity_id', (string) $ended->id)->count());
    }
}
