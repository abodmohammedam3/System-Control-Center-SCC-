<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\CustomerContact;
use Illuminate\Support\Facades\DB;

/**
 * حذف جهة اتصال — Soft Delete فقط (شبكة أمان)، ضمن صلاحية customers.update.
 * حذف جهة الاتصال لا يمس أي سجل تاريخي للعميل نفسه.
 */
final class DeleteCustomerContactAction
{
    public function __invoke(User $actor, CustomerContact $contact, string $reason): void
    {
        DB::transaction(function () use ($actor, $contact, $reason): void {
            $snapshot = $contact->only(['customer_id', 'type', 'name', 'title', 'email', 'phone']);

            $contact->delete();

            AuditLogger::log('customers.contacts.deleted', CustomerContact::class, (string) $contact->id, $snapshot, null, [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);
        });
    }
}
