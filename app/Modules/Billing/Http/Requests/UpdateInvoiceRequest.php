<?php

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * تعديل فاتورة مسودة — بنود وإعدادات فقط (الصرف يجعلها وثيقة غير قابلة للتعديل).
 */
final class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subscription_id' => ['sometimes', 'nullable', 'string', 'exists:subscriptions,id'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:300'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'items.*.discount' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'items.*.tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'items.*.service_plan_id' => ['sometimes', 'nullable', 'string', Rule::exists('service_plans', 'id')],
        ];
    }
}
