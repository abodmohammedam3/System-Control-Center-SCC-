<?php

namespace App\Modules\Products\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * المنتج البرمجي — كيان خارجي بمفتاح ULID (SCC-ADR-014).
 * الحالة: draft/active/retired — المتقاعد نهائي ويمنع أي انتقال منه.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $current_version
 * @property string $status
 */
class Product extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['draft', 'active', 'retired'];

    /** الانتقالات المسموحة فقط — أي انتقال آخر يُرفض خادميًا (خطة التنفيذ §7). */
    public const TRANSITIONS = [
        'draft' => ['active', 'retired'],
        'active' => ['retired'],
        'retired' => [],
    ];

    protected $fillable = [
        'code',
        'name',
        'description',
        'current_version',
        'status',
    ];

    /**
     * @return HasMany<ProductComponent, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class);
    }

    /**
     * @return HasMany<ProductFeature, $this>
     */
    public function features(): HasMany
    {
        return $this->hasMany(ProductFeature::class);
    }

    protected static function newFactory(): Factory
    {
        return ProductFactory::new();
    }
}
