<?php

namespace App\Connector\Models;

use App\Modules\Installations\Models\Installation;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * أمر Connector من القائمة البيضاء المغلقة (خطة التنفيذ §4.7، مواصفات البناء §7.4):
 * - الأنواع المسموحة في ConnectorCommand::TYPES فقط — أي نوع آخر يُرفض عند الإنشاء
 *   ويتجاهله Connector عند الاستلام. لا يحمل أي أمر نصاً قابلاً للتنفيذ.
 * - الآلة: pending → delivered → succeeded/failed، وexpired للمعلق بعد المهلة.
 * - الأوامر Idempotent: إعادة تقرير نتيجة أمر نهائي تعيد حالته دون تغيير أو ازدواج.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $type
 * @property array|null $payload
 * @property string $status
 * @property string|null $idempotency_key
 * @property int|null $created_by
 * @property Carbon|null $delivered_at
 * @property array|null $result
 * @property Carbon|null $result_at
 * @property Carbon|null $expires_at
 */
class ConnectorCommand extends Model
{
    use HasUlids;

    /** القائمة البيضاء المغلقة — §7.4. لا admin_all ولا execute_command ولا نصوص تنفيذية. */
    public const TYPES = [
        'refresh_license',
        'send_diagnostics_snapshot',
        'enter_maintenance',
        'exit_maintenance',
        'check_for_update',
        'revoke_local_credentials',
        'end_support_session',
    ];

    public const STATUSES = ['pending', 'delivered', 'succeeded', 'failed', 'expired'];

    /** حالات قابلة للإسحاب (يستلمها Connector). */
    public const DELIVERABLE_STATUSES = ['pending', 'delivered'];

    /** الحالات النهائية — نتيجتها موثقة ولا تُغيَّر. */
    public const TERMINAL_STATUSES = ['succeeded', 'failed', 'expired'];

    protected $fillable = [
        'installation_id',
        'type',
        'payload',
        'status',
        'idempotency_key',
        'created_by',
        'delivered_at',
        'result',
        'result_at',
        'expires_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'result' => 'array',
        'delivered_at' => 'datetime',
        'result_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }
}
