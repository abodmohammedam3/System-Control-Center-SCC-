<?php

namespace App\Modules\Installations\Models;

use App\Modules\Products\Models\ProductComponent;
use Database\Factories\DeploymentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * عملية نشر مكون من مكونات المنتج للتثبيت — لا يُفترض أن جميع المكونات
 * على الخادم نفسه (خطة التنفيذ §4.4). كل Deployment يحدد المكون ونوع الاستضافة
 * والعزل وBase URL والإصدار والحالة.
 * آلة حالة النشر (قرار SCC-ADR-017 — المواصفة §6 لم تعرّف آلة مستقلة للنشر):
 * planned → deployed/decommissioned، deployed/degraded/offline → decommissioned،
 * deployed ⇄ degraded ⇄ offline ⇄ deployed، decommissioned نهائي.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $component_id
 * @property string $hosting_type
 * @property string $isolation
 * @property string|null $base_url
 * @property string|null $version
 * @property string $status
 */
class Deployment extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const HOSTING_TYPES = ['customer_hosted', 'provider_hosted'];

    public const ISOLATIONS = ['shared_environment', 'dedicated_environment'];

    public const STATUSES = ['planned', 'deployed', 'degraded', 'offline', 'decommissioned'];

    public const TRANSITIONS = [
        'planned' => ['deployed', 'decommissioned'],
        'deployed' => ['degraded', 'offline', 'decommissioned'],
        'degraded' => ['deployed', 'offline', 'decommissioned'],
        'offline' => ['deployed', 'degraded', 'decommissioned'],
        'decommissioned' => [],
    ];

    protected $fillable = [
        'component_id',
        'hosting_type',
        'isolation',
        'base_url',
        'version',
        'status',
        'notes',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<ProductComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(ProductComponent::class);
    }

    protected static function newFactory(): Factory
    {
        return DeploymentFactory::new();
    }
}
