<?php

namespace App\Modules\Devices\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * سبب إلزامي لحظر/فك حظر جهاز (خطة التنفيذ §8-M7، مواصفات البناء §9.2:
 * «حظر/فك حظر بسبب إلزامي»، §6.3 فك الحظر بصلاحية خاصة).
 */
final class DeviceReasonRequest extends FormRequest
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
