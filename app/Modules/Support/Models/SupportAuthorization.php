<?php

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use Database\Factories\SupportAuthorizationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * التفويض المسبق — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §3، §5.7):
 * يمنح العميل تفويضاً لتثبيت محدد بصلاحيات ومدة محددتين، ويمكن إلغاؤه.
 * معطّل افتراضياً عبر إعداد support_preauthorization_enabled=false — إنشاؤه
 * واستخدامه كلاهما يرفض خادمياً وهو الإعداد معطل. كل استخدام يُسجل في Audit.
 *
 * @property string $id
 * @property string $installation_id
 * @property array<int, string> $scopes
 * @property Carbon $valid_until
 * @property string $created_by_customer_ref
 * @property string|null $notes
 * @property string $created_by
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by
 * @property string|null $revoke_reason
 */
class SupportAuthorization extends Model
{
    use HasFactory;
    use HasUlids;

    protected $fillable = [
        'installation_id',
        'scopes',
        'valid_until',
        'created_by_customer_ref',
        'notes',
        'created_by',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected $casts = [
        'scopes' => 'array',
        'valid_until' => 'datetime',
        'revoked_at' => 'datetime',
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /** صالح للاستخدام: غير ملغى ولم تنتهِ مدته. */
    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->valid_until->isFuture();
    }

    protected static function newFactory(): SupportAuthorizationFactory
    {
        return SupportAuthorizationFactory::new();
    }
}
