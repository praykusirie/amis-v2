<?php

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\RoleSetting;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/** Gives every role without ladder settings a row. Safe to run any number of times; it never changes an existing row or a role's permissions. */
class RoleSettingsBackfill
{
    public static function run(): int
    {
        $created = 0;
        $builtIn = array_keys(config('permissions_catalog.ladder'));
        $builtIn = array_unique([...$builtIn, ...self::seededRoleNames()]);

        foreach (Role::query()->whereNotIn('id', RoleSetting::query()->select('role_id'))->get() as $role) {
            $isSystem = in_array($role->name, $builtIn, true);
            $label = ucfirst(str_replace('_', ' ', $role->name));

            RoleSetting::create([
                'role_id' => $role->id,
                'label' => $label,
                'label_key' => self::labelKey($label),
                'rank' => config('permissions_catalog.ladder.'.$role->name, config('permissions_catalog.ladder_default_rank')),
                'is_system' => $isSystem,
                'managers_may_assign' => $isSystem && in_array($role->name, config('permissions_catalog.limited_assignable_roles'), true),
            ]);
            $created++;
        }

        return $created;
    }

    /** One comparison form for a label: no case, no accents or look-alike forms, one space. */
    public static function labelKey(string $label): string
    {
        $normalised = class_exists(\Normalizer::class) ? (\Normalizer::normalize($label, \Normalizer::FORM_KC) ?: $label) : $label;

        return Str::of($normalised)->lower()->replaceMatches('/[\s_\-]+/u', ' ')->trim()->limit(80, '')->toString();
    }

    /** @return string[] */
    private static function seededRoleNames(): array
    {
        return RolesAndPermissionsSeeder::BUILT_IN_ROLES;
    }
}
