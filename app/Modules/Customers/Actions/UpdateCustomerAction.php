<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;

/**
 * تعديل بيانات العميل الأساسية. الحالة تُغيَّر فقط عبر SetCustomerStatusAction.
 */
final class UpdateCustomerAction
{
    public function __invoke(User $actor, Customer $customer, array $data): Customer
    {
        $old = $customer->only(['name', 'legal_name', 'contact_name', 'email', 'phone', 'country', 'notes']);

        // البريد الفارغ يُطبع إلى null بدلاً من تركه سلسلة فارغة
        $newEmail = array_key_exists('email', $data)
            ? (filled($data['email']) ? mb_strtolower((string) $data['email']) : null)
            : $customer->email;

        $customer->fill([
            'name' => $data['name'] ?? $customer->name,
            'legal_name' => array_key_exists('legal_name', $data) ? $data['legal_name'] : $customer->legal_name,
            'contact_name' => array_key_exists('contact_name', $data) ? $data['contact_name'] : $customer->contact_name,
            'email' => $newEmail,
            'phone' => array_key_exists('phone', $data) ? $data['phone'] : $customer->phone,
            'country' => array_key_exists('country', $data) ? $data['country'] : $customer->country,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $customer->notes,
        ])->save();

        $new = $customer->only(['name', 'legal_name', 'contact_name', 'email', 'phone', 'country', 'notes']);

        AuditLogger::log('customers.updated', Customer::class, (string) $customer->id, $old, $new, null, request()?->ip(), request()?->userAgent());

        return $customer;
    }
}
