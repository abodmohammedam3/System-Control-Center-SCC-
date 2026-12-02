<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerContact;
use Illuminate\Support\Facades\DB;

/**
 * إضافة جهة اتصال لعميل (قانونية/تجارية/أخرى) — ضمن صلاحية customers.update.
 * العميل وجهة الاتصال والتدقيق ذرّية في معاملة واحدة.
 */
final class AddCustomerContactAction
{
    public function __invoke(User $actor, Customer $customer, array $data): CustomerContact
    {
        $contact = DB::transaction(function () use ($actor, $customer, $data): CustomerContact {
            $contact = $customer->contacts()->create([
                'type' => $data['type'],
                'name' => $data['name'],
                'title' => $data['title'] ?? null,
                'email' => isset($data['email']) && filled($data['email']) ? mb_strtolower((string) $data['email']) : null,
                'phone' => $data['phone'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::log('customers.contacts.created', CustomerContact::class, (string) $contact->id, null, [
                'customer_id' => (string) $customer->id,
                'type' => $contact->type,
                'name' => $contact->name,
                'email' => $contact->email,
            ], null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $contact;
        });

        return $contact;
    }
}
