<?php

namespace App\Modules\Billing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * توزيع الدفعة على الفاتورة — المبلغ المخصص من دفعة مؤكدة لفاتورة
 * (خطة التنفيذ §4.6). عند عكس الدفعة تبقى الصفوف كوثيقة وتحال آثارها
 * (allocation_neutralized) ويعاد حساب أرصدة الفواتير ذرياً — لا حذف.
 *
 * @property string $id
 * @property string $payment_id
 * @property string $invoice_id
 * @property string $amount
 * @property int|null $allocated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentAllocation extends Model
{
    use HasUlids;

    protected $fillable = [
        'payment_id',
        'invoice_id',
        'amount',
        'allocated_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }
}
