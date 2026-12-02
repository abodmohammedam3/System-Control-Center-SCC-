<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInstallationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('installations.update');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'db_strategy' => ['required', 'string', Rule::in(Installation::DB_STRATEGIES)],
            'tenant_id' => ['nullable', 'string', 'max:100'],
            'heartbeat_interval_sec' => ['required', 'integer', 'min:60', 'max:3600'],
            'offline_after_missed' => ['required', 'integer', 'min:1', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
