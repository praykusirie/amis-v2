<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Support\CommentLimits;
use Illuminate\Foundation\Http\FormRequest;

/** Shape and the highest length limit. The level's own limits, and who may write for which class, are the action's job. */
class SaveReportCommentsRequest extends FormRequest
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
            'cells' => ['required', 'array', 'min:1', 'max:500'],
            'cells.*.student_id' => ['required', 'integer'],
            'cells.*.version' => ['required', 'integer', 'min:0'],
            'cells.*.class_teacher_notes' => ['required', 'string', 'max:'.CommentLimits::OVERALL_MAX_SECONDARY],
        ] + CommentLimits::fieldRules('cells.*.');
    }
}
