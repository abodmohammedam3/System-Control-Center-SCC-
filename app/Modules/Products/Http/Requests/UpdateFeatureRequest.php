<?php

namespace App\Modules\Products\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('features.update');
    }

    public function rules(): array
    {
        // المفتاح ثابت بعد الإنشاء ولا يُقبل تعديله (خطة التنفيذ §4.3)
        return [
            'key' => ['prohibited'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'default_enabled' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'key.prohibited' => __('products.feature_key_immutable'),
        ];
    }
}
