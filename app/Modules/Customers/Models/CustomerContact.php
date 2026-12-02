<?php

namespace App\Modules\Customers\Models;

use Database\Factories\CustomerContactFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * جهة اتصال للعميل (قانونية/تجارية/أخرى) — خطة التنفيذ §4.2.
 *
 * @property string $id
 * @property string $customer_id
 * @property string $type
 * @property string $name
 * @property string|null $title
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $notes
 */
class CustomerContact extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const TYPES = ['legal', 'commercial', 'other'];

    protected $fillable = [
        'customer_id',
        'type',
        'name',
        'title',
        'email',
        'phone',
        'notes',
    ];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected static function newFactory(): Factory
    {
        return CustomerContactFactory::new();
    }
}
