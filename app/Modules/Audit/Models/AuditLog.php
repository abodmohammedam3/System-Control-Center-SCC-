<?php

namespace App\Modules\Audit\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * سجل تدقيق للإلحاق فقط (Append-only).
 * أي محاولة تحديث أو حذف عبر Eloquent ترمي استثناءً؛ ولا يوجد أي مسار HTTP يعدّله.
 * حماية مستوى مستخدم قاعدة البيانات (منع UPDATE/DELETE) تُوثَّق في RUNBOOK للإنتاج.
 */
class AuditLog extends Model
{
    // لا طوابع Laravel تلقائية — زمن الحدث في occurred_at يُضبط صراحةً عند الإلحاق.
    public $timestamps = false;

    protected $fillable = [
        'occurred_at',
        'actor_type',
        'actor_id',
        'support_session_id',
        'action',
        'entity_type',
        'entity_id',
        'old_values',
        'new_values',
        'context',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'old_values' => 'array',
            'new_values' => 'array',
            'context' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \RuntimeException('audit_logs is append-only: updates are not permitted.');
        });

        static::deleting(function () {
            throw new \RuntimeException('audit_logs is append-only: deletes are not permitted.');
        });
    }
}
