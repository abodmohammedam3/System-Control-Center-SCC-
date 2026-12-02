<?php

namespace App\Modules\Products\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('products.create');
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:products,code'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'current_version' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => __('products.code_format'),
        ];
    }

    /**
     * توحيد الكود: أحرف كبيرة وشرطات سفلية.
     */
    protected function prepareForValidation(): void
    {
        $code = trim((string) $this->input('code'));

        if ($code !== '') {
            $this->merge(['code' => mb_strtoupper($code)]);
        }
    }
}
