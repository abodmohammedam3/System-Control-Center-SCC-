<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Subscriptions\Models\Subscription;
use Database\Factories\Billing\InvoiceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * الفاتورة — مطالبة مالية ببنودها (خطة التنفيذ §4.6، آلة الحالة §7):
 * draft → issued → partially_paid → paid، وvoid بضوابط، والانحدار عند عكس
 * دفعة موثق (ADR-020). overdue مشتقة من تاريخ الاستحقاق والرصيد وليست حالة مخزنة.
 * رقم الفاتورة فريد سنوياً عبر InvoiceNumberService وليس mass-assignable.
 *
 * @property string $id
 * @property string $number
 * @property string $customer_id
 * @property string|null $subscription_id
 * @property string $status
 * @property string $currency
 * @property Carbon|null $issued_at
 * @property Carbon|null $due_date
 * @property string $subtotal
 * @property string $tax_total
 * @property string $total
 * @property string $paid_amount
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property string|null $notes
 * @property int|null $issued_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Invoice extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['draft', 'issued', 'partially_paid', 'paid', 'void'];

    /**
     * الانتقالات المسجلة (خطة التنفيذ §7 + استثناء العكس الموثق ADR-020):
     * - draft → issued / void
     * - issued → partially_paid / paid (عبر التوزيع) / void
     * - partially_paid → paid (اكتمال الرصيد) / issued (عكس دفعة موثق) / void مرفوض
     * - paid → partially_paid / issued (عكس دفعة موثق فقط)
     * - void نهائي.
     */
    public const TRANSITIONS = [
        'draft' => ['issued', 'void'],
        'issued' => ['partially_paid', 'paid', 'void'],
        'partially_paid' => ['paid', 'issued'],
        'paid' => ['partially_paid', 'issued'],
        'void' => [],
    ];

    /** حالات يقبل فيها بندًا جديدًا من التوزيع (الرصيد موجب). */
    public const ALLOCATABLE = ['issued', 'partially_paid'];

    protected $fillable = [
        'customer_id',
        'subscription_id',
        'currency',
        'due_date',
        'notes',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'issued_at' => 'datetime',
        'due_date' => 'datetime',
        'voided_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort_order');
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
            ->where('entity_type', 'invoice')
            ->orderByDesc('occurred_at');
    }

    /** الرصيد المستحق = الإجمالي − المحصل (صحة الرصيد معيار قبول M5). */
    public function balance(): string
    {
        $balance = bcsub((string) $this->total, (string) $this->paid_amount, 2);

        return $balance !== '' && bccomp($balance, '0', 2) === -1 ? '0.00' : $balance;
    }

    /** المستحقات: استحقاق فات ورصيد موجب وحالة غير مسودة/ملغاة (خطة التنفيذ §4.6). */
    public function isOverdue(): bool
    {
        return in_array($this->status, self::ALLOCATABLE, true)
            && $this->due_date !== null
            && $this->due_date->startOfDay()->lt(now()->startOfDay())
            && bccomp($this->balance(), '0', 2) === 1;
    }

    public function scopeOverdue($query)
    {
        return $query->whereIn('status', self::ALLOCATABLE)
            ->whereNotNull('due_date')
            ->where('due_date', '<', now()->startOfDay())
            ->whereRaw('total > paid_amount');
    }

    protected static function newFactory(): Factory
    {
        return InvoiceFactory::new();
    }
}
