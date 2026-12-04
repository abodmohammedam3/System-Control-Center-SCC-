<?php

namespace App\Modules\Updates\Models;

use App\Modules\Installations\Models\Deployment;
use App\Modules\Releases\Models\Release;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * تاريخ إصدارات عملية النشر — M9 (§5.3 deployment_release_history).
 * صف عند كل تغيير لإصدار عملية النشر — التغيير الوحيد المسجل هو تقرير
 * succeeded من Connector (لا تعديل يدوي للإصدار خارج القناة — لا تثبيت صامت).
 *
 * @property string $id
 * @property string $deployment_id
 * @property string|null $from_release_id
 * @property string $to_release_id
 * @property string|null $update_report_id
 * @property Carbon $changed_at
 */
class DeploymentReleaseHistory extends Model
{
    use HasUlids;

    /** الجدول المفرد وفق §5.3 — الافتراضي يجمّع histories خطأً. */
    protected $table = 'deployment_release_history';

    protected $fillable = [
        'deployment_id',
        'from_release_id',
        'to_release_id',
        'update_report_id',
        'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Deployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }

    /**
     * @return BelongsTo<Release|null, $this>
     */
    public function fromRelease(): BelongsTo
    {
        return $this->belongsTo(Release::class, 'from_release_id');
    }

    /**
     * @return BelongsTo<Release, $this>
     */
    public function toRelease(): BelongsTo
    {
        return $this->belongsTo(Release::class, 'to_release_id');
    }
}
