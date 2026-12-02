<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use Illuminate\Validation\ValidationException;

/**
 * تغيير حالة العميل عبر آلة الحالة فقط (خطة التنفيذ §7):
 * active → disabled/archived، disabled → active/archived، archived نهائي.
 * أي انتقال غير مسجل يُرفض خادميًا، والسبب إلزامي، والانتقال يُسجَّل في Audit.
 */
final class SetCustomerStatusAction
{
    public function __invoke(User $actor, Customer $customer, string $status, string $reason): Customer
    {
        if (! in_array($status, Customer::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => __('customers.invalid_status'),
            ]);
        }

        $old = $customer->status;

        if (! in_array($status, Customer::TRANSITIONS[$old], true)) {
            // انتقال غير مسجل — يرفض ويُسجل كمحاولة
            AuditLogger::log('customers.status_rejected', Customer::class, (string) $customer->id, [
                'status' => $old,
            ], [
                'attempted' => $status,
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent());

            throw ValidationException::withMessages([
                'status' => __('customers.invalid_transition', ['from' => $old, 'to' => $status]),
            ]);
        }

        $customer->forceFill(['status' => $status])->save();

        AuditLogger::log('customers.status_changed', Customer::class, (string) $customer->id, [
            'status' => $old,
        ], [
            'status' => $status,
        ], [
            'reason' => $reason,
        ], request()?->ip(), request()?->userAgent());

        return $customer;
    }
}
