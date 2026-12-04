<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Scc\Connector\Tenancy\BelongsToTenant;

/**
 * أرشيف البنود — هدف Job التجريبي (ArchiveDemoItems): كتابة خلفية واعية بالسياق
 * تُحمَل لقطة المستأجر في الحمولة ذاتها (TenantAwareJob) فتكتب في أرشيف مستأجرها
 * حصراً عبر النطاق الإلزامي والاتصال المشتق من السياق.
 */
final class DemoItemArchive extends Model
{
    use BelongsToTenant;

    protected $fillable = ['item_name', 'item_value'];
}
