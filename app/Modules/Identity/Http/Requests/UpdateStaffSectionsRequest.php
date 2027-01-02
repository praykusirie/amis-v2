<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStaffSectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeSections', $this->route('staff'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_ids' => ['present', 'array', 'max:10'],
            'section_ids.*' => ['integer', 'distinct', 'exists:sections,id'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'version' => ['required', 'string'],
        ];
    }
}
