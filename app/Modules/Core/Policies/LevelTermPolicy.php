<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Models\LevelTerm;

class LevelTermPolicy
{
    /** Section codes that belong to each level. */
    private const LEVEL_SECTIONS = [
        'primary' => ['early_years', 'primary'],
        'secondary' => ['lower_secondary', 'igcse', 'a_level'],
    ];

    public function viewAny(User $user): bool
    {
        return $user->can('level_terms.view');
    }

    public function update(User $user, LevelTerm $levelTerm): bool
    {
        return $this->canManageLevel($user, $levelTerm->level);
    }

    /**
     * Used by controllers that need to check level access before loading a LevelTerm
     * (e.g. the switch action where the target may not exist yet).
     */
    public function manageLevel(User $user, string $level): bool
    {
        return $this->canManageLevel($user, $level);
    }

    private function canManageLevel(User $user, string $level): bool
    {
        if (! $user->can('level_terms.manage')) {
            return false;
        }

        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        $userCodes = $user->sections()->pluck('sections.code');
        $allowed = self::LEVEL_SECTIONS[$level] ?? [];

        return $userCodes->intersect($allowed)->isNotEmpty();
    }
}
