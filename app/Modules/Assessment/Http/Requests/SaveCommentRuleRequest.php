<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. Who may write rules for which scale, and the template checks, are the action's job. */
class SaveCommentRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('rules.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'grade_scale_id' => ['required', 'integer'],
            'grade_label' => ['required', 'string', 'max:5'],
            'template_text' => ['required', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
