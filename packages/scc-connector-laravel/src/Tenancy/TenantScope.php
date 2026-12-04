<?php

namespace Scc\Connector\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * النطاق الإلزامي للنموذج المشترك — مواصفات البناء §10 (Shared Database tenant_id):
 * «Global Scope إلزامي على كل Model خاص بعميل». يُضاف آلياً عبر BelongsToTenant،
 * ويرفض أي استعلام بلا سياق نشط (TenantContextRequiredException)، ويقيّد كل
 * القراءة والتحديث والحذف بمفتاح المستأجر الحالي — باب الهروب الوحيد
 * TenantContext::runUnscoped() الصريح (مسجل في Log).
 */
final class TenantScope implements Scope
{
    /**
     * تطبيق النطاق على كل استعلام (select/update/delete للـ Builder — الاستعلامات
     * الجماعية كلها تمر هنا، فلا مسار عزل غير مغطى).
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (TenantContext::unscoped()) {
            return; // داخل runUnscoped() الصريح فقط — التسجيل حصل عند الدخول.
        }

        if (! TenantContext::active()) {
            throw new TenantContextRequiredException(sprintf(
                'Query on tenant-owned model [%s] requires an active tenant context (TenantContext::activate()).',
                $model::class,
            ));
        }

        $builder->where(
            $model->getTable().'.'.$model->getTenantColumnName(),
            TenantContext::requireTenantKey(),
        );
    }
}
