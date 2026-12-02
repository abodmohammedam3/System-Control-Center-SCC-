<?php

namespace Tests\Feature\IAM;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M1: إدارة المستخدمين — إنشاء وتعديل وتعطيل بلا حذف، مع تدقيق كامل.
 */
final class UserManagementTest extends TestCase
{
    #[Test]
    public function admin_can_create_user_with_roles(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('users.store'), [
            'name' => 'عميل تجريبي',
            'email' => 'new-user@scc.local',
            'password' => 'strong-password-1',
            'roles' => ['support_agent'],
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'new-user@scc.local')->first();
        $this->assertNotNull($user);
        $this->assertSame('active', $user->status);
        $this->assertTrue($user->hasRole('support_agent'));

        $audit = AuditLog::query()->where('action', 'iam.user.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertContains('support_agent', $audit->new_values['roles']);
        $this->assertStringNotContainsString('strong-password-1', json_encode($audit->new_values, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function duplicate_email_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();
        $existing = User::factory()->create();

        $this->asUser($admin)->post(route('users.store'), [
            'name' => 'Dup',
            'email' => $existing->email,
            'password' => 'strong-password-1',
        ])->assertSessionHasErrors('email');
    }

    #[Test]
    public function unknown_role_name_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('users.store'), [
            'name' => 'Bad Role',
            'email' => 'badrole@scc.local',
            'password' => 'strong-password-1',
            'roles' => ['super_hacker_role'],
        ])->assertSessionHasErrors('roles');

        $this->assertDatabaseMissing('users', ['email' => 'badrole@scc.local']);
    }

    #[Test]
    public function admin_can_update_user_and_audit_records_old_and_new(): void
    {
        $admin = $this->confirmedAdmin();
        $target = User::factory()->create(['name' => 'الاسم القديم']);
        $this->giveRole($target, 'support_agent');

        $this->asUser($admin)->put(route('users.update', $target), [
            'name' => 'الاسم الجديد',
            'roles' => ['operations_manager'],
        ])->assertRedirect(route('users.index'));

        $this->assertSame('الاسم الجديد', $target->fresh()->name);
        $this->assertTrue($target->fresh()->hasRole('operations_manager'));

        $audit = AuditLog::query()->where('action', 'iam.user.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('الاسم القديم', $audit->old_values['name']);
        $this->assertSame('الاسم الجديد', $audit->new_values['name']);
        $this->assertContains('support_agent', $audit->old_values['roles']);
        $this->assertContains('operations_manager', $audit->new_values['roles']);
    }

    #[Test]
    public function user_cannot_be_deleted_only_disabled(): void
    {
        $admin = $this->confirmedAdmin();
        $target = User::factory()->create();

        $this->asUser($admin)->patch(route('users.status', $target), [
            'status' => 'disabled',
            'reason' => 'انتهاء عقد الموظف',
        ])->assertRedirect(route('users.index'));

        $target->refresh();
        $this->assertSame('disabled', $target->status);

        // ما زال السجل موجوداً — لا حذف فعلي
        $this->assertDatabaseHas('users', ['id' => $target->id]);

        $audit = AuditLog::query()->where('action', 'iam.user.status_changed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->old_values['status']);
        $this->assertSame('disabled', $audit->new_values['status']);
        $this->assertSame('انتهاء عقد الموظف', $audit->context['reason']);
    }

    #[Test]
    public function status_change_requires_reason(): void
    {
        $admin = $this->confirmedAdmin();
        $target = User::factory()->create();

        $this->asUser($admin)->patch(route('users.status', $target), [
            'status' => 'disabled',
        ])->assertSessionHasErrors('reason');
    }

    #[Test]
    public function short_password_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('users.store'), [
            'name' => 'Short',
            'email' => 'shortpw@scc.local',
            'password' => 'short',
        ])->assertSessionHasErrors('password');
    }
}
