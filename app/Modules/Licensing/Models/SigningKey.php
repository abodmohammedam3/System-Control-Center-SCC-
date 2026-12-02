<?php

namespace App\Modules\Licensing\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * مفتاح توقيع التراخيص Ed25519 (خطة التنفيذ §4.8):
 * - المفتاح الخاص يبقى في SCC فقط، مشفرًا في السكون (encrypted cast)،
 *   ولا يظهر في أي استجابة HTTP أو سجل Audit (AuditLogger ينقّح المفاتيح).
 * - المفتاح العام hex يوزَّع مع حزمة Connector للتحقق المحلي.
 * - kid يدعم التدوير: المفاتيح المتقاعدة تبقى صالحة للتحقق فقط (status=retired).
 * - لا حذف إطلاقًا (بلا SoftDeletes): حذف مفتاح يكسر التحقق من الرموز القديمة —
 *   الاعتقاد فقط (retired) هو المسار الوحيد.
 * لا إنشاء مباشر عبر HTTP — يُتولد عبر SigningKeyService فقط.
 *
 * @property string $id
 * @property string $kid
 * @property string $algorithm
 * @property string $public_key_hex
 * @property string $private_key_encrypted
 * @property string $status
 * @property Carbon|null $rotated_at
 * @property Carbon|null $retired_at
 * @property Carbon|null $created_at
 */
class SigningKey extends Model
{
    use HasUlids;

    public const STATUSES = ['active', 'retired'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'private_key_encrypted' => 'encrypted',
            'rotated_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    /** المفتاح العام كبايتات خام 32 (للتحقق). */
    public function publicKeyBytes(): string
    {
        return (string) hex2bin($this->public_key_hex);
    }

    /** المفتاح الخاص كبايتات خام 32 (للتوقيع فقط — لا يُعرض ولا يُسجل). */
    public function privateKeyBytes(): string
    {
        return (string) hex2bin($this->private_key_encrypted);
    }

    /** المفتاح العام بصيغة base64url للتوزيع مع Connector. */
    public function publicKeyBase64Url(): string
    {
        return rtrim(strtr(base64_encode($this->publicKeyBytes()), '+/', '-_'), '=');
    }

    /**
     * المفاتيح النشطة.
     *
     * @param  Builder<SigningKey>  $query
     * @return Builder<SigningKey>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
