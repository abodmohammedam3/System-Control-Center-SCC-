<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('installations.create');
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'string', 'exists:customers,id'],
            'product_id' => ['required', 'string', 'exists:products,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'db_strategy' => ['required', 'string', Rule::in(Installation::DB_STRATEGIES)],
            'tenant_id' => ['nullable', 'string', 'max:100'],
            // القيم الافتراضية §4.10 (300 ثانية / 3 فواصل) تُطبق في CreateInstallationAction عند الإغفال
            'heartbeat_interval_sec' => ['nullable', 'integer', 'min:60', 'max:3600'],
            'offline_after_missed' => ['nullable', 'integer', 'min:1', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'heartbeat_interval_sec.min' => __('installations.heartbeat_min'),
            'heartbeat_interval_sec.max' => __('installations.heartbeat_max'),
        ];
    }
}
