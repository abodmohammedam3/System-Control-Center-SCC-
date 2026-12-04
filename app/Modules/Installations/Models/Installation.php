<?php

namespace App\Modules\Installations\Models;

use App\Connector\Models\ConnectorCommand;
use App\Modules\Customers\Models\Customer;
use App\Modules\Devices\Models\Device;
use App\Modules\Licensing\Models\License;
use App\Modules\Monitoring\Models\ConnectionStatusHistory;
use App\Modules\Monitoring\Models\Heartbeat;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use Database\Factories\InstallationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property string $connection_status
 * @property Carbon|null $last_heartbeat_at
 * @property string|null $last_seen_ip
 * @property string|null $connector_version
 * @property array|null $connector_components
 * @property array|null $environment_meta
 * @property Carbon|null $handshake_at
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

    /** حالة الاتصال المشتقة (مواصفات البناء §6.5). */
    public const CONNECTION_STATUSES = ['never_connected', 'online', 'offline'];

    protected $casts = [
        'connector_components' => 'array',
        'environment_meta' => 'array',
        'last_heartbeat_at' => 'datetime',
        'handshake_at' => 'datetime',
        'activated_at' => 'datetime',
        'suspended_at' => 'datetime',
        'maintenance_started_at' => 'datetime',
        'maintenance_until' => 'datetime',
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

    /**
     * أجهزة التثبيت (M7) — فريد device_uid داخل التثبيت (§4.11).
     *
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    protected static function newFactory(): Factory
    {
        return InstallationFactory::new();
    }

    /**
     * سجل Heartbeats الواردة (M6).
     *
     * @return HasMany<Heartbeat, $this>
     */
    public function heartbeats(): HasMany
    {
        return $this->hasMany(Heartbeat::class);
    }

    /**
     * تاريخ حالة الاتصال — صف عند كل تحول فقط (M6).
     *
     * @return HasMany<ConnectionStatusHistory, $this>
     */
    public function connectionHistory(): HasMany
    {
        return $this->hasMany(ConnectionStatusHistory::class)->orderByDesc('from_at');
    }

    /**
     * أوامر Connector المستهدفة للتثبيت (M6).
     *
     * @return HasMany<ConnectorCommand, $this>
     */
    public function connectorCommands(): HasMany
    {
        return $this->hasMany(ConnectorCommand::class)->orderByDesc('created_at');
    }

    /**
     * الترخيص الفعّال غير النهائي للتثبيت (draft/active/grace/suspended).
     *
     * @return HasOne<License, $this>
     */
    public function currentLicense(): HasOne
    {
        return $this->hasOne(License::class)
            ->whereIn('status', ['draft', 'active', 'grace', 'suspended'])
            ->orderByDesc('version');
    }

    /** المهلة القصوى بين Heartbeats قبل اعتبار التثبيت offline (مواصفات البناء §6.5). */
    public function offlineAfterSeconds(): int
    {
        return $this->heartbeat_interval_sec * $this->offline_after_missed;
    }
}
