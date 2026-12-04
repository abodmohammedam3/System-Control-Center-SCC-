<?php

namespace Tests\Isolation\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Scc\Connector\Tenancy\BelongsToTenant;

/**
 * النموذج المحمول المرجعي لاختبارات العزل — يحمل BelongsToTenant (Global Scope
 * إلزامي على tenant_id + منع الإدخال بدون سياق + اتصال مشتق من السياق في نموذج
 * قاعدة لكل مستأجر) — M11.
 */
final class IsoItem extends Model
{
    use BelongsToTenant;

    protected $table = 'iso_items';

    protected $guarded = [];

    public function tenant()
    {
        return $this->belongsTo(IsoTenant::class, 'tenant_id', 'key');
    }
}
