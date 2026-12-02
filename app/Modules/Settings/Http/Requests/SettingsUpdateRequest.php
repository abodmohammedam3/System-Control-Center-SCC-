<?php

namespace App\Modules\Settings\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class SettingsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('settings.manage');
    }

    /**
     * التحقق التفصيلي (النوع والحدود لكل مفتاح) يجري في SettingsController
     * بناءً على definitions في config/scc.php، لأن القواعد تعتمد على المفتاح.
     */
    public function rules(): array
    {
        return [
            'settings' => ['required', 'array'],
        ];
    }
}
