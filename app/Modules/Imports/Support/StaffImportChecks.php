<?php

namespace App\Modules\Imports\Support;

use App\Modules\Identity\Support\StaffFieldRules;

class StaffImportChecks
{
    /**
     * The staff edit form's rules applied to an import row's payload.
     *
     * @param  array<string, mixed>  $payload
     * @return string[]
     */
    public static function fieldErrors(array $payload): array
    {
        $data = array_filter([
            'name' => $payload['full_name'] ?? null,
            'phone' => $payload['phone'] ?? null,
            'job_title' => $payload['job_title'] ?? null,
            'department' => $payload['department'] ?? null,
            'employment_type' => $payload['employment_type'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        return StaffFieldRules::errors($data);
    }
}
