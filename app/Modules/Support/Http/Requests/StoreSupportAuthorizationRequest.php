<?php

namespace App\Modules\Support\Http\Requests;

use App\Modules\Support\Models\SupportSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * إنشاء تفويض مسبق — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §3):
 * مجموعة جزئية من Scopes المغلقة + مدة صالحة مستقبلية + مرجع موثق لجهة العميل
 * المانحة. التفعيل الكلي عبر إعداد support_preauthorization_enabled.
 */
final class StoreSupportAuthorizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('support.authorizations.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'string', 'exists:installations,id'],
            'scopes' => ['required', 'array', 'min:1', 'max:'.count(SupportSession::SCOPES)],
            'scopes.*' => ['required', 'string', 'in:'.implode(',', SupportSession::SCOPES)],
            'valid_until' => ['required', 'date', 'after:now'],
            'customer_ref' => ['required', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'scopes.*.in' => __('support.invalid_scopes'),
            'valid_until.after' => __('support.valid_until_past'),
        ];
    }
}
