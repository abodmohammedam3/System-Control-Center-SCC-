<?php

namespace App\Modules\Licensing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * تجديد أو تمديد ترخيص — المدة بالأيام ضمن حدود مسجلة.
 */
final class RenewExtendLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'duration_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
