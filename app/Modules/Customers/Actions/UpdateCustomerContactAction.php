<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\CustomerContact;
use Illuminate\Support\Facades\DB;

/**
 * تعديل جهة اتصال لعميل — ضمن صلاحية customers.update.
 */
final class UpdateCustomerContactAction
{
    public function __invoke(User $actor, CustomerContact $contact, array $data): CustomerContact
    {
        return DB::transaction(function () use ($actor, $contact, $data): CustomerContact {
            $old = $contact->only(['type', 'name', 'title', 'email', 'phone', 'notes']);

            $contact->fill([
                'type' => $data['type'] ?? $contact->type,
                'name' => $data['name'] ?? $contact->name,
                'title' => array_key_exists('title', $data) ? $data['title'] : $contact->title,
                'email' => array_key_exists('email', $data)
                    ? (filled($data['email']) ? mb_strtolower((string) $data['email']) : null)
                    : $contact->email,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $contact->phone,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $contact->notes,
            ])->save();

            $new = $contact->only(['type', 'name', 'title', 'email', 'phone', 'notes']);

            AuditLogger::log('customers.contacts.updated', CustomerContact::class, (string) $contact->id, $old, $new, null, request()?->ip(), request()?->userAgent(), null, $actor);

            return $contact;
        });
    }
}
