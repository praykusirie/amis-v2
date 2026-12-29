<?php

namespace App\Modules\Reporting\Policies;

use App\Models\User;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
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

    /** Opening or closing a term for cards: admin or super_admin, and the reports permission. */
    public function openTerm(User $user): bool
    {
        return $this->open($user) && $user->hasRole(['admin', 'super_admin']);
    }

    /** A whole class run: the same people as one card (the whole class in scope), for this class. */
    public function generateClass(User $user, SchoolClass $class, LevelTerm $levelTerm): bool
    {
        if (! $this->open($user)) {
            return false;
        }
        $levelTerm->loadMissing('term');

        return ReportScope::for($user, (int) $levelTerm->term->academic_year_id)->allSubjects($class->id);
    }

    /** Every class of a section at once: admin, super_admin, the head of that section or a deputy whose band holds it. Homeroom teachers never. */
    public function generateSection(User $user, Section $section, LevelTerm $levelTerm): bool
    {
        if (! $this->open($user)) {
            return false;
        }
        $levelTerm->loadMissing('term');
        $scope = ReportScope::for($user, (int) $levelTerm->term->academic_year_id);
        if (! $scope->leader) {
            return false;
        }
        $classIds = SchoolClass::whereIn('year_group_id', $section->yearGroups()->select('id'))->pluck('id');

        return $classIds->isNotEmpty() && $classIds->every(fn ($id) => $scope->allSubjects((int) $id));
    }

    /**
     * Approve, publish, unpublish and withdraw approval for one class (or some of its pupils): reports.approve AND a leader (admin, head of the
     * section, deputy inside the band) with the whole class in scope. Homeroom and subject teachers never.
     */
    public function approveClass(User $user, SchoolClass $class, LevelTerm $levelTerm): bool
    {
        if (! $user->is_active || ! $user->can('reports.approve') || ! $this->open($user)) {
            return false;
        }
        $levelTerm->loadMissing('term');
        $scope = ReportScope::for($user, (int) $levelTerm->term->academic_year_id);

        return $scope->leader && $scope->allSubjects($class->id);
    }

    /** The same for every class of a section at once. */
    public function approveSection(User $user, Section $section, LevelTerm $levelTerm): bool
    {
        return $user->can('reports.approve') && $this->generateSection($user, $section, $levelTerm);
    }

    /** A guardian account may list and download the PUBLISHED cards of its own children (ParentReportCards narrows it; every miss is a 404). */
    public function viewOwnChildren(User $user): bool
    {
        return $user->is_active && ($user->hasRole('parent') || Guardian::where('user_id', $user->id)->exists());
    }

    public function view(User $user, ReportCard $card): bool
    {
        return $this->generate($user, $card->student, $card->levelTerm);
    }
}
