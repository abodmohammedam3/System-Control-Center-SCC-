<?php

namespace App\Modules\Updates\Models;

use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use Database\Factories\UpdateReportFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * تقرير تنفيذ تحديث — M9 (§5.7 FR-REL-004/005؛ بند قبول M9: «تظهر النتيجة
 * والإصدار السابق والمستهدف»). يوثق بدء/نجاح/فشل التحديث كما أبلغها Connector
 * عبر القناة المصادقة. SCC يرفض أي تقرير بدء دون موافقة معتمدة صالحة
 * (لا تثبيت صامت)، وتقرير النجاح وحده يحدّث إصدار عملية النشر وسجلها.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $component_id
 * @property string|null $from_release_id
 * @property string $to_release_id
 * @property string|null $update_approval_id
 * @property string $status
 * @property string|null $error_summary
 * @property string $source
 * @property Carbon $reported_at
 */
class UpdateReport extends Model
{
    use HasFactory;
    use HasUlids;

    protected static function newFactory(): UpdateReportFactory
    {
        return UpdateReportFactory::new();
    }

    public const STATUS_STARTED = 'started';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_STARTED,
        self::STATUS_SUCCEEDED,
        self::STATUS_FAILED,
    ];

    protected $fillable = [
        'installation_id',
        'component_id',
        'from_release_id',
        'to_release_id',
        'update_approval_id',
        'status',
        'error_summary',
        'source',
        'reported_at',
    ];

    protected $casts = [
        'reported_at' => 'datetime',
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

    /**
     * @return BelongsTo<Release, $this>
     */
    public function fromRelease(): BelongsTo
    {
        return $this->belongsTo(Release::class, 'from_release_id');
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function toRelease(): BelongsTo
    {
        return $this->belongsTo(Release::class, 'to_release_id');
    }

    /**
     * @return BelongsTo<UpdateApproval|null, $this>
     */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(UpdateApproval::class, 'update_approval_id');
    }
}
