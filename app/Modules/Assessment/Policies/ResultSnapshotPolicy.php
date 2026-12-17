<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Core\Models\Subject;

/**
 * Viewed by admins and by the leaders of the subject's section. Teachers get their class and
 * subject scope with the grid (3.4); parents read through their own released-only path.
 * Nothing creates, changes or deletes a snapshot through a policy.
 */
class ResultSnapshotPolicy
{
    public function view(User $user, ResultSnapshot $snapshot): bool
    {
        if (! $user->can('results.save')) {
            return false;
        }
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }

        return $user->hasRole(['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'])
            && $user->scopedSections()->pluck('sections.id')->contains(Subject::whereKey($snapshot->subject_id)->value('section_id'));
    }
}
