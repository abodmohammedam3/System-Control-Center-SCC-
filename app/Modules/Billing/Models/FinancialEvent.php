<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * السجل المالي الإلحاقي — Append-only (خطة التنفيذ §5.5): بلا تحديث وبلا حذف
 * عبر التطبيق. يكمل audit_logs بمنظور مالي مفصل لكل عملية فوترية.
 *
 * @property string $id
 * @property string $entity_type
 * @property string $entity_id
 * @property string $type
 * @property int|null $actor_id
 * @property string $actor_type
 * @property array|null $payload
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 */
class FinancialEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    public const ENTITIES = ['service_plan', 'invoice', 'payment', 'payment_allocation'];

    protected $fillable = [
        'entity_type',
        'entity_id',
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

    /** تقييد القراءة بلا تعديل أو حذف عبر حجب الحدثين (سجل إلحاقي). */
    protected static function booted(): void
    {
        static::updating(fn (): bool => false);
        static::deleting(fn (): bool => false);
    }

    public function scopeForEntity(Builder $query, string $entityType, string $entityId): Builder
    {
        return $query->where('entity_type', $entityType)->where('entity_id', $entityId);
    }
}
