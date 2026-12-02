<?php

namespace Tests;

use App\Models\User;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    /**
     * مصادقة مستخدم بجلسة 2FA مكتملة (يتجاوز وسيط iam.session).
     */
    protected function asUser(User $user): static
    {
        return $this->actingAs($user)->withSession(['iam.2fa.confirmed_at' => now()->toIso8601String()]);
    }

    /**
     * مدير منصة مفعّل فيه 2FA (للتنقل الطبيعي عبر وسيط iam.session).
     */
    protected function confirmedAdmin(string $email = 'admin@test.local'): User
    {
        $admin = $this->platformAdmin($email);

        $admin->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_enabled_at' => now(),
        ])->save();

        return $admin;
    }

    protected function giveRole(User $user, string ...$roleNames): User
    {
        $roles = Role::query()->whereIn('name', $roleNames)->pluck('id');
        $user->roles()->sync($roles);
        $user->refresh();

        return $user;
    }

    protected function givePermission(User $user, string ...$permissionNames): User
    {
        $permissions = Permission::query()->whereIn('name', $permissionNames)->pluck('id');
        $user->permissions()->sync($permissions);
        $user->refresh();

        return $user;
    }

    protected function platformAdmin(string $email = 'admin@test.local'): User
    {
        return $this->giveRole(User::factory()->withPassword('secret-password-1')->create([
            'email' => $email,
        ]), 'platform_admin');
    }

    /**
     * مستخدم نشط بلا أي أدوار أو صلاحيات (للتحقق من Deny by default).
     */
    protected function plainUser(string $email = 'plain@test.local'): User
    {
        return User::factory()->withPassword('secret-password-1')->create([
            'email' => $email,
        ]);
    }

    /**
     * مستخدم بدور محدد من الأدوار المبذورة.
     */
    protected function userWithRole(string $roleName, string $email = 'role@test.local'): User
    {
        return $this->giveRole(User::factory()->withPassword('secret-password-1')->create([
            'email' => $email,
        ]), $roleName);
    }
}
