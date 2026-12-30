<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ActivatePortalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Guests only, guarded by the secret.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['nullable', 'string', 'max:100', 'required_without:code'],
            'identifier' => ['nullable', 'string', 'max:150', 'required_without:token'],
            'code' => ['nullable', 'string', 'max:20', 'required_without:token'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
