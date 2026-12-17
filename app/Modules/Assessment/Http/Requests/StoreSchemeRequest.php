<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Support\ResultType;
use Illuminate\Validation\Rule;

class StoreSchemeRequest extends StoreSchemeVersionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AssessmentScheme::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'name' => ['required', 'string', 'max:50'],
            'result_type' => ['required', Rule::in(ResultType::ALL)],
        ];
    }
}
