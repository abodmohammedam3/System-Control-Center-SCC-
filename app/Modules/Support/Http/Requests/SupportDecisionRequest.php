<?php

namespace App\Modules\Support\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * قرار العميل على رابط الموافقة — M8 (مواصفات البناء §7.6): قبول أو رفض فقط.
 * التحقق النهائي للرمز والتوقيع والأحادية في DecideSessionApprovalAction.
 */
final class SupportDecisionRequest extends FormRequest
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
