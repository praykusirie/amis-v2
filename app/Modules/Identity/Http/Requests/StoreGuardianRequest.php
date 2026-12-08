<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy checked in Action
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'preferred_channel' => ['required', 'in:sms,whatsapp,email'],
            'receive_reports' => ['boolean'],
            'is_primary' => ['boolean'],
            'address' => ['nullable', 'string', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'confirm_match_id' => ['nullable', 'integer'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'relation' => ['nullable', 'string', 'max:40'],
        ];
    }
}
