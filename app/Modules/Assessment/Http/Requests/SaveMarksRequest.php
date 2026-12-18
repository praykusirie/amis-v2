<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Who may enter which class and subject is the policy's job, inside the action. */
class SaveMarksRequest extends FormRequest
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
            'cells.*.component_id' => ['required', 'integer'],
            'cells.*.value' => ['nullable', 'string', 'max:20'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
        ];
    }

    /** Numbers arrive as JSON numbers from tests and scripts; the parser wants the typed text either way. */
    protected function prepareForValidation(): void
    {
        $cells = $this->input('cells');
        if (is_array($cells)) {
            $this->merge(['cells' => array_map(
                fn ($c) => is_array($c) && isset($c['value']) && (is_int($c['value']) || is_float($c['value'])) ? ['value' => (string) $c['value']] + $c : $c,
                $cells,
            )]);
        }
    }
}
