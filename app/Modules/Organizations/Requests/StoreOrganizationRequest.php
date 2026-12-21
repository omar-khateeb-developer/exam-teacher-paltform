<?php

namespace App\Modules\Organizations\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:120', 'alpha_dash', 'unique:organizations,slug'],
            'type' => ['sometimes', 'in:school,center,academy,independent'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'default_locale' => ['sometimes', 'in:ar,en'],
            'timezone' => ['sometimes', 'timezone:all'],
            'main_branch_name' => ['sometimes', 'string', 'max:150'],
        ];
    }
}
