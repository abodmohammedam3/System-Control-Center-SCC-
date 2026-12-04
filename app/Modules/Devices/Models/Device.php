<?php

namespace App\Modules\Devices\Models;

use App\Modules\Installations\Models\Installation;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * الجهاز — كيان تابع للتثبيت بمفتاح ULID (SCC-ADR-014، خطة التنفيذ §4.11).
 * Unique على (installation_id, device_uid) — الفريد داخل التثبيت حصراً.
 * آلة الحالة (خطة التنفيذ §7، مواصفات البناء §6.3):
 * active → unregistered (إعادة التسجيل ممكنة ما لم تُتجاوز الحدود)،
 * active ⇄ blocked (فك الحظر بصلاحية خاصة)، unregistered → active
 * عبر إعادة التسجيل فقط. الجهاز المحظور لا يعيد تسجيل نفسه تلقائياً.
 * الانتقالات تمر حصراً عبر Actions في App\Modules\Devices\Actions — أي
 * انتقال غير مدرج يُرفض باستثناء مخصص ويُسجَّل في Audit.
 * لا مسار حذف: إلغاء التسجيل لا يمسح بيانات الجهاز (§4.11).
 *
 * @property string $id
 * @property string $installation_id
 * @property string $device_uid
 * @property string $type
 * @property string|null $os_name
 * @property string|null $os_version
 * @property string|null $app_version
 * @property string|null $app_user_ref
 * @property string $status
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $blocked_at
 * @property string|null $block_reason
 */
class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    use HasUlids;

    /** الحالات الثلاث وفق مواصفات البناء §5/§6.3 — لا حذف فعلي. */
    public const STATUSES = ['active', 'unregistered', 'blocked'];

    /** الأنواع الستة المغلقة (خطة التنفيذ §4.11). */
    public const TYPES = ['android', 'ios', 'windows', 'macos', 'linux', 'web'];

    /**
     * الانتقالات المدرجة حصراً (§6.3):
     * - active → unregistered: إلغاء تسجيل (قناة Connector أو الإدارة).
     * - active → blocked: حظر إداري بسبب إلزامي.
     * - unregistered → active: إعادة تسجيل — بفحص حدود max_devices (FR-LIC-008).
     * - blocked → active: فك الحظر الإداري بصلاحية خاصة — لا إعادة تسجيل ذاتي.
     * أي انتقال آخر يرفض (الجهاز المحظور لا يُلغى تسجيله من القناة، والمحظور
     * لا يعيد تسجيل نفسه — §4.11).
     */
    public const TRANSITIONS = [
        'active' => ['unregistered', 'blocked'],
        'unregistered' => ['active'],
        'blocked' => ['active'],
    ];

    /** أقصى طول مسموح لـ device_uid — يطابق عمود قاعدة البيانات. */
    public const MAX_UID_LENGTH = 191;

    protected $fillable = [
        'device_uid',
        'type',
        'os_name',
        'os_version',
        'app_version',
        'app_user_ref',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'blocked_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /** هل الانتقال المطلوب مُدرج في آلة الحالة §6.3؟ */
    public function canTransitionTo(string $toStatus): bool
    {
        return in_array($toStatus, self::TRANSITIONS[$this->status] ?? [], true);
    }

    protected static function newFactory(): Factory
    {
        return DeviceFactory::new();
    }
}
