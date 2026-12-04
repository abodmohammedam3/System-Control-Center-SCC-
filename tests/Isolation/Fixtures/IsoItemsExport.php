<?php

namespace Tests\Isolation\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Scc\Connector\Tenancy\TenantAwareExport;

/**
 * تصدير واعٍ بالسياق في اختبارات العزل — يُبنى تحت سياق المستأجر ويصدر بنوده
 * حصراً عبر النطاق الإلزامي والاتصال المشتق من السياق — M11.
 */
final class IsoItemsExport extends TenantAwareExport
{
    protected function query(): Builder
    {
        return IsoItem::query()->orderBy('id');
    }

    protected function header(): array
    {
        return ['id', 'tenant_id', 'name', 'value'];
    }

    protected function mapRow($model): array
    {
        return [$model->id, $model->tenant_id, $model->name, $model->value];
    }
}
