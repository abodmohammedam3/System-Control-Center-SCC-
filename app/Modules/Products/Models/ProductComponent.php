<?php

namespace App\Modules\Products\Models;

use Database\Factories\ProductComponentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * مكون المنتج — الأنواع الستة المبدئية (خطة التنفيذ §4.3).
 *
 * @property string $id
 * @property string $product_id
 * @property string $name
 * @property string $type
 * @property bool $is_required
 * @property string|null $current_version
 * @property string $status
 */
class ProductComponent extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    /** أنواع المكونات الأولية — خطة التنفيذ §4.3. */
    public const TYPES = ['backend_api', 'web', 'android', 'ios', 'desktop', 'flutter'];

    public const STATUSES = ['draft', 'active', 'retired'];

    /** الانتقالات المسموحة فقط — أي انتقال آخر يُرفض خادميًا (خطة التنفيذ §7). */
    public const TRANSITIONS = [
        'draft' => ['active', 'retired'],
        'active' => ['retired'],
        'retired' => [],
    ];

    protected $fillable = [
        'product_id',
        'name',
        'type',
        'is_required',
        'current_version',
        'status',
    ];

    protected $casts = [
        'is_required' => 'boolean',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    protected static function newFactory(): Factory
    {
        return ProductComponentFactory::new();
    }
}
