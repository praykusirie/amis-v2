<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\ResultRelease;
use Illuminate\Foundation\Http\FormRequest;

class ReleaseSectionRequest extends FormRequest
{
    /** The section scope is checked by the Action's policy call, once the section is loaded. */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', ResultRelease::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'level_term_id' => ['required', 'integer', 'exists:level_terms,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
        ];
    }
}
