<?php

namespace App\Modules\Products\Http\Requests;

use App\Models\User;
use App\Modules\Products\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('products.update');
    }

    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        $codeRules = ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'];

        // الكود قابل للتعديل على المنتج المسودة فقط (انظر UpdateProductAction)
        if ($product !== null && $product->status === 'draft') {
            $codeRules[] = Rule::unique('products', 'code')->ignore($product);
        }

        return [
            'code' => $codeRules,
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

    protected function prepareForValidation(): void
    {
        $code = trim((string) $this->input('code'));

        if ($code !== '') {
            $this->merge(['code' => mb_strtoupper($code)]);
        }
    }
}
