<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;

/**
 * Encodes the reports.generate class-level restriction from design §5.
 * Phase 4 (report cards) calls this before generating a report for a class.
 *
 * Rules:
 *  - admin / super_admin: always allowed.
 *  - heads / deputies: always allowed.
 *  - Direct per-user grant of reports.generate (not via role): always allowed.
 *  - homeroom_teacher / assistant_teacher via role only: primary/early_years classes only.
 */
class ReportsGenerateAuthorizer
{
    private const PRIMARY_SECTION_CODES = ['early_years', 'primary'];

    public static function check(User $user, SchoolClass $class): bool
    {
        if (! $user->can('reports.generate')) {
            return false;
        }

        // Unrestricted roles.
        if ($user->hasRole(['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'])) {
            return true;
        }

        // A direct per-user grant (not via role) allows any section.
        if ($user->getDirectPermissions()->contains('name', 'reports.generate')) {
            return true;
        }

        // homeroom/assistant role-derived permission: primary/early_years only.
        $class->loadMissing('yearGroup.section');
        $sectionCode = $class->yearGroup?->section?->code;

        return $sectionCode !== null && in_array($sectionCode, self::PRIMARY_SECTION_CODES, true);
    }
}
