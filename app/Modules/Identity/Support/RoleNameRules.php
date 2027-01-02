<?php

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\RoleSetting;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

/**
 * Names of custom roles. The label people read is free text within narrow limits; the stored role name is a lowercase
 * ASCII slug made from it, never edited afterwards, so it can never collide with the checks that compare names exactly.
 */
final class RoleNameRules
{
    public const MAX_CUSTOM_ROLES = 40;

    private const RESERVED_PREFIXES = ['super', 'admin', 'head_of_', 'deputy_', 'parent', 'root', 'system'];

    /** Trim, collapse spaces, and refuse anything but letters, digits, spaces and hyphens (ASCII, so no look-alikes). */
    public static function cleanLabel(string $label): string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', $label));

        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{1,38}[A-Za-z0-9]$/', $label)) {
            throw new RoleRuleViolation('Use 3 to 40 letters, digits, spaces or hyphens, starting and ending with a letter or digit.', 'label');
        }

        return $label;
    }

    public static function slug(string $label): string
    {
        return trim((string) preg_replace('/[ \-]+/', '_', strtolower($label)), '_');
    }

    public static function assertNotReserved(string $slug): void
    {
        foreach ([...RolesAndPermissionsSeeder::BUILT_IN_ROLES, ...self::RESERVED_PREFIXES] as $reserved) {
            if ($slug === $reserved || str_starts_with($slug, $reserved)) {
                throw new RoleRuleViolation('This name is reserved. Choose another.', 'label');
            }
        }
    }

    /** The label must be new once case, spaces, hyphens and underscores are ignored, and so must the stored name. */
    public static function assertUnique(string $label, string $slug, ?int $ignoreRoleId = null): void
    {
        $key = RoleSettingsBackfill::labelKey($label);
        $duplicate = RoleSetting::query()
            ->where('label_key', $key)
            ->when($ignoreRoleId !== null, fn ($query) => $query->where('role_id', '!=', $ignoreRoleId))
            ->exists();

        if ($duplicate || ($ignoreRoleId === null && Role::where('name', $slug)->exists())) {
            throw new RoleRuleViolation('A role with this name already exists.', 'label');
        }
    }
}
