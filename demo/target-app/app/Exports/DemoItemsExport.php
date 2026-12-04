<?php

namespace App\Exports;

use App\Models\DemoItem;
use Illuminate\Database\Eloquent\Builder;
use Scc\Connector\Tenancy\TenantAwareExport;

/**
 * تصدير تجريبي واعٍ بالسياق — خطة التنفيذ §8-M11: «Jobs وExports واعية بالسياق».
 * يُبنى تحت سياق المستأجر ويشغّل الاستعلام على اتصاله ونطاقه حصراً — التصدير بلا
 * سياق يرفض عند البناء، والاستعلام عبر Model محمول يمنع وصول بيانات مستأجر آخر
 * إلى ملف CSV إطلاقاً.
 */
final class DemoItemsExport extends TenantAwareExport
{
    protected function query(): Builder
    {
        return DemoItem::query()->orderBy('id');
    }

    /** ترويسة أعمدة CSV — أسماء أعمدة بيانات تجريبية فقط بلا أسرار. */
    protected function header(): array
    {
        return ['id', 'tenant_id', 'name', 'value'];
    }

    protected function mapRow($model): array
    {
        return [
            $model->id,
            $model->tenant_id,
            $model->name,
            $model->value,
        ];
    }
}
