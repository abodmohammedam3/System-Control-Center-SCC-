<?php

namespace App\Modules\Updates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * قرار العميل على رابط موافقة التحديث — M9: قبول أو رفض فقط.
 * التحقق النهائي للرمز والتوقيع والأحادية في DecideUpdateApprovalAction.
 */
final class UpdateDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // مسار عام موقّع — بلا حساب دخول
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,reject'],
        ];
    }
}
