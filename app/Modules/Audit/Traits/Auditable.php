<?php

namespace App\Modules\Audit\Traits;

use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * يسجل إنشاء/تعديل/حذف النموذج في Audit Log ضمن نفس معاملة الحفظ،
 * مع استثناء الحقول الحساسة المعرّفة في auditExcludedFields() على النموذج.
 */
trait Auditable
{
    public ?array $auditSnapshot = null;

    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            AuditLogger::log(
                'created',
                static::class,
                (string) $model->getKey(),
                null,
                self::auditableAttributes($model->getAttributes()),
            );
        });

        static::updating(function (Model $model): void {
            $changes = $model->getDirty();
            $old = [];

            foreach (array_keys($changes) as $field) {
                $old[$field] = $model->getOriginal($field);
            }

            $model->auditSnapshot = ['old' => $old, 'new' => $changes];
        });

        static::updated(function (Model $model): void {
            $snapshot = $model->auditSnapshot ?? ['old' => [], 'new' => []];
            $model->auditSnapshot = null;

            if ($snapshot['old'] === [] && $snapshot['new'] === []) {
                return;
            }

            AuditLogger::log(
                'updated',
                static::class,
                (string) $model->getKey(),
                self::auditableAttributes($snapshot['old']),
                self::auditableAttributes($snapshot['new']),
            );
        });

        static::deleted(function (Model $model): void {
            AuditLogger::log(
                'deleted',
                static::class,
                (string) $model->getKey(),
                self::auditableAttributes($model->getOriginal()),
                null,
            );
        });
    }

    private static function auditableAttributes(array $attributes): array
    {
        $model = new static;
        $excluded = method_exists($model, 'auditExcludedFields') ? $model->auditExcludedFields() : [];

        return array_diff_key($attributes, array_flip($excluded));
    }
}
