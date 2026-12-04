<?php

namespace App\Modules\Monitoring\Models;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * تنبيه SCC — مركز التنبيهات الداخلية (خطة التنفيذ §8-M10: «تنبيهات»،
 * مواصفات البناء §Monitoring: «تنبيهات داخلية وبريدية عند الانقطاع والعودة»،
 * §Dashboard: تنبيهات لوحة التحكم).
 * أنواع مغلقة عبر Actions فقط — لا إنشاء مباشر خارج RaiseAlertAction.
 * الإقرار (acknowledge) علامة معالجة إدارية لا حذف — الأثر يبقى.
 */
final class Alert extends Model
{
    // الانقطاع المكتشف مرة واحدة لكل تحوّل (§6.5: تنبيه واحد لكل تحوّل)
    public const TYPE_OFFLINE_DETECTED = 'offline_detected';

    // العودة بعد انقطاع فعلي (offline → online) — أول اتصال من never_connected ليس «عودة»
    public const TYPE_CONNECTION_RETURNED = 'connection_returned';

    // عتبات انتهاء التراخيص 30/14/7/1 (§Dashboard، بنود M4: تنبيه واحد لكل عتبة)
    public const TYPE_LICENSE_EXPIRY_WARNING = 'license_expiry_warning';

    public const TYPE_LICENSE_GRACE_ENTERED = 'license_grace_entered';

    public const TYPE_LICENSE_EXPIRED = 'license_expired';

    // عتبات انتهاء الاشتراكات — نفس إعداد expiry_alert_days (§11: [30,14,7,1])
    public const TYPE_SUBSCRIPTION_EXPIRY_WARNING = 'subscription_expiry_warning';

    public const TYPE_SUBSCRIPTION_EXPIRED = 'subscription_expired';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_OFFLINE_DETECTED,
        self::TYPE_CONNECTION_RETURNED,
        self::TYPE_LICENSE_EXPIRY_WARNING,
        self::TYPE_LICENSE_GRACE_ENTERED,
        self::TYPE_LICENSE_EXPIRED,
        self::TYPE_SUBSCRIPTION_EXPIRY_WARNING,
        self::TYPE_SUBSCRIPTION_EXPIRED,
    ];

    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    /** @var array<string, string> شدة موحّدة لكل نوع — القرار خادمي في RaiseAlertAction */
    public const SEVERITY_BY_TYPE = [
        self::TYPE_OFFLINE_DETECTED => self::SEVERITY_WARNING,
        self::TYPE_CONNECTION_RETURNED => self::SEVERITY_INFO,
        self::TYPE_LICENSE_EXPIRY_WARNING => self::SEVERITY_WARNING,
        self::TYPE_LICENSE_GRACE_ENTERED => self::SEVERITY_WARNING,
        self::TYPE_LICENSE_EXPIRED => self::SEVERITY_CRITICAL,
        self::TYPE_SUBSCRIPTION_EXPIRY_WARNING => self::SEVERITY_WARNING,
        self::TYPE_SUBSCRIPTION_EXPIRED => self::SEVERITY_CRITICAL,
    ];

    public const SEVERITIES = [
        self::SEVERITY_INFO,
        self::SEVERITY_WARNING,
        self::SEVERITY_CRITICAL,
    ];

    use HasUlids;

    protected $fillable = [
        'type',
        'severity',
        'subject_type',
        'subject_id',
        'installation_id',
        'title',
        'body',
        'meta',
        'email_queued_at',
        'acknowledged_at',
        'acknowledged_by',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'email_queued_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /** الموضوع polymorphic (License/Subscription/Installation). */
    public function subject(): MorphTo
    {
        return $this->morphTo(null, 'subject_type', 'subject_id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /** غير المقروء — لم يُقرر به إدارياً بعد. */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('acknowledged_at');
    }
}
