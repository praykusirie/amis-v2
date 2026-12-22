<?php

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. At least one number and the reason are needed; the action checks the rest. */
class SaveTermTotalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.daily.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'days_of_school' => ['nullable', 'integer', 'min:0', 'max:366', 'required_without:days_absent'],
            'days_absent' => ['nullable', 'integer', 'min:0', 'max:366', 'required_without:days_of_school'],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.min' => 'Give a reason of at least 10 characters.',
            'days_of_school.required_without' => 'Enter at least one number.',
            'days_absent.required_without' => 'Enter at least one number.',
        ];
    }
}
