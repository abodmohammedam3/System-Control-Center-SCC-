<?php

namespace App\Modules\Customers\Http\Requests;

use App\Models\User;
use App\Modules\Customers\Models\CustomerContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * إنشاء/تعديل جهة اتصال — صلاحية customers.update تفرض أن جهات الاتصال جزء من إدارة العميل.
 */
class CustomerContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('customers.update');
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(CustomerContact::TYPES)],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'title' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
