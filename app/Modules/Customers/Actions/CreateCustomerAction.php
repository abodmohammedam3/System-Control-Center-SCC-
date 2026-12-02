<?php

namespace App\Modules\Customers\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;

/**
 * إنشاء عميل جديد — يتطلب صلاحية customers.create (تُفحص في الوسيط والـ FormRequest).
 * الحالة الابتدائية دائماً active. العملية تُسجَّل في Audit.
 */
final class CreateCustomerAction
{
    public function __invoke(User $actor, array $data): Customer
    {
        $customer = Customer::query()->create([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'contact_name' => $data['contact_name'] ?? null,
            'email' => isset($data['email']) ? mb_strtolower($data['email']) : null,
            'phone' => $data['phone'] ?? null,
            'country' => $data['country'] ?? null,
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
        ]);

        AuditLogger::log('customers.created', Customer::class, (string) $customer->id, null, [
            'name' => $customer->name,
            'legal_name' => $customer->legal_name,
            'email' => $customer->email,
            'status' => $customer->status,
        ], null, request()?->ip(), request()?->userAgent());

        return $customer;
    }
}
