<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Services\AccessSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تحديث مستخدم (الاسم، البريد، المنطقة الزمنية، الأدوار، الصلاحيات).
 * حماية تسليك الصلاحيات الذاتي: لا يجوز للمستخدم تعديل أدواره أو صلاحياته أو حالته بنفسه.
 */
final class UpdateUserAction
{
    public function __invoke(User $actor, User $user, array $data): User
    {
        $accessChanged = array_key_exists('roles', $data) || array_key_exists('permissions', $data);

        if ($actor->id === $user->id && $accessChanged) {
            AuditLogger::log('iam.user.self_escalation_blocked', User::class, (string) $user->id, null, null, [
                'attempted' => array_keys($data),
            ]);

            throw ValidationException::withMessages([
                'roles' => __('iam.users.self_escalation_blocked'),
            ]);
        }

        $sync = app(AccessSyncService::class);

        // القيم القديمة تُلتقط قبل الحفظ (بعد الحفظ يزامن Eloquent الـ original)
        $oldName = $user->name;
        $oldEmail = $user->email;
        $oldRoles = $sync->currentRoleNames($user);
        $oldPermissions = $sync->currentPermissionNames($user);
        $passwordChanged = isset($data['password']) && $data['password'] !== null && $data['password'] !== '';

        DB::transaction(function () use ($user, $data, $oldRoles, $oldPermissions, $accessChanged, $passwordChanged, $sync): void {
            $user->fill([
                'name' => $data['name'] ?? $user->name,
                'email' => isset($data['email']) ? mb_strtolower($data['email']) : $user->email,
                'timezone' => $data['timezone'] ?? $user->timezone,
            ])->save();

            if ($passwordChanged) {
                $user->password = $data['password'];
                $user->save();
            }

            if ($accessChanged) {
                $sync->sync(
                    $user,
                    $data['roles'] ?? $oldRoles,
                    $data['permissions'] ?? $oldPermissions,
                );
            }
        });

        $newRoles = $sync->currentRoleNames($user);
        $newPermissions = $sync->currentPermissionNames($user);

        AuditLogger::log('iam.user.updated', User::class, (string) $user->id, [
            'name' => $oldName,
            'email' => $oldEmail,
            'roles' => $oldRoles,
            'permissions' => $oldPermissions,
        ], [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $newRoles,
            'permissions' => $newPermissions,
            'password_changed' => $passwordChanged,
        ], null, request()?->ip(), request()?->userAgent());

        return $user;
    }
}
