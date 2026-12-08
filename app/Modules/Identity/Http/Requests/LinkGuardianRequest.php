<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy checked in Action
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'guardian_id' => ['required', 'integer', 'exists:guardians,id'],
            'relation' => ['required', 'string', 'max:40'],
            'is_primary' => ['boolean'],
            'receive_reports' => ['boolean'],
        ];
    }
}
