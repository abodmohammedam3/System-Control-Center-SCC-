<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use Database\Factories\Billing\PaymentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * الدفعة — قبض مالي على مستوى العميل (خطة التنفيذ §4.6-3):
 * آلة الحالة §7: pending → confirmed أو failed؛ confirmed → reversed عبر عملية
 * موثقة لا بالحذف. التوزيع على الفواتير عبر PaymentAllocation من الدفعة المؤكدة فقط.
 * external_ref فريد لمنع تكرار الدفع (خطة التنفيذ §4.6-4).
 *
 * @property string $id
 * @property string $customer_id
 * @property string $status
 * @property string $amount
 * @property string $currency
 * @property string $method
 * @property string|null $external_ref
 * @property Carbon|null $paid_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $failed_at
 * @property string|null $fail_reason
 * @property Carbon|null $reversed_at
 * @property string|null $reversal_reason
 * @property string|null $notes
 * @property int|null $recorded_by
 * @property int|null $confirmed_by
 * @property int|null $reversed_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Payment extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['pending', 'confirmed', 'failed', 'reversed'];

    /**
     * الانتقالات المسجلة — أي انتقال آخر يرفض ويُسجل (خطة التنفيذ §7).
     */
    public const TRANSITIONS = [
        'pending' => ['confirmed', 'failed'],
        'confirmed' => ['reversed'],
        'failed' => [],
        'reversed' => [],
    ];

    public const METHODS = ['cash', 'bank_transfer', 'cheque', 'card', 'other'];

    protected $fillable = [
        'customer_id',
        'amount',
        'currency',
        'method',
        'external_ref',
        'paid_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'failed_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /**
     * @return HasMany<FinancialEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(FinancialEvent::class, 'entity_id', 'id')
            ->where('entity_type', 'payment')
            ->orderByDesc('occurred_at');
    }

    /** المتبقي غير الموزع من الدفعة (التوزيع من الدفعات المؤكدة فقط). */
    public function unallocatedAmount(): string
    {
        $allocated = $this->allocations()->sum('amount');
        $available = bcsub((string) $this->amount, (string) $allocated, 2);

        return $available !== '' && bccomp($available, '0', 2) === -1 ? '0.00' : $available;
    }

    protected static function newFactory(): Factory
    {
        return PaymentFactory::new();
    }
}
