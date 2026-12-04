<?php

namespace App\Connector\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب تسجيل حدث دعم من القناة — M8 (مواصفات البناء §7.3).
 * التفاصيل بيانات وصفية محدودة (خريطة نص/أرقام ≤ 1KB) — لا نصوص تنفيذية ولا محتوى سجلات.
 */
final class SupportEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // المصادقة والربط بالتثبيت في وسيط connector.auth
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'max:60'],
            'detail' => ['nullable', 'array', 'max:12'],
            'detail.*' => ['string', 'max:200'],
        ];
    }
}
