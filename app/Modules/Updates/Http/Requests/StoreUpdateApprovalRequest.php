<?php

namespace App\Modules\Updates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب موافقة عميل على تحديث — M9 (خطة التنفيذ §8-M9: موافقة العميل شرط قبل التنفيذ).
 * الفحص النهائي (إصدار منشور، نشر للمكون، أحدث دلالياً، لا تكرار) في
 * RequestUpdateApprovalAction.
 */
final class StoreUpdateApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('updates.request');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'installation_id' => ['required', 'string', 'size:26'],
            'release_id' => ['required', 'string', 'size:26'],
        ];
    }
}
