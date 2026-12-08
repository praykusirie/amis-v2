<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // R7 + Q3: self-service profile editing allows only name.
        // Email changes require staff.manage (done via the admin staff edit page).
        return [
            'name' => ['required', 'string', 'max:255'],
        ];
    }
}
