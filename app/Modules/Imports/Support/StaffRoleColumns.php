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

    /**
     * What an uploaded file asks for: the admin role, or sections for accounts that already exist.
     * An unreadable file asks for nothing: validation fails it.
     *
     * @param  array<string, mixed>  $existingEmails  lowercased emails as keys
     * @return array{admin: bool, sections: bool}
     */
    public static function scan(string $path, array $existingEmails): array
    {
        $asks = ['admin' => false, 'sections' => false];

        try {
            $parsed = FileParser::parse($path, pathinfo($path, PATHINFO_EXTENSION));
        } catch (\Throwable) {
            return $asks;
        }

        $canonical = StaffHeaderMapper::map($parsed['headers'])['canonical'];

        foreach ($parsed['rows'] as $row) {
            if (self::isAdminFlag($row, $canonical) || in_array('admin', self::tokens($row, $canonical), true)) {
                $asks['admin'] = true;
            }

            $email = strtolower(trim((string) StaffHeaderMapper::value($row, $canonical, 'email')));

            if (StaffHeaderMapper::value($row, $canonical, 'sections') !== null && isset($existingEmails[$email])) {
                $asks['sections'] = true;
            }
        }

        return $asks;
    }
}
