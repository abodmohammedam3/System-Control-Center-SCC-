<?php

namespace App\Modules\IAM\Services;

use App\Models\User;
use App\Modules\IAM\Models\Permission;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * مسجّل الصلاحيات المركزي (Deny by default):
 * - Platform Admin يتجاوز كل الفحوص (Gate::before → true).
 * - أي ability مطابق لاسم صلاحية في جدول permissions يُقيَّم على:
 *       true  إن كان للمستخدم الصلاحية (عبر دور أو مباشرة)
 *       false إن لم تكن لديه (إنكار صريح — يمنع التسويغ عبر أي قاعدة أخرى)
 *   null  لما كان الاسم ليس صلاحية مسجلة (يسقط الفحص إلى Gates/Policies الأخرى).
 * - أسماء الصلاحيات تُقرأ من قاعدة البيانات بشكل متأخر (Lazy) مع Cache قصير.
 */
final class PermissionRegistrar
{
    public const CACHE_KEY = 'iam.permission.names';

    public const ADMIN_ROLE = 'platform_admin';

    public static function register(): void
    {
        Gate::before(function (User $user, string $ability) {
            if ($user->hasRole(self::ADMIN_ROLE)) {
                return true;
            }

            if (in_array($ability, self::permissionNames(), true)) {
                return $user->hasPermission($ability) ? true : false;
            }

            return null;
        });
    }

    /** @return list<string> */
    public static function permissionNames(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addSeconds(60), function (): array {
            if (! Schema::hasTable('permissions')) {
                return [];
            }

            return Permission::query()->pluck('name')->all();
        });
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
