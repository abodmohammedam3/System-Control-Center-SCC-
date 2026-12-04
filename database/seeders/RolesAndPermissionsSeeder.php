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
        // صلاحيات M2 — العملاء
        ['name' => 'customers.view', 'title' => 'عرض العملاء', 'module' => 'customers'],
        ['name' => 'customers.create', 'title' => 'إنشاء عميل', 'module' => 'customers'],
        ['name' => 'customers.update', 'title' => 'تعديل عميل وجهات اتصاله', 'module' => 'customers'],
        ['name' => 'customers.archive', 'title' => 'تغيير حالة العميل (تعطيل/أرشفة)', 'module' => 'customers'],
        // صلاحيات M2 — المنتجات والمكونات والميزات
        ['name' => 'products.view', 'title' => 'عرض المنتجات', 'module' => 'products'],
        ['name' => 'products.create', 'title' => 'إنشاء منتج', 'module' => 'products'],
        ['name' => 'products.update', 'title' => 'تعديل منتج', 'module' => 'products'],
        ['name' => 'products.archive', 'title' => 'تغيير حالة المنتج (تفعيل/إعداد تقاعد)', 'module' => 'products'],
        ['name' => 'components.view', 'title' => 'عرض مكونات المنتجات', 'module' => 'products'],
        ['name' => 'components.create', 'title' => 'إضافة مكون لمنتج', 'module' => 'products'],
        ['name' => 'components.update', 'title' => 'تعديل مكون منتج', 'module' => 'products'],
        ['name' => 'components.archive', 'title' => 'تغيير حالة مكون المنتج', 'module' => 'products'],
        ['name' => 'features.view', 'title' => 'عرض ميزات المنتجات', 'module' => 'products'],
        ['name' => 'features.create', 'title' => 'إضافة ميزة لمنتج', 'module' => 'products'],
        ['name' => 'features.update', 'title' => 'تعديل ميزة منتج', 'module' => 'products'],
        // صلاحيات M3 — التثبيتات
        ['name' => 'installations.view', 'title' => 'عرض التثبيتات', 'module' => 'installations'],
        ['name' => 'installations.create', 'title' => 'إنشاء تثبيت', 'module' => 'installations'],
        ['name' => 'installations.update', 'title' => 'تعديل تثبيت', 'module' => 'installations'],
        ['name' => 'installations.archive', 'title' => 'تغيير حالة التثبيت (تفعيل/تعليق/صيانة/أرشفة)', 'module' => 'installations'],
        // صلاحيات M3 — الاعتمادات
        ['name' => 'credentials.view', 'title' => 'عرض اعتمادات التثبيتات', 'module' => 'installations'],
        ['name' => 'credentials.create', 'title' => 'إنشاء/تدوير اعتماد تثبيت', 'module' => 'installations'],
        ['name' => 'credentials.revoke', 'title' => 'إلغاء اعتماد تثبيت', 'module' => 'installations'],
        // صلاحيات M3 — عمليات النشر
        ['name' => 'deployments.view', 'title' => 'عرض عمليات النشر', 'module' => 'installations'],
        ['name' => 'deployments.create', 'title' => 'إضافة نشر لتثبيت', 'module' => 'installations'],
        ['name' => 'deployments.update', 'title' => 'تعديل نشر', 'module' => 'installations'],
        ['name' => 'deployments.archive', 'title' => 'تغيير حالة النشر', 'module' => 'installations'],
        // صلاحيات M4 — التراخيص (خطة التنفيذ §M4، مواصفات البناء §9.2: licenses.issue)
        ['name' => 'licenses.view', 'title' => 'عرض التراخيص', 'module' => 'licensing'],
        ['name' => 'licenses.issue', 'title' => 'إصدار/تفعيل ترخيص', 'module' => 'licensing'],
        ['name' => 'licenses.manage', 'title' => 'تجديد/تمديد/تعليق/استئناف/إبطال ترخيص', 'module' => 'licensing'],
        // صلاحيات M4 — الاشتراكات
        ['name' => 'subscriptions.view', 'title' => 'عرض الاشتراكات', 'module' => 'subscriptions'],
        ['name' => 'subscriptions.manage', 'title' => 'إنشاء/تجديد/إلغاء اشتراك', 'module' => 'subscriptions'],
        // صلاحيات M4 — تجاوزات ميزات التثبيت (FR-FEAT-002)
        ['name' => 'installations.features', 'title' => 'تجاوز ميزات التثبيت (تفعيل/تعطيل/مسح)', 'module' => 'installations'],
        // صلاحيات M5 — خطط الخدمة والأسعار (خطة التنفيذ §4.6)
        ['name' => 'billing.plans.view', 'title' => 'عرض خطط الخدمة والأسعار', 'module' => 'billing'],
        ['name' => 'billing.plans.create', 'title' => 'إنشاء خطة خدمة', 'module' => 'billing'],
        ['name' => 'billing.plans.update', 'title' => 'تعديل خطة خدمة', 'module' => 'billing'],
        ['name' => 'billing.plans.archive', 'title' => 'تغيير حالة خطة الخدمة (تفعيل/تقاعد)', 'module' => 'billing'],
        // صلاحيات M5 — الفواتير
        ['name' => 'billing.invoices.view', 'title' => 'عرض الفواتير', 'module' => 'billing'],
        ['name' => 'billing.invoices.create', 'title' => 'إنشاء فاتورة ببنودها', 'module' => 'billing'],
        ['name' => 'billing.invoices.update', 'title' => 'تعديل فاتورة مسودة', 'module' => 'billing'],
        ['name' => 'billing.invoices.issue', 'title' => 'صرف فاتورة', 'module' => 'billing'],
        ['name' => 'billing.invoices.void', 'title' => 'إلغاء فاتورة بضوابط', 'module' => 'billing'],
        // صلاحيات M5 — المدفوعات والتوزيع
        ['name' => 'billing.payments.view', 'title' => 'عرض المدفوعات وتوزيعها', 'module' => 'billing'],
        ['name' => 'billing.payments.record', 'title' => 'تسجيل دفعة', 'module' => 'billing'],
        ['name' => 'billing.payments.confirm', 'title' => 'تأكيد/رفض دفعة', 'module' => 'billing'],
        ['name' => 'billing.payments.allocate', 'title' => 'توزيع دفعة على الفواتير', 'module' => 'billing'],
        ['name' => 'billing.payments.reverse', 'title' => 'عكس دفعة مؤكدة موثقاً', 'module' => 'billing'],
        // صلاحيات M5 — التقارير المالية
        ['name' => 'billing.reports.view', 'title' => 'عرض تقارير التحصيل والإيرادات', 'module' => 'billing'],
        // صلاحيات M6 — المراقبة والأوامر (خطة التنفيذ §8-M6)
        ['name' => 'monitoring.view', 'title' => 'عرض حالة الاتصال وسجل Heartbeats والتنبيهات', 'module' => 'monitoring'],
        ['name' => 'commands.view', 'title' => 'عرض أوامر Connector وسجلها', 'module' => 'connector'],
        ['name' => 'commands.create', 'title' => 'طلب أمر Connector من القائمة البيضاء', 'module' => 'connector'],
        // صلاحيات M7 — الأجهزة (خطة التنفيذ §4.11/§8-M7، مواصفات البناء §9.2: devices.block)
        ['name' => 'devices.view', 'title' => 'عرض الأجهزة وسجل عملياتها', 'module' => 'devices'],
        ['name' => 'devices.unregister', 'title' => 'إلغاء تسجيل جهاز من جهة النظام', 'module' => 'devices'],
        ['name' => 'devices.block', 'title' => 'حظر جهاز بسبب إلزامي', 'module' => 'devices'],
        ['name' => 'devices.unblock', 'title' => 'فك حظر جهاز (صلاحية خاصة §6.3)', 'module' => 'devices'],
        // صلاحيات M8 — الدعم الفني عن بُعد (خطة التنفيذ §4.12/§8-M8، مواصفات البناء §9.2)
        ['name' => 'support.view', 'title' => 'عرض جلسات الدعم والتفويضات وسجل الأحداث', 'module' => 'support'],
        ['name' => 'support.request', 'title' => 'طلب جلسة دعم وبدؤها وإنهاؤها وإلغاؤها', 'module' => 'support'],
        ['name' => 'support.terminate', 'title' => 'الإنهاء اليدوي الإداري لجلسة دعم نشطة', 'module' => 'support'],
        ['name' => 'support.authorizations.manage', 'title' => 'إنشاء وإلغاء التفويضات المسبقة', 'module' => 'support'],
        // صلاحيات M9 — الإصدارات (خطة التنفيذ §4.13/§8-M9، مواصفات البناء §9.2)
        ['name' => 'releases.view', 'title' => 'عرض الإصدارات ولوحة توزيع التحديثات وتقارير التنفيذ', 'module' => 'releases'],
        ['name' => 'releases.create', 'title' => 'تسجيل إصدار جديد لمكون منتج', 'module' => 'releases'],
        ['name' => 'releases.update', 'title' => 'تعديل إصدار ونشره وسحبه', 'module' => 'releases'],
        ['name' => 'updates.request', 'title' => 'طلب موافقة العميل على تحديث وإلغاء الطلب', 'module' => 'releases'],
        // صلاحيات M10 — مركز التنبيهات (خطة التنفيذ §8-M10، مواصفات البناء §Monitoring)
        ['name' => 'monitoring.acknowledge', 'title' => 'الإقرار بالتنبيهات واعتبارها معالجة', 'module' => 'monitoring'],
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
            'description' => 'العملاء والمنتجات والتثبيتات والتراخيص والمراقبة والأجهزة والإصدارات — دون إدارة المستخدمين والإعدادات الحرجة. قراءة مالية فقط.',
            'permissions' => ['users.view', 'roles.view', 'audit.view',
                'customers.view', 'customers.create', 'customers.update', 'customers.archive',
                'products.view', 'products.create', 'products.update', 'products.archive',
                'components.view', 'components.create', 'components.update', 'components.archive',
                'features.view', 'features.create', 'features.update',
                'installations.view', 'installations.create', 'installations.update', 'installations.archive',
                'credentials.view', 'credentials.create', 'credentials.revoke',
                'deployments.view', 'deployments.create', 'deployments.update', 'deployments.archive',
                'licenses.view', 'licenses.issue', 'licenses.manage',
                'subscriptions.view', 'subscriptions.manage',
                'installations.features',
                // قراءة مالية فقط وفق §9.2 — الإدارة للمسؤول المالي (ADR-020)
                'billing.plans.view', 'billing.invoices.view', 'billing.payments.view', 'billing.reports.view',
                // M6: المراقبة والأوامر — مدير العمليات يشغّل قناة الأوامر (§9.2)
                'monitoring.view', 'commands.view', 'commands.create',
                // M7: الأجهزة — مدير العمليات يتولى تسجيل/إلغاء/حظر/فك حظر الأجهزة (§9.2)
                'devices.view', 'devices.unregister', 'devices.block', 'devices.unblock',
                // M8: الدعم الفني — الطلب والبدء والإنهاء اليدوي وإدارة التفويضات المسبقة (§9.2)
                'support.view', 'support.request', 'support.terminate', 'support.authorizations.manage',
                // M9: الإصدارات والتحديثات — تسجيل ونشر وسحب الإصدارات وطلب موافقات العملاء (§9.2)
                'releases.view', 'releases.create', 'releases.update', 'updates.request',
                // M10: الإقرار بالتنبيهات التشغيلية — مدير العمليات يعالج الانقطاعات وقرب الانتهاء
                'monitoring.acknowledge',
            ],
        ],
        'support_agent' => [
            'title' => 'موظف الدعم',
            'description' => 'عرض الأنظمة والحالات، وطلب جلسات الدعم، وتنفيذ ما تسمح به Scopes الجلسة فقط.',
            'permissions' => ['users.view', 'roles.view', 'audit.view',
                'customers.view', 'products.view', 'components.view', 'features.view',
                'installations.view', 'credentials.view', 'deployments.view',
                'licenses.view', 'subscriptions.view',
                // M6: الدعم يعرض حالات الاتصال (§9.2: عرض الأنظمة والحالات)
                'monitoring.view', 'commands.view',
                // M7: الدعم يعرض الأجهزة دون أي إدارة (§9.2)
                'devices.view',
                // M8: الدعم يطلب جلسات الدعم ويبدأها ويحدثها وفق Scopes الجلسة فقط (§9.2)
                'support.view', 'support.request',
                // M9: الدعم يعرض الإصدارات وحالات التحديثات دون إدارة (§9.2: عرض الأنظمة والحالات)
                'releases.view',
            ],
        ],
        'finance_officer' => [
            'title' => 'مسؤول مالي',
            'description' => 'الاشتراكات والفواتير والمدفوعات والتقارير المالية، وعرض التراخيص.',
            'permissions' => ['audit.view', 'customers.view', 'installations.view',
                'licenses.view', 'subscriptions.view', 'subscriptions.manage',
                'billing.plans.view', 'billing.plans.create', 'billing.plans.update', 'billing.plans.archive',
                'billing.invoices.view', 'billing.invoices.create', 'billing.invoices.update',
                'billing.invoices.issue', 'billing.invoices.void',
                'billing.payments.view', 'billing.payments.record', 'billing.payments.confirm',
                'billing.payments.allocate', 'billing.payments.reverse',
                'billing.reports.view',
            ],
        ],
        'auditor' => [
            'title' => 'مدقق',
            'description' => 'قراءة فقط لكل شيء بما فيه سجل التدقيق، دون أي تعديل.',
            'permissions' => ['users.view', 'roles.view', 'audit.view', 'audit.export',
                'customers.view', 'products.view', 'components.view', 'features.view',
                'installations.view', 'credentials.view', 'deployments.view',
                'licenses.view', 'subscriptions.view',
                'billing.plans.view', 'billing.invoices.view', 'billing.payments.view', 'billing.reports.view',
                // M6: قراءة المراقبة والأوامر دون إنشاء
                'monitoring.view', 'commands.view',
                // M7: قراءة الأجهزة فقط
                'devices.view',
                // M8: قراءة جلسات الدعم وسجلها فقط
                'support.view',
                // M9: قراءة الإصدارات ولوحة التحديثات والتقارير فقط
                'releases.view',
            ],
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
