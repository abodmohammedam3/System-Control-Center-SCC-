<?php

namespace App\Modules\Installations\Http\Requests;

use App\Connector\Actions\QueueConnectorCommandAction;
use App\Connector\Models\ConnectorCommand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * تحقق طلب أمر Connector من الإدارة — القائمة البيضاء المغلقة (§7.4):
 * النوع من ConnectorCommand::TYPES حصراً، والحمولة JSON بيانات وصفية ≤ 4KB.
 */
final class StoreCommandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('commands.create');
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:'.implode(',', ConnectorCommand::TYPES)],
            'payload' => ['nullable', 'string', 'max:4000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $payload = $this->input('payload');

            if (is_string($payload) && trim($payload) !== '') {
                $decoded = json_decode($payload, true);

                if (! is_array($decoded)) {
                    $validator->errors()->add('payload', __('connector.invalid_payload_json'));

                    return;
                }

                $encoded = (string) json_encode($decoded, JSON_UNESCAPED_UNICODE);

                if (strlen($encoded) > QueueConnectorCommandAction::MAX_PAYLOAD_JSON_BYTES) {
                    $validator->errors()->add('payload', __('connector.command_payload_too_large'));
                }

                // إعادة تعبئة بصيغة مصفوفة يستهلكها الـ Action مباشرة
                $this->merge(['payload' => $decoded]);
            } else {
                $this->merge(['payload' => null]);
            }
        });
    }
}
