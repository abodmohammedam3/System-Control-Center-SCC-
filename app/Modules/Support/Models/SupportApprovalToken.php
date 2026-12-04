<?php

namespace App\Modules\Support\Models;

use Database\Factories\SupportApprovalTokenFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * رمز رابط الموافقة أحادي الاستخدام — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §10):
 * - يُخزَّن Hash (SHA-256) حصراً؛ الرمز الخام يظهر مرة واحدة في الرابط الموقّع المرسل
 *   إلى جهة اتصال العميل ولا يعاد بعد ذلك.
 * - صالح مدة support_approval_ttl_hours (افتراضي 24 ساعة) — نفس مهلة الرابط الموقّع.
 * - الاستهلاك الذري عبر تحديث شرطي consumed_at IS NULL — إعادة الاستخدام تُرفض.
 *
 * @property string $id
 * @property string $session_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property string|null $consumed_ip
 * @property string|null $decision
 */
class SupportApprovalToken extends Model
{
    use HasFactory;
    use HasUlids;

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    protected $fillable = [
        'session_id',
        'token_hash',
        'expires_at',
        'consumed_at',
        'consumed_ip',
        'decision',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<SupportSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(SupportSession::class, 'session_id');
    }

    /** هل الرمز مستهلكاً أو منتهياً؟ */
    public function isUsable(): bool
    {
        return $this->consumed_at === null && $this->expires_at->isFuture();
    }

    protected static function newFactory(): SupportApprovalTokenFactory
    {
        return SupportApprovalTokenFactory::new();
    }
}
