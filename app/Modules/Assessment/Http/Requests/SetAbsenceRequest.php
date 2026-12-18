<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Who may mark absence for which class is the policy's job, inside the action. */
class SetAbsenceRequest extends FormRequest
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
            'student_id' => ['required', 'integer'],
            'component_id' => ['required', 'integer'],
            'absent' => ['required', 'boolean'],
        ];
    }
}
