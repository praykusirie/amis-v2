<?php

namespace App\Modules\Core\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateYearGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $yearGroup = $this->route('yearGroup');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('year_groups')
                    ->where('section_id', $yearGroup->section_id)
                    ->ignore($yearGroup->id),
            ],
            'separate_stream' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
