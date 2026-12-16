<?php

namespace App\Modules\Core\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year_group_id' => ['required', 'integer', 'exists:year_groups,id'],
            'stream' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'year_group_id.required' => 'Choose a year group.',
            'year_group_id.exists' => 'Choose a year group from the list.',
            'stream.regex' => 'Use letters and numbers only, for example A.',
        ];
    }
}
