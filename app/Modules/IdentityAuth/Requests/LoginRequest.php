<?php

namespace App\Modules\IdentityAuth\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:191'], // email or phone
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:80'],
            'issue_token' => ['sometimes', 'boolean'],
        ];
    }
}
