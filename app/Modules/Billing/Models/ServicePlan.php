<?php

namespace App\Modules\Billing\Models;

use App\Modules\Products\Models\Product;
use Database\Factories\Billing\ServicePlanFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * خطة الخدمة والسعر — تسعير المنتجات والخدمات (خطة التنفيذ §4.6-1).
 * آلة الحالة مثل المنتجات (SCC-ADR-016): draft → active → retired (نهائي).
 * السعر لقطة عند إنشاء بند الفاتورة — تعديل السعر لا يمس البنود الصادرة.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $product_id
 * @property string|null $description
 * @property string $unit_price
 * @property string $currency
 * @property string $billing_period
 * @property string $status
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class ServicePlan extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['draft', 'active', 'retired'];

    /**
     * الانتقالات المسجلة — أي انتقال آخر يرفض ويُسجل (خطة التنفيذ §7).
     */
    public const TRANSITIONS = [
        'draft' => ['active', 'retired'],
        'active' => ['retired'],
        'retired' => [],
    ];

    public const BILLING_PERIODS = ['one_time', 'monthly', 'quarterly', 'semiannual', 'annual'];

    protected $fillable = [
        'code',
        'name',
        'product_id',
        'description',
        'unit_price',
        'currency',
        'billing_period',
        'notes',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    protected static function newFactory(): Factory
    {
        return ServicePlanFactory::new();
    }
}
