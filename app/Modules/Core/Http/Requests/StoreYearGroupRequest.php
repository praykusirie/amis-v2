<?php

namespace App\Modules\Core\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreYearGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('year_groups')->where('section_id', $this->input('section_id')),
            ],
            'separate_stream' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'section_id.required' => 'Choose a section.',
            'section_id.exists' => 'Choose a section from the list.',
        ];
    }
}
