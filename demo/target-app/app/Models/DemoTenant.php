<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * سجل المستأجرين التجريبي — سجل مرجعي غير محمول (الجدول الاب في علاقات العزل)،
 * يملأه scc:tenancy:setup بمستأجرين (alpha/beta) لإثبات العزل بينهما. النماذج
 * المحمولة (DemoItem/DemoItemArchive) تشير إليه عبر tenant_id = demo_tenants.key.
 */
final class DemoTenant extends Model
{
    protected $fillable = ['key', 'name'];

    /** بنود المستأجر — العلاقة على Model محمول تمر بالنطاق الإلزامي ذاته. */
    public function items()
    {
        return $this->hasMany(DemoItem::class, 'tenant_id', 'key');
    }
}
