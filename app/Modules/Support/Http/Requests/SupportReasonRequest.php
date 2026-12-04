<?php

namespace App\Modules\Support\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * سبب إلزامي للإنهاء اليدوي الإداري — M8 (مواصفات البناء §9.2: الإنهاء اليدوي).
 * كل عملية حساسة موثقة بسبب واضح في Audit (خطة التنفيذ §0.1-11).
 */
final class SupportReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // الصلاحية على مستوى المسار/الإجراء
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
