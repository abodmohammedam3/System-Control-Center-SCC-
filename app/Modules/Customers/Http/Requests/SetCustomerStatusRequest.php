<?php

namespace App\Modules\Customers\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetCustomerStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('customers.archive');
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['active', 'disabled', 'archived'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
