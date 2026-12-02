<?php

namespace App\Modules\Subscriptions\Models;

use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * الاشتراك — سجل فترة الخدمة التجارية (خطة التنفيذ §4.5):
 * يرتبط بالتثبيت وبالترخيص الناتج عنه، ولا تُخلط تواريخ الاشتراك بتواريخ الترخيص.
 * الحالات (مواصفات البناء §5): active/pending_renewal/expired/cancelled.
 * الانتقالات عبر Actions فقط (SCC-ADR-019): active → expired (آلي عند نهاية الفترة)
 * أو active → cancelled؛ pending_renewal حالة محفوظة غير مستخدمة في v1.
 *
 * @property string $id
 * @property string $installation_id
 * @property string|null $license_id
 * @property string $status
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string|null $external_ref
 * @property string|null $notes
 */
class Subscription extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['active', 'pending_renewal', 'expired', 'cancelled'];

    /**
     * الانتقالات المسجلة — أي انتقال آخر يرفض ويُسجل (خطة التنفيذ §7).
     * pending_renewal → active محفوظ لمسار التجديد الموسع بعد اعتماد الفوترة (M5).
     */
    public const TRANSITIONS = [
        'active' => ['expired', 'cancelled'],
        'pending_renewal' => ['expired', 'cancelled', 'active'],
        'expired' => [],
        'cancelled' => [],
    ];

    protected $fillable = [
        'period_start',
        'period_end',
        'external_ref',
        'notes',
    ];

    protected $casts = [
        'period_start' => 'datetime',
        'period_end' => 'datetime',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<License, $this>
     */
    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    /**
     * @return HasMany<SubscriptionEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class)->orderByDesc('occurred_at');
    }

    protected static function newFactory(): Factory
    {
        return SubscriptionFactory::new();
    }
}
