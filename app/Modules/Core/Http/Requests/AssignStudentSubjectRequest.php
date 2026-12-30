<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Actions\AssignStudentSubjectBulkAction;
use Illuminate\Foundation\Http\FormRequest;

class AssignStudentSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'subject_id' => ['required_without:subject_ids', 'nullable', 'integer', 'exists:subjects,id'],
            'subject_ids' => ['required_without:subject_id', 'nullable', 'array', 'min:1', 'max:'.AssignStudentSubjectBulkAction::MAX_SUBJECTS],
            'subject_ids.*' => ['integer', 'exists:subjects,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
        ];
    }
}
