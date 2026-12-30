<?php

namespace App\Modules\Planning\Policies;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\PlanningAccess;

/**
 * Pair abilities take (class, subject, term): `viewPair`, `writePair`, `decidePair`. Row abilities take the row. All answer through PlanningAccess.
 * A model-less ability is called as Gate::authorize('writePair', [SchemeRow::class, $class, $subject, $term]).
 */
class SchemeRowPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('planning.view');
    }

    /** The leaders' Planning overview: anyone who may decide in at least one class of the current year. */
    public function overview(User $user): bool
    {
        $year = AcademicYear::where('is_current', true)->first();

        return $year !== null && $this->viewAny($user) && PlanningAccess::for($user, $year->id)->decidesAnywhere();
    }

    public function viewPair(User $user, SchoolClass $class, Subject $subject, Term $term): bool
    {
        return $this->access($user, $class, $term)->canView($class, $subject);
    }

    public function writePair(User $user, SchoolClass $class, Subject $subject, Term $term): bool
    {
        return $this->access($user, $class, $term)->canWrite($class, $subject);
    }

    public function decidePair(User $user, SchoolClass $class, Subject $subject, Term $term): bool
    {
        return $this->access($user, $class, $term)->canDecide($class);
    }

    public function view(User $user, SchemeRow $row): bool
    {
        return $this->viewPair($user, $row->schoolClass, $row->subject, $row->term);
    }

    public function update(User $user, SchemeRow $row): bool
    {
        return $this->writePair($user, $row->schoolClass, $row->subject, $row->term);
    }

    public function decide(User $user, SchemeRow $row): bool
    {
        return $this->decidePair($user, $row->schoolClass, $row->subject, $row->term);
    }

    private function access(User $user, SchoolClass $class, Term $term): PlanningAccess
    {
        $class->loadMissing('yearGroup.section');

        return PlanningAccess::for($user, (int) $term->academic_year_id);
    }
}
