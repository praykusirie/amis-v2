<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Facades\DB;

/**
 * Viewed by admins and by the leaders of the subject's section. Teachers get their class and
 * subject scope with the grid (3.4); parents read through their own released-only path.
 * Nothing creates, changes or deletes a snapshot through a policy.
 */
class ResultSnapshotPolicy
{
    public function view(User $user, ResultSnapshot $snapshot): bool
    {
        $sections = $this->staffSectionIds($user);

        return $sections === true || in_array(Subject::whereKey($snapshot->subject_id)->value('section_id'), $sections, true);
    }

    /**
     * Lists ask once, then filter in memory: true for every section, or the section ids this user may view, never a query per snapshot.
     *
     * @return true|list<int>
     */
    public function staffSectionIds(User $user): true|array
    {
        if (! $user->can('results.save')) {
            return [];
        }
        if ($user->hasRole(['super_admin', 'admin'])) {
            return true;
        }
        if (! $user->hasRole(['head_of_primary', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary'])) {
            return [];
        }

        return $user->scopedSections()->pluck('sections.id')->map(fn ($id) => (int) $id)->all();
    }

    /** A guardian account may ask for its children's released results (ParentResults narrows it to linked, released, not held pupils). */
    public function viewOwnChildren(User $user): bool
    {
        return $user->is_active;
    }

    /** One child: the signed-in user must be a guardian of exactly this pupil. Guessing another id is refused. */
    public function viewForGuardian(User $user, int $studentId): bool
    {
        return $user->is_active && DB::table('guardian_student')->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
            ->where('guardians.user_id', $user->id)->where('guardian_student.student_id', $studentId)->exists();
    }
}
