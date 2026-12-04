<?php

namespace App\Modules\Monitoring\Models;

use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * سجل Heartbeat وارد من Connector — جدول كبير مع سياسة احتفاظ (خطة التنفيذ §4.10/§11).
 * كل صف عملية وصول مستقلة؛ حالات الاتصال المشتقة تُسجَّل في connection_status_history.
 *
 * @property string $id
 * @property string $installation_id
 * @property string|null $deployment_id
 * @property Carbon $received_at
 * @property string|null $app_version
 * @property string|null $connector_version
 * @property string $health
 * @property array|null $metrics
 * @property string|null $ip
 */
class Heartbeat extends Model
{
    use HasUlids;

    /** السجل إلحاقي — received_at تحمل الزمن؛ لا أعمدة created_at/updated_at. */
    public $timestamps = false;

    public const HEALTH_STATUSES = ['ok', 'degraded'];

    /** حد حجم المقاييس (UTF-8) — يُفرض في التحقق قبل الكتابة (§5: metrics JSON محدود الحجم). */
    public const MAX_METRICS_JSON_BYTES = 4096;

    protected $fillable = [
        'installation_id',
        'deployment_id',
        'received_at',
        'app_version',
        'connector_version',
        'health',
        'metrics',
        'ip',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'metrics' => 'array',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<Deployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }
}
