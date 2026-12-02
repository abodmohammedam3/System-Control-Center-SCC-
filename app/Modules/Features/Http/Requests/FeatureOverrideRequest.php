<?php

namespace App\Modules\Features\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * تعيين/مسح تجاوز ميزة للتثبيت (FR-FEAT-002).
 * المسح (clear) لا يشترط قيمة enabled؛ التعيين (override) يشترطها.
 */
final class FeatureOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isOverride = $this->routeIs('installations.features.override');

        return [
            'product_feature_id' => ['required', 'string', 'exists:product_features,id'],
            'enabled' => [Rule::requiredIf($isOverride), 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'enabled.required' => __('licensing.feature_enabled_required'),
        ];
    }
}
