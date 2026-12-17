<?php

namespace App\Modules\Assessment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSchemeVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('scheme')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'grade_scale_id' => ['nullable', 'integer'],
            'rating_scale_id' => ['nullable', 'integer'],
            'missing_policy' => ['nullable', 'in:zero,skip'],
            'components' => ['nullable', 'array', 'max:20'],
            'components.*.key' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            'components.*.label' => ['required', 'string', 'max:50'],
            'components.*.group_key' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            'components.*.weight' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'components.*.opens_window' => ['nullable', 'in:monthly,midterm,endterm'],
            'report_subject_ids' => ['nullable', 'array', 'max:30'],
            'report_subject_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'components.*.key' => 'component name',
            'components.*.label' => 'component name',
            'components.*.weight' => 'weight',
            'components.*.group_key' => 'group',
        ];
    }
}
