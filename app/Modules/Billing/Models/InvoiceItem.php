<?php

namespace App\Modules\Billing\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * بند الفاتورة — لقطة سعرية خادمية (خطة التنفيذ §4.6):
 * line_total = round_half_up(quantity × unit_price, 2) − discount + tax
 * تُحسب في الخدمة فقط ولا يُقبل من العميل؛ لقطة سعر الخطة تُحفظ عند الإنشاء.
 *
 * @property string $id
 * @property string $invoice_id
 * @property string|null $service_plan_id
 * @property string $description
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount
 * @property string $tax_rate
 * @property string $line_total
 * @property int $sort_order
 */
class InvoiceItem extends Model
{
    use HasUlids;

    protected $fillable = [
        'invoice_id',
        'service_plan_id',
        'description',
        'quantity',
        'unit_price',
        'discount',
        'tax_rate',
        'line_total',
        'sort_order',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<ServicePlan, $this>
     */
    public function servicePlan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class);
    }
}
