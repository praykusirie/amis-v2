<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\ResultCorrection;
use Illuminate\Foundation\Http\FormRequest;

class CorrectResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', ResultCorrection::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'level_term_id' => ['required', 'integer', 'exists:level_terms,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'cells' => ['required', 'array', 'min:1', 'max:40'],
            'cells.*.component_id' => ['required', 'integer'],
            'cells.*.value' => ['required', 'numeric', 'between:0,100'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.min' => 'Give a reason of at least 10 characters.',
            'reason.required' => 'Give a reason of at least 10 characters.',
            'cells.*.value.between' => 'Marks must be numbers between 0 and 100.',
            'cells.*.value.numeric' => 'Marks must be numbers between 0 and 100.',
            'cells.*.value.required' => 'A correction needs a mark between 0 and 100 in every row it sends.',
        ];
    }
}
