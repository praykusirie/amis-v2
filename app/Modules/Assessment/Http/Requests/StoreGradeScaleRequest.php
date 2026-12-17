<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Models\GradeScale;
use Illuminate\Foundation\Http\FormRequest;

class StoreGradeScaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', GradeScale::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'name' => ['required', 'string', 'max:50'],
            'bands' => ['required', 'array', 'max:20'],
            'bands.*.label' => ['required', 'string', 'max:5'],
            'bands.*.min_score' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'bands.*.descriptor' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'bands.*.label' => 'grade',
            'bands.*.min_score' => 'lowest score',
            'bands.*.descriptor' => 'description',
        ];
    }
}
