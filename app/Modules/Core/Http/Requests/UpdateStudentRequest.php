<?php

namespace App\Modules\Core\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('students.edit');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $studentId = $this->route('student')?->id;

        return [
            'admission_number' => ['required', 'string', 'max:50', Rule::unique('students', 'admission_number')->ignore($studentId)],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', 'in:M,F'],
            'nationality' => ['required', 'string', 'max:100'],
            'house' => ['nullable', 'string', 'max:50'],
        ];
    }
}
