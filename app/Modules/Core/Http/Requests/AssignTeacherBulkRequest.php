<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Actions\AssignTeacherBulkAction;
use Illuminate\Foundation\Http\FormRequest;

class AssignTeacherBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'pairs' => ['required', 'array', 'min:1', 'max:'.AssignTeacherBulkAction::MAX_PAIRS],
            'pairs.*.class_id' => ['required', 'integer', 'exists:classes,id'],
            'pairs.*.subject_id' => ['required', 'integer', 'exists:subjects,id'],
        ];
    }
}
