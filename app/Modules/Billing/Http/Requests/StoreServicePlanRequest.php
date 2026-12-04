<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\ServicePlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * إنشاء خطة خدمة — تسعير المنتجات والخدمات (خطة التنفيذ §4.6-1).
 */
final class StoreServicePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:service_plans,code'],
            'name' => ['required', 'string', 'max:150'],
            'product_id' => ['sometimes', 'nullable', 'string', 'exists:products,id'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', 'alpha'],
            'billing_period' => ['required', Rule::in(ServicePlan::BILLING_PERIODS)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
