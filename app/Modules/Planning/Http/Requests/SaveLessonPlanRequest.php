<?php

namespace App\Modules\Planning\Http\Requests;

use App\Modules\Planning\Models\LessonPlanObjective;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Plain text only, 4000 characters per cell. Whether the user may write THIS plan is decided by the Action (the policy), not here. */
class SaveLessonPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:4000'];

        return [
            'version' => ['required', 'integer', 'min:1'],
            'topic' => ['nullable', 'string', 'max:255'],
            'timing_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'activities_whole' => $text, 'activities_group' => $text, 'activities_individual' => $text,
            'resources' => $text, 'evidence' => $text, 'differentiation' => $text, 'homework_extension' => $text,
            'objectives' => ['sometimes', 'array', 'max:20'],
            'objectives.*.kind' => ['required', Rule::in(LessonPlanObjective::KINDS)],
            'objectives.*.text' => ['nullable', 'string', 'max:1000'],
            'framework_code_ids' => ['sometimes', 'array', 'max:20'],
            'framework_code_ids.*' => ['integer'],
        ];
    }
}
