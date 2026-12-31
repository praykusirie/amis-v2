<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use Illuminate\Support\Collection;

/**
 * Which sidebar entries a person should NOT be offered although their permission allows the page, because there is nothing
 * for them to do there (no class to enter marks for, no CPA subject, School Setup for non-admins). The browser removes these
 * names from the menu; the pages and routes keep enforcing their own rules, so this is never the security boundary.
 */
class AllowedNavigation
{
    /**
     * @return list<string> route names to leave out of the menu
     */
    public function deniedFor(User $user): array
    {
        $denied = [];
        $admin = $user->hasRole(['super_admin', 'admin']);
        $leader = LinkedClasses::isLeader($user);

        if (! $admin) {
            array_push($denied, 'school-setup.index', 'school-setup.profile', 'sections.index', 'year-groups.index');
        }
        // Heads and deputies open and close their level's terms on the Academic Years page, so it stays for them.
        if (! $admin && ! $user->can('level_terms.manage')) {
            $denied[] = 'academic-years.index';
        }
        if (! $leader) {
            array_push($denied, 'classes.index', 'reports.teaching');
        }
        if (! $user->can('parents.manage')) {
            $denied[] = 'portal-access.index';
        }
        if (! $user->can('reports.templates.manage')) {
            $denied[] = 'reports.branding.index';
        }

        $yearId = AcademicYear::where('is_current', true)->value('id');
        $access = $yearId === null ? null : new MarkAccess($user, (int) $yearId);
        $linked = $this->linkedClasses($user);
        $assigned = $yearId === null ? collect() : TeacherAssignment::where('user_id', $user->id)->where('academic_year_id', $yearId)->get(['class_id', 'subject_id']);
        $cpaSubjectIds = Subject::whereIn('id', $assigned->pluck('subject_id'))->where('subject_type', 'CPA')->pluck('id');

        $primaryLeader = $user->hasRole(['super_admin', 'admin', 'head_of_primary']);
        $secondaryLeader = $user->hasRole(['super_admin', 'admin', 'head_of_secondary', 'deputy_lower_secondary', 'deputy_upper_secondary']);

        $marksIn = fn (string $level, bool $viewing = false): bool => $access !== null && $linked->contains(fn (SchoolClass $c) => EntryKinds::level($c->yearGroup->section->code) === $level
            && in_array('numeric', EntryKinds::for($c->yearGroup->section->code), true) && ($viewing ? $access->viewsAnythingIn($c) : $access->entersAnythingIn($c)));

        // Exam papers: the permission alone is not enough, a teacher needs a class and subject.
        if (! $admin && $assigned->isEmpty()) {
            array_push($denied, 'exams.index', 'exams.worksheets.index');
        }

        // A homeroom teacher sees Marks for the read-only overview of their class even with no subject of their own.
        if (! $primaryLeader && ! $secondaryLeader && ! $marksIn('primary', true) && ! $marksIn('secondary', true)) {
            $denied[] = 'assessment.marks.index';
        }
        if (! $secondaryLeader && ! $marksIn('secondary')) {
            $denied[] = 'assessment.subject-comments.index';
        }
        // The attendance reports hold the register cards (attendance access) and the absences-from-assessments card (numeric marks).
        // A teacher with neither, such as a CPA-only subject teacher (CPA subjects are rated, never given marks), has nothing there;
        // the page itself keeps its own scope rules.
        $markSubjectIds = Subject::whereIn('id', $assigned->pluck('subject_id'))->get(['id', 'subject_type'])
            ->reject(fn (Subject $s) => $s->subject_type === 'CPA')->pluck('id');
        $primaryMarks = $linked->contains(fn (SchoolClass $c) => EntryKinds::level($c->yearGroup->section->code) === 'primary'
            && in_array('numeric', EntryKinds::for($c->yearGroup->section->code), true)
            && $assigned->contains(fn ($a) => (int) $a->class_id === $c->id && $markSubjectIds->contains((int) $a->subject_id)));
        if (! $user->can('attendance.daily.view') && ! $primaryLeader && ! $secondaryLeader && ! $primaryMarks && ! $marksIn('secondary')) {
            $denied[] = 'reports.attendance';
        }
        $cpa = $primaryLeader || $linked->contains(fn (SchoolClass $c) => in_array('cpa', EntryKinds::for($c->yearGroup->section->code), true)
            && $assigned->contains(fn ($a) => (int) $a->class_id === $c->id && $cpaSubjectIds->contains((int) $a->subject_id)));
        if (! $cpa) {
            $denied[] = 'assessment.cpa.index';
        }
        $skills = $primaryLeader || ($access !== null && $linked->contains(fn (SchoolClass $c) => in_array('skill', EntryKinds::for($c->yearGroup->section->code), true) && $access->canRateSkills($c)));
        if (! $skills) {
            $denied[] = 'assessment.skills.index';
        }
        $classComments = $leader || ($access !== null && $linked->contains(fn (SchoolClass $c) => $access->canWriteOverallComment($c)));
        if (! $classComments) {
            $denied[] = 'assessment.class-comments.index';
        }
        $absences = $primaryLeader || ($access !== null && $linked->contains(fn (SchoolClass $c) => $access->canMarkAbsence($c)));
        if (! $absences) {
            $denied[] = 'assessment.absences.index';
        }

        return array_values(array_unique($denied));
    }

    /** @return Collection<int, SchoolClass> */
    private function linkedClasses(User $user): Collection
    {
        return SchoolClass::with('yearGroup.section')->whereIn('id', LinkedClasses::ids($user))->get();
    }
}
