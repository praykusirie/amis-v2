<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;

/**
 * Who corrects the marks of a released section: the same scope as releasing it (admin and super_admin everywhere, heads in their
 * sections, deputies in their band), and the marks permission on top. Subject and class teachers never, whatever they are granted.
 */
class ResultCorrectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('results.save')
            && $user->hasRole(['super_admin', 'admin', 'head_of_primary', 'head_of_secondary', ...array_keys(MarkAccess::DEPUTY_BANDS)]);
    }

    public function correct(User $user, LevelTerm $levelTerm, Section $section): bool
    {
        return $this->viewAny($user) && $levelTerm->level === EntryKinds::level($section->code)
            && app(ResultReleasePolicy::class)->inScope($user, $section);
    }
}
