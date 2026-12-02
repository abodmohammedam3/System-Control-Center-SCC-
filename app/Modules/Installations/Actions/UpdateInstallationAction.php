<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use Illuminate\Validation\ValidationException;

/**
 * تعديل بيانات التثبيت — يتطلب صلاحية installations.update.
 * العميل والمنتج المرتبطان لا يتغيران بعد الإنشاء (الارتباط تاريخي ثابت)؛
 * التعديل يشمل الاسم والاستراتيجية ومعاملات Heartbeat والملاحظات.
 * عند اختيار database_per_tenant يصبح tenant_id مطلوباً (معرف وصفي لنظام العميل).
 */
final class UpdateInstallationAction
{
    public function __invoke(User $actor, Installation $installation, array $data): Installation
    {
        $old = $installation->only(['name', 'db_strategy', 'tenant_id', 'heartbeat_interval_sec', 'offline_after_missed', 'notes']);

        $dbStrategy = $data['db_strategy'];
        $tenantId = $dbStrategy === 'database_per_tenant' ? ($data['tenant_id'] ?? null) : null;

        if ($dbStrategy === 'database_per_tenant' && ($tenantId === null || trim((string) $tenantId) === '')) {
            throw ValidationException::withMessages([
                'tenant_id' => __('installations.tenant_id_required'),
            ]);
        }

        $installation->forceFill([
            'name' => $data['name'],
            'db_strategy' => $dbStrategy,
            'tenant_id' => $tenantId,
            'heartbeat_interval_sec' => (int) $data['heartbeat_interval_sec'],
            'offline_after_missed' => (int) $data['offline_after_missed'],
            'notes' => $data['notes'] ?? null,
        ])->save();

        $new = $installation->only(['name', 'db_strategy', 'tenant_id', 'heartbeat_interval_sec', 'offline_after_missed', 'notes']);

        AuditLogger::log('installations.updated', Installation::class, (string) $installation->id, $old, $new, [
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $installation;
    }
}
