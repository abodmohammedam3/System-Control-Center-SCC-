<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Scc\Connector\Tenancy\BelongsToTenant;

/**
 * بيانات عميل تجريبية — النموذج المحمول المرجعي في Demo App (مواصفات البناء §10):
 * Global Scope إلزامي على tenant_id، ومنع الإدخال بدون سياق، وفي نموذج قاعدة لكل
 * مستأجر يذهب كل استعلام لاتصال المستأجر من السياق آلياً (BelongsToTenant).
 */
final class DemoItem extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'value'];

    public function tenant()
    {
        return $this->belongsTo(DemoTenant::class, 'tenant_id', 'key');
    }
}
