<?php

namespace App\Connector\Http\Requests;

use App\Modules\Monitoring\Models\Heartbeat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * تحقق POST /heartbeat — النبضة الدورية (مواصفات البناء §7.3):
 * health محصورة، والمقاييس JSON محدود الحجم (≤ 4KB) قبل أي كتابة.
 */
final class HeartbeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'connector_version' => ['nullable', 'string', 'max:50'],
            'app_version' => ['nullable', 'string', 'max:50'],
            'health' => ['required', 'string', 'in:'.implode(',', Heartbeat::HEALTH_STATUSES)],
            'metrics' => ['nullable', 'array', 'max:30'],
            'metrics.*' => ['max:500'],
            'license_kid' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $metrics = $this->input('metrics');

            if (is_array($metrics)) {
                $encoded = (string) json_encode($metrics, JSON_UNESCAPED_UNICODE);

                if (strlen($encoded) > Heartbeat::MAX_METRICS_JSON_BYTES) {
                    $validator->errors()->add('metrics', __('connector.metrics_too_large'));
                }
            }
        });
    }
}
