<?php

namespace App\Modules\Licensing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * إصدار ترخيص جديد لتثبيت — تحقق مركزي (خطة التنفيذ §0.1-16، مواصفات البناء §8).
 * القواعد الدلالية (نهاية بعد البداية، السماح 0..30) تفرض أيضًا خادميًا في Action.
 */
final class StoreLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            // 7 أيام افتراضيًا (خطة التنفيذ §4.5) — سقف 30 لمنع السماح غير المنضبط
            'grace_period_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:30'],
            'max_devices' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'max_users' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /** حدود الاستخدام من المدخلات — المفاتيح المجهولة تُسقط. */
    public function limits(): ?array
    {
        $maxDevices = $this->input('max_devices');
        $maxUsers = $this->input('max_users');

        if ($maxDevices === null && $maxUsers === null) {
            return null;
        }

        return [
            'max_devices' => $maxDevices !== null && $maxDevices !== '' ? (int) $maxDevices : null,
            'max_users' => $maxUsers !== null && $maxUsers !== '' ? (int) $maxUsers : null,
        ];
    }
}
