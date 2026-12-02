<?php

namespace App\Modules\Customers\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * العميل — كيان خارجي بمفتاح ULID (SCC-ADR-014).
 * الحالة: active/disabled/archived — الأرشفة نهائية ويمنع أي انتقال منها.
 * لا حذف فعلي للعملاء؛ SoftDeletes شبكة أمان فقط دون أي مسار HTTP حذف.
 *
 * @property string $id
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $country
 * @property string $status
 * @property string|null $notes
 */
class Customer extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['active', 'disabled', 'archived'];

    /** الانتقالات المسموحة فقط — أي انتقال آخر يُرفض خادميًا (خطة التنفيذ §7). */
    public const TRANSITIONS = [
        'active' => ['disabled', 'archived'],
        'disabled' => ['active', 'archived'],
        'archived' => [],
    ];

    protected $fillable = [
        'name',
        'legal_name',
        'contact_name',
        'email',
        'phone',
        'country',
        'status',
        'notes',
    ];

    /**
     * @return HasMany<CustomerContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    protected static function newFactory(): Factory
    {
        return CustomerFactory::new();
    }
}
