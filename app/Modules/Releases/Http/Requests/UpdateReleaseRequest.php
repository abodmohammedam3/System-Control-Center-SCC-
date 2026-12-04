<?php

namespace App\Modules\Releases\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * طلب تعديل إصدار — M9. حدود التعديل (draft كامل / released إلزامية وملاحظات
 * فقط / withdrawn ممنوع) تفرض خادمياً في UpdateReleaseAction.
 */
final class UpdateReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('releases.update');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['sometimes', 'required', 'string', 'max:50'],
            'channel' => ['sometimes', 'required', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_mandatory' => ['sometimes', 'required', 'boolean'],
            'mandatory_after' => ['nullable', 'date'],
            'download_url' => ['nullable', 'string', 'max:500'],
            'checksum_sha256' => ['nullable', 'string', 'max:64'],
        ];
    }
}
