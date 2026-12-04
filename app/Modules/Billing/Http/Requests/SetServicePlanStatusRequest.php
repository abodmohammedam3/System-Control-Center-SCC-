<?php

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * تغيير حالة خطة الخدمة — السبب إلزامي للانتقالات الناجحة (نمط المراحل السابقة).
 */
final class SetServicePlanStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,retired'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
