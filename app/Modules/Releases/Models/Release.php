<?php

namespace App\Modules\Releases\Models;

use App\Models\User;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateReport;
use Database\Factories\ReleaseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * إصدار منشور لمكون منتج — مرحلة M9 (خطة التنفيذ §4.13/§8-M9، §5.2 FR-REL).
 * آلة الحالة §7 عبر Actions حصراً: draft → released → withdrawn.
 * كل إصدار موجّه لمكون منتج محدد (SCC-ADR-024) — التحديث يربط بعملية نشر
 * ذلك المكون في التثبيت. v1 بيانات وصفية فقط: لا دفع ملفات من SCC، ومع
 * download_url يكون checksum_sha256 إلزامياً.
 *
 * @property string $id
 * @property string $product_id
 * @property string $component_id
 * @property string $version
 * @property string $channel
 * @property string|null $notes
 * @property string $status
 * @property bool $is_mandatory
 * @property Carbon|null $mandatory_after
 * @property string|null $download_url
 * @property string|null $checksum_sha256
 * @property Carbon|null $released_at
 * @property int $created_by
 */
class Release extends Model
{
    use HasFactory;
    use HasUlids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_RELEASED = 'released';

    public const STATUS_WITHDRAWN = 'withdrawn';

    /** الحالات — آلة §7. */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_RELEASED,
        self::STATUS_WITHDRAWN,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_WITHDRAWN,
    ];

    /**
     * جدول الانتقالات المسجلة — أي انتقال غير مدرج يُرفض (§7).
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_RELEASED],
        self::STATUS_RELEASED => [self::STATUS_WITHDRAWN],
    ];

    /** قنوات التوزيع المغلقة (§4.13). */
    public const CHANNELS = ['stable', 'beta'];

    protected $fillable = [
        'product_id',
        'component_id',
        'version',
        'channel',
        'notes',
        'status',
        'is_mandatory',
        'mandatory_after',
        'download_url',
        'checksum_sha256',
        'released_at',
        'created_by',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
        'mandatory_after' => 'datetime',
        'released_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ProductComponent, $this>
     */
    public function component(): BelongsTo
    {
        return $this->belongsTo(ProductComponent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<UpdateApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(UpdateApproval::class, 'release_id');
    }

    /**
     * @return HasMany<UpdateReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(UpdateReport::class, 'to_release_id');
    }

    /** هل الانتقال من الحالة الحالية إلى الحالة الهدف مسجل في الجدول؟ */
    public function canTransitionTo(string $targetStatus): bool
    {
        return in_array($targetStatus, self::TRANSITIONS[$this->status] ?? [], true);
    }

    protected static function newFactory(): ReleaseFactory
    {
        return ReleaseFactory::new();
    }

    /** الإلزامية الفعلية: معلمة صراحةً أو تجاوز الموعد النهائي (§4.13). */
    public function isEffectivelyMandatory(): bool
    {
        return $this->is_mandatory
            || ($this->mandatory_after !== null && $this->mandatory_after->isPast());
    }
}
