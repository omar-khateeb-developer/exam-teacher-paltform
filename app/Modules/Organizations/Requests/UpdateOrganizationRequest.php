<?php

namespace App\Modules\Organizations\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:200'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'default_locale' => ['sometimes', 'in:ar,en'],
            'timezone' => ['sometimes', 'timezone:all'],
            'settings' => ['sometimes', 'array'],
        ];
    }
}
