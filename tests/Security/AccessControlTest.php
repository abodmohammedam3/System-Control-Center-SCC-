<?php

namespace Tests\Security;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M1: منع Support من إدارة المستخدمين، Auditor قراءة فقط، Deny by default،
 * منع تسليك الصلاحيات الذاتي، وتسجيل محاولات الرفض في Audit.
 */
final class AccessControlTest extends TestCase
{
    #[Test]
    public function support_agent_cannot_manage_users(): void
    {
        $agent = User::factory()->create();
        $this->giveRole($agent, 'support_agent');

        $this->asUser($agent)->get(route('users.create'))->assertForbidden();
        $this->asUser($agent)->get(route('users.index'))->assertOk(); // users.view مسموح للعرض

        $this->post(route('users.store'), [
            'name' => 'Intruder',
            'email' => 'intruder@scc.local',
            'password' => 'password-123456',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'intruder@scc.local']);

        // محاولة الرفض مسجلة في Audit
        $this->assertGreaterThanOrEqual(2,
            AuditLog::query()->where('action', 'auth.access.denied')->where('actor_id', $agent->id)->count(),
        );
    }

    #[Test]
    public function auditor_is_read_only(): void
    {
        $auditor = User::factory()->create();
        $this->giveRole($auditor, 'auditor');

        // القراءة مسموحة
        $this->asUser($auditor)->get(route('users.index'))->assertOk();
        $this->asUser($auditor)->get(route('roles.index'))->assertOk();
        $this->asUser($auditor)->get(route('audit.index'))->assertOk();
        $this->asUser($auditor)->get(route('audit.export'))->assertOk();

        // أي تعديل مرفوض
        $target = User::factory()->create();

        $this->post(route('users.store'), [
            'name' => 'Another',
            'email' => 'another@scc.local',
            'password' => 'password-123456',
        ])->assertForbidden();

        $this->patch(route('users.status', $target), [
            'status' => 'disabled',
            'reason' => 'test attempt',
        ])->assertForbidden();

        $this->put(route('settings.update'), [
            'settings' => ['heartbeat_interval_sec' => 120],
        ])->assertForbidden();

        $this->asUser($auditor)->get(route('settings.edit'))->assertForbidden();
    }

    #[Test]
    public function user_without_any_role_is_denied_everything_by_default(): void
    {
        $plain = User::factory()->create();

        $this->asUser($plain)->get(route('users.index'))->assertForbidden();
        $this->asUser($plain)->get(route('audit.index'))->assertForbidden();
        $this->asUser($plain)->get(route('settings.edit'))->assertForbidden();
        $this->asUser($plain)->get(route('roles.index'))->assertForbidden();
    }

    #[Test]
    public function platform_admin_is_allowed_everything(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->get(route('users.create'))->assertOk();
        $this->asUser($admin)->get(route('settings.edit'))->assertOk();
        $this->asUser($admin)->get(route('roles.index'))->assertOk();
        $this->asUser($admin)->get(route('audit.index'))->assertOk();
    }

    #[Test]
    public function admin_cannot_escalate_own_permissions(): void
    {
        $admin = $this->confirmedAdmin();

        // تعديل أدواره بنفسه مرفوض
        $this->asUser($admin)->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'roles' => ['support_agent'],
        ])->assertSessionHasErrors('roles');

        $admin->refresh();
        $this->assertTrue($admin->hasRole('platform_admin'));
        $this->assertFalse($admin->hasRole('support_agent'));

        // تعطيل نفسه مرفوض
        $this->asUser($admin)->patch(route('users.status', $admin), [
            'status' => 'disabled',
            'reason' => 'self disable attempt',
        ])->assertSessionHasErrors('status');

        $this->assertSame('active', $admin->fresh()->status);

        $this->assertTrue(
            AuditLog::query()->where('action', 'iam.user.self_escalation_blocked')->exists(),
        );
    }

    #[Test]
    public function support_agent_cannot_reach_idor_user_edit_endpoints(): void
    {
        $agent = User::factory()->create();
        $this->giveRole($agent, 'support_agent');

        $victim = User::factory()->create();

        $this->asUser($agent)->get(route('users.edit', $victim))->assertForbidden();

        $this->asUser($agent)->put(route('users.update', $victim), [
            'name' => 'Hacked',
        ])->assertForbidden();

        $this->assertSame($victim->name, $victim->fresh()->name);
    }

    #[Test]
    public function direct_permission_grant_enables_access_without_role(): void
    {
        $user = User::factory()->create();
        $this->givePermission($user, 'users.view');

        $this->asUser($user)->get(route('users.index'))->assertOk();
        $this->asUser($user)->get(route('users.create'))->assertForbidden();
    }

    #[Test]
    public function audit_denials_are_recorded_without_sensitive_payload(): void
    {
        $plain = User::factory()->create();

        $this->asUser($plain)->get(route('audit.index'));

        $denied = AuditLog::query()->where('action', 'auth.access.denied')->latest('id')->first();

        $this->assertNotNull($denied);
        $this->assertSame('user', $denied->actor_type);
        $this->assertSame($plain->id, $denied->actor_id);
        $this->assertSame(['audit.view'], $denied->context['required_permissions']);
    }
}
