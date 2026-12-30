<?php

namespace App\Modules\Planning\Http\Requests;

use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Plain text only, 4000 characters per cell. Whether the user may write THIS row is decided by the Action (the policy), not here. */
class SaveSchemeRowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'row_type' => ['required', Rule::in(SchemeRow::ROW_TYPES)],
            'topic' => ['nullable', 'string', 'max:255'],
            'subtopic' => ['nullable', 'string', 'max:255'],
            'objective' => ['nullable', 'string', 'max:4000'],
            'activities' => ['nullable', 'string', 'max:4000'],
            'resources' => ['nullable', 'string', 'max:4000'],
            'assessment_notes' => ['nullable', 'string', 'max:4000'],
            'reflection' => ['nullable', 'string', 'max:4000'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
            'week_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:week_start'],
        ];
    }
}
