<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Who may ask, and that the students are on the class list, are the action's job. */
class SuggestCommentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('results.save') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'level_term_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer'],
        ];
    }
}
