<?php

namespace App\Modules\Support\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * حدث دعم — عملية نُفّذت أثناء جلسة دعم، يبلّغ عنها Connector (§7.3، §7.6).
 * النوع من القائمة المغلقة لكل Scope حصراً — أي نوع آخر أو Scope خارج جلسة يُرفض.
 * كل حدث يُسجَّل أيضاً في audit_logs بـ support_session_id عبر RecordSupportEventAction.
 *
 * @property string $id
 * @property string $session_id
 * @property string $type
 * @property string $scope
 * @property array|null $detail
 * @property string $source
 * @property Carbon $occurred_at
 */
class SupportEvent extends Model
{
    use HasUlids;

    /**
     * القائمة المغلقة لأنواع الأحداث المسموحة لكل Scope (§7.6).
     * لا أحداث لأوامر تنفيذية أو قراءة بيانات تشغيلية.
     *
     * @var array<string, list<string>>
     */
    public const SCOPE_EVENT_TYPES = [
        'view_status' => ['status.viewed'],
        'view_logs_redacted' => ['logs.viewed'],
        'manage_devices' => ['device.unregistered', 'device.blocked'],
        'toggle_maintenance' => ['maintenance.entered', 'maintenance.exited'],
        'manage_features' => ['feature.enabled', 'feature.disabled'],
    ];

    protected $fillable = [
        'session_id',
        'type',
        'scope',
        'detail',
        'source',
        'occurred_at',
    ];

    protected $casts = [
        'detail' => 'array',
        'occurred_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<SupportSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(SupportSession::class, 'session_id');
    }

    /** Scope الذي يغطي نوع الحدث — null لأنواع خارج القائمة المغلقة. */
    public static function scopeForType(string $type): ?string
    {
        foreach (self::SCOPE_EVENT_TYPES as $scope => $types) {
            if (in_array($type, $types, true)) {
                return $scope;
            }
        }

        return null;
    }
}
