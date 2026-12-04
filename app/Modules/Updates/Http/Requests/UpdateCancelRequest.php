<?php

namespace App\Modules\Updates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * سبب إلزامي لإلغاء طلب موافقة تحديث — M9. كل عملية حساسة موثقة بسبب واضح
 * في Audit (خطة التنفيذ §0.1-11).
 */
final class UpdateCancelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('updates.request');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
