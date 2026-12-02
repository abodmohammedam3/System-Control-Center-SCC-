<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetInstallationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('installations.archive');
    }

    public function rules(): array
    {
        return [
            // expired تديرها آلياً آلة التراخيص في M4 — لا انتقال يدوي إليها
            'status' => ['required', 'string', Rule::in(['active', 'suspended', 'maintenance', 'archived'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'maintenance_until' => ['nullable', 'date', 'after:now'],
        ];
    }
}
