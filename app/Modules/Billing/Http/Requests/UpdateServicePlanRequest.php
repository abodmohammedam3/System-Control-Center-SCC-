<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\ServicePlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * تعديل خطة خدمة — الكود ثابت بعد الإنشاء (نمط M2).
 */
final class UpdateServicePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var ServicePlan $plan */
        $plan = $this->route('plan');

        return [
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
