<?php

namespace App\Connector\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب تقرير تحديث من القناة — M9 (خطة التنفيذ §4.9: POST /updates/report).
 * release_id/component_id معرفان ULID (26) من قائمة available_updates في
 * النبضة؛ الحالة المغلقة started/succeeded/failed؛ error_summary نص وصفي
 * ≤ 2000 حرف — لا محتوى سجلات ولا بيانات تشغيلية (FR-DB-005).
 */
final class UpdateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // المصادقة والربط بالتثبيت في وسيط connector.auth
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'release_id' => ['required', 'string', 'size:26'],
            'component_id' => ['required', 'string', 'size:26'],
            'status' => ['required', 'string', Rule::in(['started', 'succeeded', 'failed'])],
            'error_summary' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
