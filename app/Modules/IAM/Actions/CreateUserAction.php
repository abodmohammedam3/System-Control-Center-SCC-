<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\IAM\Services\AccessSyncService;
use Illuminate\Support\Facades\DB;

/**
 * إنشاء مستخدم إداري جديد — يتطلب صلاحية users.create (تُفحص في الوسيط).
 * الأدوار والصلاحيات المعطاة تحقق من وجودها، والعملية تُسجَّل في Audit.
 */
final class CreateUserAction
{
    public function __invoke(User $actor, array $data): User
    {
        // ذرّية: المستخدم وأدواره وتدقيق الإنشاء في معاملة واحدة — لا إنشاء جزئي
        $user = DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'status' => 'active',
                'timezone' => $data['timezone'] ?? null,
            ]);

            app(AccessSyncService::class)->sync(
                $user,
                $data['roles'] ?? [],
                $data['permissions'] ?? [],
            );

            return $user;
        });

        AuditLogger::log('iam.user.created', User::class, (string) $user->id, null, [
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'roles' => app(AccessSyncService::class)->currentRoleNames($user),
            'permissions' => app(AccessSyncService::class)->currentPermissionNames($user),
        ], null, request()?->ip(), request()?->userAgent());

        return $user;
    }
}
