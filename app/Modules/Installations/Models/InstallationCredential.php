<?php

namespace App\Modules\Installations\Models;

use Database\Factories\InstallationCredentialFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * اعتماد Connector للتثبيت (خطة التنفيذ §4.8، مواصفات البناء §5/§11).
 * السر يُخزَّن مشفراً في السكون ويُعرض نصاً مرة واحدة فقط عند الإنشاء/التدوير
 * — لا يوجد أي مسار استرجاع لاحق. المفتاح العام key_id هو ما يُرسل في الترويسة (M6).
 * فريد مرتبط بتثبيت واحد؛ إلغاؤه (revoked) نهائي ويمنع استخدامه خادمياً.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $key_id
 * @property string $secret_encrypted
 * @property string $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $rotated_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_reason
 */
class InstallationCredential extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['active', 'rotating', 'revoked'];

    /** الحالات الصالحة للاستخدام — rotating يظل صالحاً خلال فترة تداخل التدوير (§4.8). */
    public const USABLE_STATUSES = ['active', 'rotating'];

    protected $fillable = [
        'installation_id',
        'key_id',
        'secret_encrypted',
        'status',
        'expires_at',
        'last_used_at',
        'rotated_at',
        'revoked_at',
        'revoked_reason',
    ];

    protected $casts = [
        'secret_encrypted' => 'encrypted',
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
        'rotated_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /**
     * هل يمكن استخدام الاعتماد في مصادقة Connector؟
     * الفحص على مستوى الاعتماد فقط؛ فحص حالة التثبيت نفسه يفرض في وسيط M6.
     */
    public function isUsable(): bool
    {
        if (! in_array($this->status, self::USABLE_STATUSES, true)) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    protected static function newFactory(): Factory
    {
        return InstallationCredentialFactory::new();
    }
}
