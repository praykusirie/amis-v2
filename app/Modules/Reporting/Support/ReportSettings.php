<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Models\Setting;

/** The settings a report card prints. The key list is closed: the screen and the action refuse any other key. */
final class ReportSettings
{
    /** key => [label, initial value]. The initial values are school facts given by the owner; they are created only when missing. */
    public const KEYS = [
        'reports.school_name' => ['School name', 'Arusha Meru International School'],
        'reports.primary_head_name' => ['Primary Head', 'Ms. Priya'],
        'reports.secondary_head_name' => ['Head of Secondary', 'Mr. Swaibu'],
        'reports.school_motto' => ['School motto', 'Truth Above All'],
    ];

    /** @return array<string, string> key => value, every key present (blank when unset). */
    public static function all(): array
    {
        $stored = Setting::whereIn('key', array_keys(self::KEYS))->pluck('value', 'key');

        return collect(self::KEYS)->map(fn ($meta, string $key) => (string) ($stored[$key] ?? ''))->all();
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }
}
