<?php

namespace App\Modules\Monitoring\Models;

use App\Modules\Installations\Models\Installation;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * تاريخ حالة الاتصال — صف جديد عند كل تحول فقط (مواصفات البناء §6.5):
 * never_connected → online ⇄ offline. الصف الجاري له to_at = null،
 * وكل تحول يغلق الصف السابق بضبط to_at. احتفاظ سنتان مع سياسة التنظيف المجدول.
 *
 * @property string $id
 * @property string $installation_id
 * @property string $status
 * @property Carbon $from_at
 * @property Carbon|null $to_at
 */
class ConnectionStatusHistory extends Model
{
    use HasUlids;

    /** السجل إلحاقي — from_at/to_at تحمل الزمن؛ لا أعمدة created_at/updated_at. */
    public $timestamps = false;

    protected $table = 'connection_status_history';

    public const STATUSES = ['never_connected', 'online', 'offline'];

    protected $fillable = [
        'installation_id',
        'status',
        'from_at',
        'to_at',
    ];

    protected $casts = [
        'from_at' => 'datetime',
        'to_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }
}
