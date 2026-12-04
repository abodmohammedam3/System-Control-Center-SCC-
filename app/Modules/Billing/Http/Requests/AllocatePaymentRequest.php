<?php

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * توزيع دفعة على فاتورة — قيود المبلغ تفرض في الخدمة (المتاح والرصيد).
 */
final class AllocatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'invoice_id' => ['required', 'string', 'exists:invoices,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
        ];
    }
}
