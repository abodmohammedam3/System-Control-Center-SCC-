<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * تسجيل دفعة — المرجع الخارجي فريد لمنع تكرار الدفع (خطة التنفيذ §4.6-4).
 */
final class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'string', 'exists:customers,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', 'alpha'],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'external_ref' => ['sometimes', 'nullable', 'string', 'max:100'],
            'paid_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
