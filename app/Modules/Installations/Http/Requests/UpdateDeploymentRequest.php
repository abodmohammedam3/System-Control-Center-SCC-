<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use App\Modules\Installations\Models\Deployment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeploymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('deployments.update');
    }

    public function rules(): array
    {
        return [
            'component_id' => ['required', 'string', 'exists:product_components,id'],
            'hosting_type' => ['required', 'string', Rule::in(Deployment::HOSTING_TYPES)],
            'isolation' => ['required', 'string', Rule::in(Deployment::ISOLATIONS)],
            'base_url' => ['nullable', 'string', 'max:255', 'url'],
            'version' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
