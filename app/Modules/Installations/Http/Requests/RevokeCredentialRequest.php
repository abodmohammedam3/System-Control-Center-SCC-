<?php

namespace App\Modules\Installations\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RevokeCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('credentials.revoke');
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
