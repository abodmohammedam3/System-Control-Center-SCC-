<?php

namespace App\Modules\Features\Models;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تجاوز ميزة على مستوى التثبيت (FR-FEAT-002، خطة التنفيذ §4.3):
 * - غياب الصف يعني الافتراضي من المنتج (product_features.default_enabled).
 * - وجود الصف يعني تجاوزًا صريحًا (source=override في v1).
 * - ينعكس التجاوز في لقطة الميزات داخل الترخيص الموقّع التالي — لا إعادة توقيع تلقائي
 *   (مواصفات البناء §9.1: «وانعكاسها فوراً في الترخيص الموقّع التالي»).
 *
 * @property string $id
 * @property string $installation_id
 * @property string $product_feature_id
 * @property bool $is_enabled
 * @property string $source
 * @property string|null $updated_by
 */
class InstallationFeature extends Model
{
    use HasUlids;

    public const SOURCES = ['override', 'plan'];

    protected $fillable = [
        'installation_id',
        'product_feature_id',
        'is_enabled',
        'source',
        'updated_by',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<ProductFeature, $this>
     */
    public function productFeature(): BelongsTo
    {
        return $this->belongsTo(ProductFeature::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
