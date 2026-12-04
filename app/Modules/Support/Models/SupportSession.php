<?php

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use Database\Factories\SupportSessionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * جلسة الدعم الفني — مرحلة M8 (خطة التنفيذ §4.12/§8-M8؛ مواصفات البناء §6.4، §7.6).
 * آلة الحالة §6.4 حصراً: كل انتقال عبر Actions — لا تعديل status مباشرة.
 * Scopes مغلقة: لا admin_all ولا execute_command ولا قراءة بيانات تشغيلية.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $requested_by
 * @property string $agent_id
 * @property string $status
 * @property array<int, string> $scopes
 * @property string $reason
 * @property int $requested_duration_min
 * @property string|null $approved_via
 * @property string|null $support_authorization_id
 * @property Carbon|null $approved_at
 * @property Carbon|null $approval_deadline_at
 * @property string|null $session_token_encrypted
 * @property Carbon|null $started_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $ended_at
 * @property string|null $ended_by
 * @property string|null $ended_reason
 */
class SupportSession extends Model
{
    use HasFactory;
    use HasUlids;

    /** الحالات — آلة §6.4. */
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_TERMINATED = 'terminated';

    public const STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_ACTIVE,
        self::STATUS_ENDED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
        self::STATUS_TERMINATED,
    ];

    /** الحالات النهائية — لا عودة إلى active بعد ended/expired/terminated (§6.4). */
    public const TERMINAL_STATUSES = [
        self::STATUS_ENDED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
        self::STATUS_TERMINATED,
    ];

    /**
     * جدول الانتقالات المسجلة — أي انتقال غير مدرج يُرفض باستثناء مخصص (§7).
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::STATUS_REQUESTED => [self::STATUS_AWAITING_APPROVAL, self::STATUS_APPROVED, self::STATUS_CANCELLED],
        self::STATUS_AWAITING_APPROVAL => [self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_EXPIRED, self::STATUS_CANCELLED],
        self::STATUS_APPROVED => [self::STATUS_ACTIVE, self::STATUS_CANCELLED, self::STATUS_EXPIRED],
        self::STATUS_ACTIVE => [self::STATUS_ENDED, self::STATUS_TERMINATED],
    ];

    /** Scopes الأولية المغلقة (§4.12) — لا توسيع دون قرار ومراجعة أمنية واختبارات. */
    public const SCOPES = [
        'view_status',
        'view_logs_redacted',
        'manage_devices',
        'toggle_maintenance',
        'manage_features',
    ];

    /** مسارات الموافقة. */
    public const VIA_APPROVAL_LINK = 'approval_link';

    public const VIA_PREAUTHORIZATION = 'preauthorization';

    /** أسباب الإنهاء الموثقة. */
    public const END_REASON_MANUAL = 'ended_by_agent';

    public const END_REASON_AUTO_EXPIRED = 'auto_expired';

    public const END_REASON_TERMINATED = 'terminated';

    protected $fillable = [
        'installation_id',
        'requested_by',
        'agent_id',
        'status',
        'scopes',
        'reason',
        'requested_duration_min',
        'approved_via',
        'support_authorization_id',
        'approved_at',
        'approval_deadline_at',
        'session_token_encrypted',
        'started_at',
        'expires_at',
        'ended_at',
        'ended_by',
        'ended_reason',
    ];

    protected $casts = [
        'scopes' => 'array',
        'session_token_encrypted' => 'encrypted',
        'approved_at' => 'datetime',
        'approval_deadline_at' => 'datetime',
        'started_at' => 'datetime',
        'expires_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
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
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /**
     * @return BelongsTo<SupportAuthorization, $this>
     */
    public function authorization(): BelongsTo
    {
        return $this->belongsTo(SupportAuthorization::class, 'support_authorization_id');
    }

    /**
     * @return HasOne<SupportApprovalToken, $this>
     */
    public function approvalToken(): HasOne
    {
        return $this->hasOne(SupportApprovalToken::class, 'session_id');
    }

    /**
     * @return HasMany<SupportEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(SupportEvent::class, 'session_id');
    }

    protected static function newFactory(): SupportSessionFactory
    {
        return SupportSessionFactory::new();
    }

    /** هل الانتقال من الحالة الحالية إلى الحالة الهدف مسجل في الجدول؟ */
    public function canTransitionTo(string $targetStatus): bool
    {
        return in_array($targetStatus, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /** الرمز الخام غير مخزن — لا قراءة له من النموذج إطلاقاً (§10). */
    public function remainingSeconds(): ?int
    {
        if ($this->status !== self::STATUS_ACTIVE || $this->expires_at === null) {
            return null;
        }

        // Carbon 3: الفرق موقّع — الآن ناقص الانتهاء يبلغ المتبقي (موجب أثناء النشاط)
        return max(0, (int) now()->diffInSeconds($this->expires_at, false));
    }
}
