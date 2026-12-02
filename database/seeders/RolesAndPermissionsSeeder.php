<?php

namespace Database\Seeders;

use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Services\PermissionRegistrar;
use Illuminate\Database\Seeder;

/**
 * بذر الأدوار الخمسة وصلاحيات `module.action` وفق مصفوفة الخطة §4.1.
 * الإضافة لاحقاً (M2+) تتم عبر إضافة صلاحيات جديدة هنا دون تعديل البنية.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, title: string, module: string}>
     */
    private array $permissions = [
        ['name' => 'users.view', 'title' => 'عرض المستخدمين', 'module' => 'users'],
        ['name' => 'users.create', 'title' => 'إنشاء مستخدم', 'module' => 'users'],
        ['name' => 'users.update', 'title' => 'تعديل مستخدم', 'module' => 'users'],
        ['name' => 'users.disable', 'title' => 'تفعيل/تعطيل مستخدم', 'module' => 'users'],
        ['name' => 'roles.view', 'title' => 'عرض الأدوار والصلاحيات', 'module' => 'roles'],
        ['name' => 'audit.view', 'title' => 'عرض سجل التدقيق', 'module' => 'audit'],
        ['name' => 'audit.export', 'title' => 'تصدير سجل التدقيق', 'module' => 'audit'],
        ['name' => 'settings.view', 'title' => 'عرض إعدادات النظام', 'module' => 'settings'],
        ['name' => 'settings.manage', 'title' => 'تعديل إعدادات النظام', 'module' => 'settings'],
    ];

    /**
     * @var array<string, array{title: string, description: string, permissions: list<string>}>
     */
    private array $roles = [
        'platform_admin' => [
            'title' => 'مدير المنصة',
            'description' => 'كل الصلاحيات، ويشمل إدارة المستخدمين والإعدادات.',
            'permissions' => ['*'],
        ],
        'operations_manager' => [
            'title' => 'مدير العمليات',
            'description' => 'العملاء والمنتجات والتثبيتات والتراخيص والمراقبة والأجهزة والإصدارات — دون إدارة المستخدمين والإعدادات الحرجة.',
            'permissions' => ['users.view', 'roles.view', 'audit.view'],
        ],
        'support_agent' => [
            'title' => 'موظف الدعم',
            'description' => 'عرض الأنظمة والحالات، وطلب جلسات الدعم، وتنفيذ ما تسمح به Scopes الجلسة فقط.',
            'permissions' => ['users.view', 'roles.view', 'audit.view'],
        ],
        'finance_officer' => [
            'title' => 'مسؤول مالي',
            'description' => 'الاشتراكات والفواتير والمدفوعات والتقارير المالية.',
            'permissions' => ['audit.view'],
        ],
        'auditor' => [
            'title' => 'مدقق',
            'description' => 'قراءة فقط لكل شيء بما فيه سجل التدقيق، دون أي تعديل.',
            'permissions' => ['users.view', 'roles.view', 'audit.view', 'audit.export'],
        ],
    ];

    public function run(): void
    {
        foreach ($this->permissions as $permission) {
            Permission::query()->updateOrCreate(
                ['name' => $permission['name']],
                ['title' => $permission['title'], 'module' => $permission['module']],
            );
        }

        $allPermissionIds = Permission::query()->pluck('id', 'name');

        foreach ($this->roles as $name => $definition) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                ['title' => $definition['title'], 'description' => $definition['description']],
            );

            $permissionIds = $definition['permissions'] === ['*']
                ? $allPermissionIds->values()
                : collect($definition['permissions'])->map(fn (string $permissionName) => $allPermissionIds[$permissionName] ?? null)->filter()->values();

            $role->permissions()->sync($permissionIds);
        }

        PermissionRegistrar::flush();
    }
}
