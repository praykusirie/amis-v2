<?php

namespace App\Modules\Identity\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The staff field rules, kept in one place for the staff forms and the staff import. */
class StaffFieldRules
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'employment_type' => ['nullable', Rule::in(['full_time', 'part_time', 'contract'])],
            'date_joined' => ['nullable', 'date'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * Check only the fields given.
     *
     * @param  array<string, mixed>  $data
     * @return string[] messages, empty when everything passes
     */
    public static function errors(array $data): array
    {
        return Validator::make($data, Arr::only(self::rules(), array_keys($data)))->errors()->all();
    }
}
