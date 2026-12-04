<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * عدّاد ترقيم الفواتير السنوي — رقم الفاتورة فريد ضمن نطاقه (خطة التنفيذ §4.6-2).
 * الترقيم عبر InvoiceNumberService داخل معاملة مع lockForUpdate؛ القيد الفريد
 * على (scope, year) ضمان السلامة النهائية.
 *
 * @property int $id
 * @property string $scope
 * @property int $year
 * @property int $next_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class InvoiceSequence extends Model
{
    protected $fillable = [
        'scope',
        'year',
        'next_number',
    ];
}
