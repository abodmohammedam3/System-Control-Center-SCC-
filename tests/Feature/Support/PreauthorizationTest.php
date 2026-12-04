<?php

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Models\SupportAuthorization;
use App\Modules\Support\Models\SupportSession;
use Database\Factories\SupportAuthorizationFactory;
use Tests\TestCase;

/**
 * التفويض المسبق — بنود اختبارات M8: «إلغاء التفويض يمنع الاستخدام»،
 * «لا جلسة دون موافقة/تفويض»، مواصفات البناء §3 (معطّل افتراضياً)، §4.12
 * (بصلاحيات ومدة محددتين، كل استخدام يُسجل). إنشاء وإلغاء بصلاحية خاصة.
 */
final class PreauthorizationTest extends TestCase
{
    private Installation $installation;

    private User $manager;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->manager = $this->userWithRole('operations_manager', 'ops@test.local');
        $this->agent = $this->userWithRole('support_agent', 'agent@test.local');
    }

    // ─── المعطّل افتراضياً (§3) ─────────────────────────────────────────────

    public function test_disabled_by_default_cannot_create_or_use(): void
    {
        $this->assertSame(false, SettingsRepository::get('support_preauthorization_enabled', false));

        // الإنشاء يرفض خادمياً حتى مع الصلاحية
        $this->asUser($this->manager)
            ->post(route('support.authorizations.store'), [
                'installation_id' => $this->installation->id,
                'scopes' => ['view_status'],
                'valid_until' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'customer_ref' => 'customer-ref-1',
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertSame(0, SupportAuthorization::query()->count());

        // الاستخدام يرفض خادمياً — لا جلسة عبر تفويض وهو معطل (لا جلسة دون موافقة/تفويض)
        $authorization = SupportAuthorizationFactory::new()->forInstallation($this->installation)->create();

        $this->asUser($this->manager)
            ->post(route('support.sessions.store'), [
                'installation_id' => $this->installation->id,
                'agent_id' => $this->agent->id,
                'scopes' => ['view_status'],
                'reason' => 'جلسة عبر تفويض معطل يجب أن ترفض',
                'duration' => 60,
                'authorization_id' => (string) $authorization->id,
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_support_agent_cannot_manage_authorizations(): void
    {
        // تعارض مصالح — موظف الدعم لا يمنح لنفسه تفويضاً دائماً (ADR-023)
        $this->asUser($this->agent)->get(route('support.authorizations.index'))
            ->assertForbidden();

        $this->asUser($this->agent)
            ->post(route('support.authorizations.store'), [
                'installation_id' => $this->installation->id,
                'scopes' => ['view_status'],
                'valid_until' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'customer_ref' => 'self-grant',
            ])
            ->assertForbidden();

        $this->assertSame(0, SupportAuthorization::query()->count());
    }

    // ─── المفعّل: الإنشاء والاستخدام ────────────────────────────────────────

    private function enablePreauthorization(User $by): void
    {
        SettingsRepository::set('support_preauthorization_enabled', true, $by);
    }

    public function test_manager_creates_authorization_when_enabled(): void
    {
        $this->enablePreauthorization($this->manager);

        $this->asUser($this->manager)
            ->post(route('support.authorizations.store'), [
                'installation_id' => $this->installation->id,
                'scopes' => ['view_status', 'toggle_maintenance'],
                'valid_until' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'customer_ref' => 'عميل: أحمد — تذكرة #123',
                'notes' => 'تفويض موقعة صيانة',
            ])
            ->assertRedirect();

        $authorization = SupportAuthorization::query()->sole();
        $this->assertSame(['view_status', 'toggle_maintenance'], $authorization->scopes);
        $this->assertSame($this->manager->id, $authorization->created_by);
        $this->assertNull($authorization->revoked_at);

        $this->assertSame(1, AuditLog::query()->where('action', 'support.authorization.created')->count());
    }

    public function test_session_via_valid_preauthorization_is_approved_immediately(): void
    {
        $this->enablePreauthorization($this->manager);

        $authorization = SupportAuthorizationFactory::new()
            ->forInstallation($this->installation)
            ->withScopes(['view_status', 'manage_devices'])
            ->create();

        $this->asUser($this->manager)
            ->post(route('support.sessions.store'), [
                'installation_id' => $this->installation->id,
                'agent_id' => $this->agent->id,
                'scopes' => ['view_status'], // مجموعة جزئية من تفويض التثبيت
                'reason' => 'جلسة تحت تفويض العميل المسبق',
                'duration' => 60,
                'authorization_id' => (string) $authorization->id,
            ])
            ->assertRedirect();

        $session = SupportSession::query()->sole();
        $this->assertSame(SupportSession::STATUS_APPROVED, $session->status);
        $this->assertSame(SupportSession::VIA_PREAUTHORIZATION, $session->approved_via);
        $this->assertSame((string) $authorization->id, (string) $session->support_authorization_id);

        // كل استخدام موثق — Audit للطلب والاعتماد معاً (§4.12)
        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.approved')
            ->where('entity_id', (string) $session->id)->count());
    }

    public function test_scopes_wider_than_authorization_are_rejected(): void
    {
        $this->enablePreauthorization($this->manager);

        $authorization = SupportAuthorizationFactory::new()
            ->forInstallation($this->installation)
            ->withScopes(['view_status'])
            ->create();

        $this->asUser($this->manager)
            ->post(route('support.sessions.store'), [
                'installation_id' => $this->installation->id,
                'agent_id' => $this->agent->id,
                'scopes' => ['view_status', 'manage_devices'], // أوسع من التفويض
                'reason' => 'محاولة توسيع الصلاحيات عبر تفويض أضيق',
                'duration' => 60,
                'authorization_id' => (string) $authorization->id,
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_authorization_for_other_installation_is_rejected(): void
    {
        $this->enablePreauthorization($this->manager);

        $authorization = SupportAuthorizationFactory::new()->create(); // تثبيت آخر

        $this->asUser($this->manager)
            ->post(route('support.sessions.store'), [
                'installation_id' => $this->installation->id,
                'agent_id' => $this->agent->id,
                'scopes' => ['view_status'],
                'reason' => 'استخدام تفويض تثبيت آخر — يرفض',
                'duration' => 60,
                'authorization_id' => (string) $authorization->id,
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_expired_authorization_cannot_be_used(): void
    {
        $this->enablePreauthorization($this->manager);

        $authorization = SupportAuthorizationFactory::new()
            ->forInstallation($this->installation)
            ->expired()
            ->create();

        $this->asUser($this->manager)
            ->post(route('support.sessions.store'), [
                'installation_id' => $this->installation->id,
                'agent_id' => $this->agent->id,
                'scopes' => ['view_status'],
                'reason' => 'استخدام تفويض منتهي — يرفض',
                'duration' => 60,
                'authorization_id' => (string) $authorization->id,
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertSame(0, SupportSession::query()->count());
    }

    // ─── إلغاء التفويض يمنع الاستخدام ───────────────────────────────────────

    public function test_revoked_authorization_blocks_new_sessions(): void
    {
        $this->enablePreauthorization($this->manager);

        $authorization = SupportAuthorizationFactory::new()
            ->forInstallation($this->installation)
            ->withScopes(['view_status'])
            ->create();

        $this->asUser($this->manager)
            ->post(route('support.authorizations.revoke', $authorization), [
                'reason' => 'إلغاء بقرار العميل',
            ])
            ->assertRedirect();

        $authorization->refresh();
        $this->assertNotNull($authorization->revoked_at);
        $this->assertSame($this->manager->id, $authorization->revoked_by);

        $this->assertSame(1, AuditLog::query()->where('action', 'support.authorization.revoked')->count());

        // «إلغاء التفويض يمنع الاستخدام» — جلسة لاحقة ترفض (بنود اختبارات M8)
        $this->asUser($this->manager)
            ->post(route('support.sessions.store'), [
                'installation_id' => $this->installation->id,
                'agent_id' => $this->agent->id,
                'scopes' => ['view_status'],
                'reason' => 'محاولة بعد الإلغاء — يجب أن ترفض',
                'duration' => 60,
                'authorization_id' => (string) $authorization->id,
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_revoked_authorization_cannot_be_revoked_again(): void
    {
        $this->enablePreauthorization($this->manager);

        $authorization = SupportAuthorizationFactory::new()
            ->forInstallation($this->installation)
            ->revoked()
            ->create();

        $this->asUser($this->manager)
            ->post(route('support.authorizations.revoke', $authorization), ['reason' => 'مرة أخرى'])
            ->assertSessionHasErrors('authorization');
    }

    public function test_valid_until_past_is_rejected(): void
    {
        $this->enablePreauthorization($this->manager);

        $this->asUser($this->manager)
            ->post(route('support.authorizations.store'), [
                'installation_id' => $this->installation->id,
                'scopes' => ['view_status'],
                'valid_until' => now()->subDay()->format('Y-m-d\TH:i'),
                'customer_ref' => 'ref',
            ])
            ->assertSessionHasErrors('valid_until');
    }

    public function test_scopes_outside_closed_list_are_rejected_on_authorization(): void
    {
        $this->enablePreauthorization($this->manager);

        $this->asUser($this->manager)
            ->post(route('support.authorizations.store'), [
                'installation_id' => $this->installation->id,
                'scopes' => ['admin_all'],
                'valid_until' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'customer_ref' => 'ref',
            ])
            ->assertSessionHasErrors();

        $this->assertSame(0, SupportAuthorization::query()->count());
    }
}
