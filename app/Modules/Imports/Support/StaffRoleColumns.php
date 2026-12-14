<?php

namespace App\Modules\Imports\Support;

/** How a staff file asks for roles. Shared by the preview job and the upload check so they cannot disagree. */
class StaffRoleColumns
{
    /**
     * Role names from the `role` column, exactly as written.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $canonical
     * @return string[]
     */
    public static function tokens(array $row, array $canonical): array
    {
        $raw = StaffHeaderMapper::value($row, $canonical, 'role');

        return $raw ? (preg_split('/[\s,;|]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $canonical
     */
    public static function isAdminFlag(array $row, array $canonical): bool
    {
        $value = StaffHeaderMapper::value($row, $canonical, 'is_admin');

        return in_array(strtolower(trim((string) $value)), ['true', '1', 'yes', 'y'], true);
    }

    /** Whether any row of the file asks for the admin role. An unreadable file asks for nothing: validation fails it. */
    public static function fileAsksForAdmin(string $path): bool
    {
        try {
            $parsed = FileParser::parse($path, pathinfo($path, PATHINFO_EXTENSION));
        } catch (\Throwable) {
            return false;
        }

        $canonical = StaffHeaderMapper::map($parsed['headers'])['canonical'];

        foreach ($parsed['rows'] as $row) {
            if (self::isAdminFlag($row, $canonical) || in_array('admin', self::tokens($row, $canonical), true)) {
                return true;
            }
        }

        return false;
    }
}
