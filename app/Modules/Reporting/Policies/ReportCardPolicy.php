<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Support\ReportScope;

/**
 * A card prints every subject of a pupil, so it needs reports.generate AND the whole class in scope (admin, the head or deputy of the section,
 * the homeroom or assistant teacher), never a subject teacher's slice. Parents have no access in 4b.
 */
class ReportCardPolicy
{
    public function open(User $user): bool
    {
        return $user->is_active && $user->can('reports.generate');
    }

    public function generate(User $user, Student $student, LevelTerm $levelTerm): bool
    {
        if (! $this->open($user)) {
            return false;
        }
        $levelTerm->loadMissing('term');
        $yearId = (int) $levelTerm->term->academic_year_id;
        $classId = Enrollment::where('student_id', $student->id)->where('academic_year_id', $yearId)->orderByDesc('id')->value('class_id');

        return $classId !== null && ReportScope::for($user, $yearId)->allSubjects((int) $classId);
    }

    public function view(User $user, ReportCard $card): bool
    {
        return $this->generate($user, $card->student, $card->levelTerm);
    }
}
