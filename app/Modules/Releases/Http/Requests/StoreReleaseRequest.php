<?php

namespace App\Modules\Releases\Http\Requests;

use App\Modules\Releases\Models\Release;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب تسجيل إصدار — M9 (خطة التنفيذ §4.13/§8-M9). التحقق النهائي
 * (الصيغة الدلالية، تفرد الإصدار، checksum مع الرابط) في CreateReleaseAction.
 */
final class StoreReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('releases.create');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'string', 'size:26'],
            'component_id' => ['required', 'string', 'size:26'],
            'version' => ['required', 'string', 'max:50'],
            'channel' => ['required', 'string', Rule::in(Release::CHANNELS)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_mandatory' => ['required', 'boolean'],
            'mandatory_after' => ['nullable', 'date', 'after:now'],
            'download_url' => ['nullable', 'string', 'max:500'],
            'checksum_sha256' => ['nullable', 'string', 'max:64'],
        ];
    }
}
