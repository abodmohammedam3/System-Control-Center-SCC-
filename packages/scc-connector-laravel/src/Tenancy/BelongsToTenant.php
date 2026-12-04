<?php

namespace Scc\Connector\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * Trait العزل الإلزامي لكل Model خاص بعميل في التطبيق المستهدف — مواصفات البناء
 * §10، النموذجان معاً:
 *
 * - Shared Database (tenant_id): Global Scope إلزامي (TenantScope) على القراءة
 *   والتحديث والحذف، ومنع الإدخال بدون tenant — أي إنشاء بلا سياق يرفض، وإنشاء
 *   بسياق يملأ tenant_id آلياً، ومحاولة إنشاء سجل يعلن tenant_id لمستأجر آخر ترفض
 *   خادمياً (TenantIsolationViolationException).
 * - Database per Tenant: اسم الاتصال يُشتق من السياق النشط عبر getConnectionName()
 *   — كل استعلام وإنشاء وتحديث وحذف على الـ Model يذهب لاتصال المستأجر المحمول في
 *   السياق (يحلّه TenantConnectionResolver)، فلا يوجد مسار يلمس قاعدة مستأجر آخر.
 *
 * العلاقات على النماذج المحمولة تمر بالنطاق ذاته تلقائياً (hasMany/belongsTo على
 * Model محمول = استعلام مقيد بالمستأجر).
 */
trait BelongsToTenant
{
    /** تفعيل النطاق الإلزامي وحرس الإنشاء عند boot الـ Model. */
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        // منع الإدخال بدون tenant — مواصفات البناء §10: «مع منع الإدخال بدون tenant».
        static::creating(function (Model $model): void {
            $column = $model->getTenantColumnName();

            if (TenantContext::unscoped()) {
                return; // مسار إداري صريح متوثق — مسؤولية التطبيق المضيف ضبط tenant_id بنفسه.
            }

            if (! TenantContext::active()) {
                throw new TenantContextRequiredException(sprintf(
                    'Creating [%s] without tenant context is forbidden — activate TenantContext or use TenantContext::runUnscoped() explicitly.',
                    $model::class,
                ));
            }

            $declared = $model->getAttribute($column);

            if ($declared !== null && $declared !== TenantContext::requireTenantKey()) {
                throw new TenantIsolationViolationException(sprintf(
                    'Refusing to create [%s] for tenant [%s] under context of tenant [%s].',
                    $model::class,
                    (string) $declared,
                    TenantContext::requireTenantKey(),
                ));
            }

            if ($declared === null) {
                $model->setAttribute($column, TenantContext::requireTenantKey());
            }
        });

        // حرس التحديث على مستوى الـ Model — النطاق الإلزامي يغطي التحديث الجماعي
        // (Builder::update)، وهذا الحرس يغلق مسار الحفظ عبر نسخة Model مباشرة:
        // السجل الأصلي يجب أن يكون لمستأجر السياق حصراً، وأي تصريح جديد بمستأجر
        // آخر يرفض — فلا save() لسجل مستأجر آخر حتى بنُت النسخة يدوياً.
        static::updating(function (Model $model): void {
            if (TenantContext::unscoped()) {
                return; // مسار إداري صريح متوثق — مسؤولية التطبيق المضيف.
            }

            if (! TenantContext::active()) {
                throw new TenantContextRequiredException(sprintf(
                    'Updating [%s] without tenant context is forbidden — activate TenantContext or use TenantContext::runUnscoped() explicitly.',
                    $model::class,
                ));
            }

            $column = $model->getTenantColumnName();
            $original = $model->getOriginal($column);
            $declared = $model->getAttribute($column);

            if ($original !== TenantContext::requireTenantKey() || ($declared !== null && $declared !== TenantContext::requireTenantKey())) {
                throw new TenantIsolationViolationException(sprintf(
                    'Refusing to update [%s] — original tenant [%s] / declared tenant [%s] under context of tenant [%s].',
                    $model::class,
                    $original === null ? 'null' : (string) $original,
                    $declared === null ? 'null' : (string) $declared,
                    TenantContext::requireTenantKey(),
                ));
            }
        });
    }

    /**
     * اسم عمود المستأجر — قابل للتعديل في الـ Model المضيف (الافتراضي tenant_id
     * وفق عرف مواصفات البناء §5 installations.tenant_id).
     */
    public function getTenantColumnName(): string
    {
        return 'tenant_id';
    }

    /**
     * اتصال الـ Model — في نموذج قاعدة لكل مستأجر يفرضه السياق النشط (الاسم الذي
     * حلّه Resolver)، وفي النموذج المشترك يبقى اتصال الـ Model الافتراضي.
     */
    public function getConnectionName()
    {
        if (
            TenantContext::active()
            && TenantContext::strategy() === TenantContext::STRATEGY_DATABASE_PER_TENANT
            && TenantContext::connection() !== null
        ) {
            return TenantContext::connection();
        }

        return parent::getConnectionName();
    }
}
