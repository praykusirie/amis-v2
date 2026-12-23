<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;

/**
 * Who releases and withdraws the results of a section. Named roles only, on top of level_terms.manage and the section
 * scope, so the same power arriving as a direct grant to a teacher reaches nothing. admin and super_admin: every section.
 * Heads: their own sections. Deputies: their band (all secondary with deputy.all_classes), as for marks.
 */
class ResultReleasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('level_terms.manage')
            && $user->hasRole(['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', ...array_keys(MarkAccess::DEPUTY_BANDS)]);
    }

    public function release(User $user, LevelTerm $levelTerm, Section $section): bool
    {
        return $this->viewAny($user) && $levelTerm->level === EntryKinds::level($section->code) && $this->inScope($user, $section);
    }

    public function withdraw(User $user, ResultRelease $release): bool
    {
        $release->loadMissing('levelTerm', 'section');

        return $this->release($user, $release->levelTerm, $release->section);
    }

    /** Try the freeze again: the same right as releasing and withdrawing. */
    public function retry(User $user, ResultRelease $release): bool
    {
        return $this->withdraw($user, $release);
    }

    public function inScope(User $user, Section $section): bool
    {
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }
        // A head holds their own level only, even if the section list says more.
        $level = EntryKinds::level($section->code);
        $head = ($level === 'primary' && $user->hasRole('head_of_primary')) || ($level === 'secondary' && $user->hasRole('head_of_secondary'));
        if ($head && $user->sections()->whereKey($section->id)->exists()) {
            return true;
        }
        foreach (MarkAccess::DEPUTY_BANDS as $role => $band) {
            if ($user->hasRole($role) && ($user->can('deputy.all_classes')
                ? EntryKinds::level($section->code) === 'secondary'
                : in_array($section->code, $band, true))) {
                return true;
            }
        }

        return false;
    }
}
