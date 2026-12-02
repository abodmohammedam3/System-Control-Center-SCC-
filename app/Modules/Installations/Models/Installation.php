<?php

namespace App\Modules\Installations\Models;

use App\Modules\Customers\Models\Customer;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use Database\Factories\InstallationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * التثبيت — كيان خارجي بمفتاح ULID ومعرف UID فريد (SCC-ADR-014، خطة التنفيذ §4.4).
 * لا يُنشأ تثبيت إلا لعميل نشط ومنتج نشط (يُفرض خادمياً في CreateInstallationAction).
 * آلة الحالة (مواصفات البناء §6.1): الانتقالات فقط عبر SetInstallationStatusAction،
 * والانتقال إلى/من expired آلي عبر محرك التراخيص (M4) ولا يُقبل يدوياً.
 * لا حذف فعلي؛ SoftDeletes شبكة أمان فقط دون أي مسار HTTP حذف.
 *
 * @property string $id
 * @property string $uid
 * @property string $customer_id
 * @property string $product_id
 * @property string $name
 * @property string $status
 * @property string $db_strategy
 * @property string|null $tenant_id
 * @property Carbon|null $activated_at
 * @property Carbon|null $suspended_at
 * @property string|null $suspend_reason
 * @property Carbon|null $maintenance_started_at
 * @property Carbon|null $maintenance_until
 * @property string|null $maintenance_reason
 * @property int $heartbeat_interval_sec
 * @property int $offline_after_missed
 */
class Installation extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    public const STATUSES = ['pending_activation', 'active', 'suspended', 'maintenance', 'expired', 'archived'];

    public const DB_STRATEGIES = ['shared_database', 'database_per_tenant'];

    /**
     * الانتقالات اليدوية المسموحة في M3 — أي انتقال آخر يُرفض خادمياً (خطة التنفيذ §7).
     * expired: تصل إليه آلياً فقط في M4 عند انتهاء الترخيص وفترة السماح،
     * والخروج منه (التجديد) مسار M4 أيضاً؛ مُدرجة هنا لاكتمال آلة الحالة §6.1.
     */
    public const TRANSITIONS = [
        'pending_activation' => ['active', 'archived'],
        'active' => ['suspended', 'maintenance', 'archived'],
        'suspended' => ['active', 'archived'],
        'maintenance' => ['active', 'archived'],
        'expired' => ['active', 'archived'],
        'archived' => [],
    ];

    protected $fillable = [
        'name',
        'db_strategy',
        'tenant_id',
        'heartbeat_interval_sec',
        'offline_after_missed',
        'notes',
    ];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<InstallationCredential, $this>
     */
    public function credentials(): HasMany
    {
        return $this->hasMany(InstallationCredential::class);
    }

    /**
     * @return HasMany<Deployment, $this>
     */
    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    /**
     * مكونات المنتج المثبَّت (لنماذج النشر) — علاقة عبر product_id.
     *
     * @return HasMany<ProductComponent, $this>
     */
    public function productComponents(): HasMany
    {
        return $this->hasMany(ProductComponent::class, 'product_id', 'product_id');
    }

    protected static function newFactory(): Factory
    {
        return InstallationFactory::new();
    }
}
