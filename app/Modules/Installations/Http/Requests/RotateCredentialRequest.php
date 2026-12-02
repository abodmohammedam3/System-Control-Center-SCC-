<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RotateCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('credentials.create');
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
