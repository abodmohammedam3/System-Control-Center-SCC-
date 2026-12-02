<?php

namespace App\Modules\Subscriptions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * حدث الاشتراك — سجل إلحاقي ثابت (Append-only): بلا تحديث وبلا حذف عبر التطبيق.
 * الأنواع: created/renewed/cancelled/expired/license_linked/status_rejected.
 *
 * @property string $id
 * @property string $subscription_id
 * @property string $type
 * @property string|null $actor_id
 * @property string $actor_type
 * @property array|null $payload
 * @property Carbon $occurred_at
 */
class SubscriptionEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'subscription_id',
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
