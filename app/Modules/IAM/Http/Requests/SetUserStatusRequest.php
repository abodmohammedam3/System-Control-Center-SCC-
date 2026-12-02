<?php

namespace App\Modules\IAM\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class SetUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('users.disable');
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,disabled'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
