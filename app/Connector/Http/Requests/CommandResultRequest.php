<?php

namespace App\Connector\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * تحقق POST /commands/{id}/result — تقرير نتيجة أمر:
 * الحالة النهائية succeeded/failed فقط، وresult بيانات وصفية مختصرة ≤ 4KB.
 */
final class CommandResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:succeeded,failed'],
            'result' => ['nullable', 'array', 'max:20'],
            'result.*' => ['max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $result = $this->input('result');

            if (is_array($result)) {
                $encoded = (string) json_encode($result, JSON_UNESCAPED_UNICODE);

                if (strlen($encoded) > 4096) {
                    $validator->errors()->add('result', __('connector.command_result_too_large'));
                }
            }
        });
    }
}
