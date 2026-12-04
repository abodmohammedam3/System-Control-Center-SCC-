<?php

namespace App\Modules\Updates\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * رمز رابط الموافقة على التحديث — M9 (§10: تخزين Hash لرموز الموافقة).
 * نفس نمط M8 حرفياً: الرمز الخام يعرض مرة واحدة في الرابط والبريد، وقاعدة
 * البيانات تحفظ SHA-256 حصراً، والاستهلاك ذري بتحديث شرطي consumed_at IS NULL.
 *
 * @property string $id
 * @property string $approval_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property string|null $consumed_ip
 * @property string|null $decision
 */
class UpdateApprovalToken extends Model
{
    use HasUlids;

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    protected $fillable = [
        'approval_id',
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
     * @return BelongsTo<UpdateApproval, $this>
     */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(UpdateApproval::class, 'approval_id');
    }

    /** الرمز صالح للاستهلاك: داخل المهلة وغير مستهلك. */
    public function isUsable(): bool
    {
        return $this->consumed_at === null && $this->expires_at->isFuture();
    }
}
