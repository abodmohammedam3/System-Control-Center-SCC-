<?php

namespace App\Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * تجديد اشتراك بمدة بالأيام.
 */
final class RenewSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'license_id' => ['sometimes', 'nullable', 'string', 'exists:licenses,id'],
            'external_ref' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
