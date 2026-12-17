<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\LevelTermScheme;
use Illuminate\Foundation\Http\FormRequest;

class LinkSchemeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', LevelTermScheme::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'level_term_id' => ['required', 'integer', 'exists:level_terms,id'],
            'year_group_id' => ['required', 'integer', 'exists:year_groups,id'],
            'entry_kind' => ['required', 'in:numeric,cpa,skill'],
            'scheme_version_id' => ['required', 'integer', 'exists:scheme_versions,id'],
        ];
    }
}
