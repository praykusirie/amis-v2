<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;

/**
 * The school's own details, kept in the settings table. The name and motto are the same rows the report cards read
 * (reports.school_name, reports.school_motto), so the two can never disagree. The list of keys is closed.
 */
final class SchoolProfile
{
    /** field => settings key. */
    public const KEYS = [
        'name' => 'reports.school_name',
        'motto' => 'reports.school_motto',
        'phone' => 'school.phone',
        'email' => 'school.email',
        'address' => 'school.address',
        'website' => 'school.website',
    ];

    /** @return array<string, string> field => value, every field present (blank when unset). */
    public static function all(): array
    {
        $stored = Setting::whereIn('key', array_values(self::KEYS))->pluck('value', 'key');

        return collect(self::KEYS)->map(fn (string $key) => (string) ($stored[$key] ?? ''))->all();
    }
}
