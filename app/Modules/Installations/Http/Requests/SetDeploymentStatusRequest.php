<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetDeploymentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('deployments.archive');
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['deployed', 'degraded', 'offline', 'decommissioned'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
