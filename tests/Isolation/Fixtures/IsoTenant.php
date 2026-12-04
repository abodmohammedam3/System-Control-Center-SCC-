<?php

namespace Tests\Isolation\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * سجل المستأجرين لاختبارات العزل — مرجعي غير محمول (الاب في علاقات العزل)،
 * بديل demo_tenants في التطبيق التجريبي (M11 — مواصفات البناء §10).
 */
final class IsoTenant extends Model
{
    protected $table = 'iso_tenants';

    protected $guarded = [];

    /** بنود المستأجر — العلاقة تمر بنطاق النموذج المحمول ذاته (IsoItem). */
    public function items()
    {
        return $this->hasMany(IsoItem::class, 'tenant_id', 'key');
    }
}
