<?php

namespace App\Modules\Licensing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * حدث الترخيص — سجل إلحاقي ثابت (Append-only، مواصفات البناء §5):
 * بلا تحديث وبلا حذف عبر التطبيق، ولا يحتوي updated_at إطلاقًا.
 * الأنواع: issued/activated/renewed/extended/suspended/resumed/revoked/
 * expired/grace_entered/expiry_warning/status_rejected.
 *
 * @property string $id
 * @property string $license_id
 * @property string $type
 * @property string|null $actor_id
 * @property string $actor_type
 * @property array|null $payload
 * @property Carbon $occurred_at
 */
class LicenseEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'license_id',
        'type',
        'actor_id',
        'actor_type',
        'payload',
        'occurred_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
