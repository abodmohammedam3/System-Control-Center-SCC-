<?php

namespace App\Modules\Licensing\Models;

use App\Modules\Installations\Models\Installation;
use Database\Factories\LicenseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * الترخيص — مرتبط مباشرة بالتثبيت (خطة التنفيذ §4.5) بمفتاح ULID (SCC-ADR-014).
 * آلة الحالة (خطة التنفيذ §7، مواصفات البناء §6.2):
 * draft → active → grace → expired؛ active ↔ suspended؛ revoked نهائية.
 * انتقال الحالة يمر حصرًا عبر Actions في App\Modules\Licensing\Actions —
 * لا تعديل مباشر على status، والانتقالات غير المدرجة ترفض وتُسجل في Audit.
 * grace محسوبة: بعد ends_at وحتى ends_at + grace_period_days (UTC).
 *
 * @property string $id
 * @property string $installation_id
 * @property string $status
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int $grace_period_days
 * @property array|null $limits
 * @property array|null $features
 * @property int $version
 * @property string|null $signed_token
 * @property string|null $last_issued_token_kid
 * @property Carbon|null $activated_at
 * @property Carbon|null $suspended_at
 * @property string|null $suspend_reason
 * @property Carbon|null $grace_started_at
 * @property Carbon|null $expired_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_reason
 */
class License extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['draft', 'active', 'grace', 'suspended', 'expired', 'revoked'];

    /**
     * الانتقالات المسجلة فقط (خطة التنفيذ §7).
     * - active → grace وgrace → expired انتقالات آلية عبر EvaluateLicenseStatusAction.
     * - active → expired مسار آلي عند grace_period_days = 0.
     * - grace → active عبر التمديد (ExtendLicenseAction) — قرار SCC-ADR-019.
     * - expired → active بعد التجديد (خطة التنفيذ §7، مواصفات البناء §6.2).
     * - revoked تصل من أي حالة غير نهائية وتكون نهائية دائمًا.
     */
    public const TRANSITIONS = [
        'draft' => ['active', 'revoked'],
        'active' => ['grace', 'expired', 'suspended', 'revoked'],
        'grace' => ['expired', 'active', 'revoked'],
        'suspended' => ['active', 'revoked'],
        'expired' => ['active', 'revoked'],
        'revoked' => [],
    ];

    /**
     * الحالات غير النهائية — يسمح بوجود واحدة فقط منها لكل تثبيت
     * (منع الترخيص المزدوج: خطة التنفيذ §4.5، مواصفات البناء §5.1).
     */
    public const NON_TERMINAL_STATUSES = ['draft', 'active', 'grace', 'suspended'];

    /**
     * الحالات التي يصدر فيها رمز ترخيص موقّع (التحقق المحلي §4.8).
     */
    public const SIGNABLE_STATUSES = ['active', 'grace', 'suspended', 'expired'];

    /** عتبات التنبيه قبل الانتهاء بالأيام (مواصفات البناء §9.1: 30/14/7/1). */
    public const EXPIRY_WARNING_DAYS = [30, 14, 7, 1];

    public const LIMIT_KEYS = ['max_devices', 'max_users'];

    protected $fillable = [
        'starts_at',
        'ends_at',
        'grace_period_days',
        'limits',
        'notes',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'grace_period_days' => 'integer',
        'limits' => 'array',
        'features' => 'array',
        'version' => 'integer',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return HasMany<LicenseEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(LicenseEvent::class)->orderByDesc('occurred_at');
    }

    /** نهاية فترة السماح = ends_at + grace_period_days (UTC). */
    public function graceEndsAt(): Carbon
    {
        return $this->ends_at->copy()->addDays($this->grace_period_days);
    }

    /** هل الترخيص ضمن فترة السماح لحظة الآن (خطة التنفيذ §4.5)؟ */
    public function inGrace(?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return $now->gt($this->ends_at) && $now->lte($this->graceEndsAt());
    }

    protected static function newFactory(): Factory
    {
        return LicenseFactory::new();
    }
}
