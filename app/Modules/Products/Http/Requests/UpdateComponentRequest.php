<?php

namespace App\Modules\Products\Http\Requests;

use App\Models\User;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('components.update');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'type' => ['required', 'string', Rule::in(ProductComponent::TYPES)],
            'is_required' => ['nullable', 'boolean'],
            'current_version' => ['nullable', 'string', 'max:50'],
        ];
    }
}
