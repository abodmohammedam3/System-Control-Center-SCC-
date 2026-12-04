<?php

namespace App\Modules\Updates\Models;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use App\Modules\Releases\Models\Release;
use Database\Factories\UpdateApprovalFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * موافقة تحديث — M9 (خطة التنفيذ §4.13/§5.7؛ قرار §1.3: «التحديثات تعرض على
 * العميل ولا تنفذ إلا بعد موافقته»). آلة الحالة §7 عبر Actions حصراً:
 * pending → approved/rejected/expired/cancelled.
 * الموافقة المعتمدة صالحة حتى approval_deadline_at لاستقبال تقرير started من
 * القناة، وتستهلك (consumed_at) ذرّياً عند أول تقرير succeeded — التحديث
 * المنفذ لا يعاد دون موافقة جديدة (لا تثبيت صامت — بند قبول M9).
 *
 * @property string $id
 * @property string $installation_id
 * @property string $release_id
 * @property string $status
 * @property int $requested_by
 * @property Carbon|null $approved_at
 * @property string|null $approved_via
 * @property Carbon|null $approval_deadline_at
 * @property Carbon|null $consumed_at
 * @property string|null $decided_ip
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 */
class UpdateApproval extends Model
{
    use HasFactory;
    use HasUlids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
    ];

    /** الحالات النهائية — الموافقة المعتمدة لا تعود pending بعد القرار. */
    public const TERMINAL_STATUSES = [
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
    ];

    /**
     * جدول الانتقالات المسجلة — أي انتقال غير مدرج يُرفض (§7).
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::STATUS_PENDING => [
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_EXPIRED,
            self::STATUS_CANCELLED,
        ],
    ];

    public const VIA_APPROVAL_LINK = 'approval_link';

    protected $fillable = [
        'installation_id',
        'release_id',
        'status',
        'requested_by',
        'approved_at',
        'approved_via',
        'approval_deadline_at',
        'consumed_at',
        'decided_ip',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'approval_deadline_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<UpdateReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(UpdateReport::class, 'update_approval_id');
    }

    /**
     * @return HasOne<UpdateApprovalToken, $this>
     */
    public function approvalToken(): HasOne
    {
        return $this->hasOne(UpdateApprovalToken::class, 'approval_id');
    }

    protected static function newFactory(): UpdateApprovalFactory
    {
        return UpdateApprovalFactory::new();
    }

    /** هل الانتقال من الحالة الحالية إلى الحالة الهدف مسجل في الجدول؟ */
    public function canTransitionTo(string $targetStatus): bool
    {
        return in_array($targetStatus, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /** هل الموافقة صالحة لاستقبال تقرير بدء تحديث الآن؟ (معتمدة، داخل المهلة، غير مستهلكة). */
    public function isUsableForStart(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->consumed_at === null
            && $this->approval_deadline_at !== null
            && $this->approval_deadline_at->isFuture();
    }
}
