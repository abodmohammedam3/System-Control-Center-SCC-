<?php

namespace App\Modules\Products\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('features.create');
    }

    public function rules(): array
    {
        return [
            // مفتاح ثابت بصيغة slug صغيرة (يُستخدم لاحقاً في التراخيص الموقعة M4)
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_.-]*$/'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'default_enabled' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'key.regex' => __('products.feature_key_format'),
        ];
    }
}
