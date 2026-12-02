<?php

namespace App\Modules\IAM\Services;

use App\Models\User;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use Illuminate\Validation\ValidationException;

/**
 * مزامنة أدوار وصلاحيات مستخدم بأسماء مُتحقّق من وجودها.
 */
final class AccessSyncService
{
    /**
     * @param  list<string>  $roleNames
     * @param  list<string>  $permissionNames
     */
    public function sync(User $user, array $roleNames = [], array $permissionNames = []): void
    {
        $roleNames = array_values(array_unique($roleNames));
        $permissionNames = array_values(array_unique($permissionNames));

        if ($roleNames !== [] && Role::query()->whereIn('name', $roleNames)->count() !== count($roleNames)) {
            throw ValidationException::withMessages([
                'roles' => __('iam.users.invalid_roles'),
            ]);
        }

        if ($permissionNames !== [] && Permission::query()->whereIn('name', $permissionNames)->count() !== count($permissionNames)) {
            throw ValidationException::withMessages([
                'permissions' => __('iam.users.invalid_permissions'),
            ]);
        }

        $roleIds = $roleNames !== []
            ? Role::query()->whereIn('name', $roleNames)->pluck('id')->all()
            : [];
        $permissionIds = $permissionNames !== []
            ? Permission::query()->whereIn('name', $permissionNames)->pluck('id')->all()
            : [];

        $user->roles()->sync($roleIds);
        $user->permissions()->sync($permissionIds);
    }

    /** @return list<string> */
    public function currentRoleNames(User $user): array
    {
        return $user->roles()->pluck('name')->all();
    }

    /** @return list<string> */
    public function currentPermissionNames(User $user): array
    {
        return $user->permissions()->pluck('name')->all();
    }
}
