<?php

namespace App\Modules\Licensing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * سبب إلزامي لكل انتقال حساس: تعليق/إبطال/استئناف (خطة التنفيذ §7).
 */
final class LicenseReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
