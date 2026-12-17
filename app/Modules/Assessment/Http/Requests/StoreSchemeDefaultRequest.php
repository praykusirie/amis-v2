<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use Illuminate\Foundation\Http\FormRequest;

class StoreSchemeDefaultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', YearGroupSchemeDefault::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year_group_id' => ['required', 'integer', 'exists:year_groups,id'],
            'entry_kind' => ['required', 'in:numeric,cpa,skill'],
            'assessment_scheme_id' => ['required', 'integer', 'exists:assessment_schemes,id'],
        ];
    }
}
