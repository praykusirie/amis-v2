<?php

namespace App\Modules\Core\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('students.add');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'admission_number' => ['required', 'string', 'max:50', 'unique:students,admission_number'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:M,F'],
            'nationality' => ['required', 'string', 'max:100'],
            'house' => ['nullable', 'string', 'max:50'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'class_id.required' => 'Choose a class.',
            'class_id.exists' => 'Choose a class from the list.',
        ];
    }
}
