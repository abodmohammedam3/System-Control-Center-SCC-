<?php

namespace App\Connector\Http\Requests;

use App\Modules\Products\Models\ProductComponent;
use Illuminate\Foundation\Http\FormRequest;

/**
 * تحقق POST /handshake — أول ربط (مواصفات البناء §7.3):
 * components محدودة العدد والحقول، environment مفاتيح مفتوحة لكن قيمها نصية
 * محدودة الطول — والفلترة النهائية للبيئة تتم في RecordHandshakeAction
 * بقائمة مغلقة (ENVIRONMENT_KEYS) لتقليل جمع البيانات (§8).
 */
final class HandshakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // المصادقة عبر وسيط التوقيع — لا جلسة إدارية هنا
    }

    public function rules(): array
    {
        return [
            'connector_version' => ['required', 'string', 'max:50'],
            'components' => ['required', 'array', 'max:20'],
            'components.*.name' => ['required', 'string', 'max:100'],
            'components.*.type' => ['required', 'string', 'in:'.implode(',', ProductComponent::TYPES)],
            'components.*.version' => ['nullable', 'string', 'max:50'],
            'environment' => ['nullable', 'array', 'max:10'],
            'environment.*' => ['string', 'max:255'],
        ];
    }
}
