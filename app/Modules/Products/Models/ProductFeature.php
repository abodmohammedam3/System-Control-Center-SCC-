<?php

namespace App\Modules\Products\Models;

use Database\Factories\ProductFeatureFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ميزة المنتج بمفتاح ثابت فريد داخل المنتج (خطة التنفيذ §4.3، FR-FEAT-001).
 * لا حالة لهذه الكيان — الربط الفعلي بالتثبيتات والتراخيص يأتي في M4 (installation_features).
 *
 * @property string $id
 * @property string $product_id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property bool $default_enabled
 */
class ProductFeature extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'product_id',
        'key',
        'name',
        'description',
        'default_enabled',
    ];

    protected $casts = [
        'default_enabled' => 'boolean',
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
        return ProductFeatureFactory::new();
    }
}
