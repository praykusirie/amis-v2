<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Who may rate which class and subject is the policy's job, inside the action. */
class SaveCpaRatingsRequest extends FormRequest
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
            'subject_id' => ['required', 'integer'],
            'cells' => ['required', 'array', 'min:1', 'max:500'],
            'cells.*.student_id' => ['required', 'integer'],
            'cells.*.criterion_id' => ['required', 'integer'],
            'cells.*.option_id' => ['nullable', 'integer'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
        ];
    }
}
