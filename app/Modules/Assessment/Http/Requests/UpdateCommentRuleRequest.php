<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only. A rule changes its text or is switched on or off; its scale and grade never change. The action checks who and the text. */
class UpdateCommentRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('rules.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'template_text' => ['required', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
