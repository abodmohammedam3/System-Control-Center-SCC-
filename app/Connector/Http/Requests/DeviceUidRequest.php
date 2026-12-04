<?php

namespace App\Connector\Http\Requests;

use App\Modules\Devices\Models\Device;
use Illuminate\Foundation\Http\FormRequest;

/**
 * تحقق POST /devices/check وPOST /devices/unregister — يتطلب فقط معرف
 * الجهاز (خطة التنفيذ §4.11). الفحص والإلغاء عمليات بجهاز واحد معرفاً.
 */
final class DeviceUidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'device_uid' => ['required', 'string', 'min:1', 'max:'.Device::MAX_UID_LENGTH],
        ];
    }
}
