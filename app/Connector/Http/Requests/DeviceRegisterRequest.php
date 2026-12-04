<?php

namespace App\Connector\Http\Requests;

use App\Modules\Devices\Models\Device;
use Illuminate\Foundation\Http\FormRequest;

/**
 * تحقق POST /devices/register — تسجيل جهاز (خطة التنفيذ §4.11، مواصفات البناء §7.3):
 * device_uid إلزامي بحد طول، النوع من القائمة المغلقة الستة، بيانات التعريف
 * اختيارية محدودة الطول. app_user_ref مرجع اختياري نصي من جهة العميل —
 * تقليل جمع البيانات الشخصية (§4.11): نص واحد فقط بلا حقول شخصية مفتوحة.
 */
final class DeviceRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'device_uid' => ['required', 'string', 'min:1', 'max:'.Device::MAX_UID_LENGTH],
            'type' => ['required', 'string', 'in:'.implode(',', Device::TYPES)],
            'os_name' => ['nullable', 'string', 'max:100'],
            'os_version' => ['nullable', 'string', 'max:50'],
            'app_version' => ['nullable', 'string', 'max:50'],
            'app_user_ref' => ['nullable', 'string', 'max:191'],
        ];
    }
}
