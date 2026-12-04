<?php

namespace App\Modules\Support\Http\Requests;

use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب إنشاء جلسة دعم — M8 (خطة التنفيذ §4.12/§8-M8؛ مواصفات البناء §7.6):
 * اختيار الموظف والتثبيت، السبب والمدة والـ Scopes من القائمة المغلقة حصراً.
 * حدود المدة من الإعدادات — الفحص الخادمي النهائي في RequestSupportSessionAction.
 */
final class StoreSupportSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('support.request');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $maxMinutes = max(15, (int) SettingsRepository::get('support_session_max_min', 480));

        return [
            'installation_id' => ['required', 'string', 'exists:installations,id'],
            'agent_id' => ['required', 'integer', 'exists:users,id'],
            'scopes' => ['required', 'array', 'min:1', 'max:'.count(SupportSession::SCOPES)],
            'scopes.*' => ['required', 'string', 'in:'.implode(',', SupportSession::SCOPES)],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'duration' => ['required', 'integer', 'min:15', 'max:'.$maxMinutes],
            'authorization_id' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $maxMinutes = max(15, (int) SettingsRepository::get('support_session_max_min', 480));

        return [
            'scopes.*.in' => __('support.invalid_scopes'),
            'duration.max' => __('support.duration_out_of_range', ['max' => $maxMinutes]),
        ];
    }
}
