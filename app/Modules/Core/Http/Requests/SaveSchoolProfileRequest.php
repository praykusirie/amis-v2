<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;

/** Shape only: every value is plain text, printed escaped. */
class SaveSchoolProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Setting::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'motto' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s]+$/'],
            'email' => ['nullable', 'string', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.regex' => 'Use digits, spaces, + ( ) and - only.'];
    }
}
