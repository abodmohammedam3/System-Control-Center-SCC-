<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء تثبيت (معالج M3) — يتطلب صلاحية installations.create.
 * قاعدة §4.4 المفروضة خادمياً: لا تثبيت لعميل غير نشط أو منتج غير نشط.
 * UID فريد يولَّد هنا (ULID)، والحالة الابتدائية دائماً pending_activation —
 * التفعيل يتطلب تفعيلاً يدوياً من المدير الآن، وسيشترط ترخيصاً صالحاً في M4.
 */
final class CreateInstallationAction
{
    public function __invoke(User $actor, array $data): Installation
    {
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $product = Product::query()->findOrFail($data['product_id']);

        if ($customer->status !== 'active' || $customer->trashed()) {
            throw ValidationException::withMessages([
                'customer_id' => __('installations.customer_not_active'),
            ]);
        }

        if ($product->status !== 'active' || $product->trashed()) {
            throw ValidationException::withMessages([
                'product_id' => __('installations.product_not_active'),
            ]);
        }

        $dbStrategy = $data['db_strategy'] ?? 'shared_database';
        $tenantId = $dbStrategy === 'database_per_tenant' ? ($data['tenant_id'] ?? null) : null;

        $installation = new Installation;
        // forceFill لأن uid ليس mass-assignable — يولَّد هنا فقط من مصدر عشوائي آمن
        $installation->forceFill([
            'uid' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => $data['name'],
            'status' => 'pending_activation',
            'db_strategy' => $dbStrategy,
            'tenant_id' => $tenantId,
            'heartbeat_interval_sec' => (int) ($data['heartbeat_interval_sec'] ?? 300),
            'offline_after_missed' => (int) ($data['offline_after_missed'] ?? 3),
            'notes' => $data['notes'] ?? null,
        ])->save();

        AuditLogger::log('installations.created', Installation::class, (string) $installation->id, null, [
            'uid' => $installation->uid,
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => $installation->name,
            'db_strategy' => $installation->db_strategy,
            'status' => $installation->status,
        ], null, request()?->ip(), request()?->userAgent());

        return $installation;
    }
}
