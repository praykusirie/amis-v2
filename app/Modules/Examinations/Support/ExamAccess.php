<?php

namespace App\Modules\Examinations\Support;

use App\Models\User;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Planning\Support\PlanningAccess;

/** Who may do what with exam windows and papers. The policies, lists and actions all ask here, so they cannot disagree. */
final class ExamAccess
{
    public static function isAdmin(User $user): bool
    {
        return $user->hasRole(['super_admin', 'admin']);
    }

    public static function currentYearId(): int
    {
        return (int) AcademicYear::where('is_current', true)->value('id');
    }

    /** The current term of the section's level: a paper is never given a typed term. */
    public static function currentTerm(Section $section): ?Term
    {
        $termId = CurrentLevelTerm::find(EntryKinds::level($section->code))?->levelTerm?->term_id;

        return $termId ? Term::find($termId) : null;
    }

    /** Assignment based for every teaching role: the permission AND this class and subject in the current year. */
    public static function canSubmit(User $user, SchoolClass $class, Subject $subject): bool
    {
        if (! $user->is_active || ! $user->can('examinations.submit')) {
            return false;
        }

        return self::isAdmin($user) || TeacherAssignment::where('user_id', $user->id)->where('class_id', $class->id)->where('subject_id', $subject->id)
            ->where('academic_year_id', self::currentYearId())->exists();
    }

    /** The same section and band scope Planning uses: heads by level, deputies inside their band, admins everywhere. */
    public static function leadsSection(User $user, string $sectionCode): bool
    {
        return PlanningAccess::for($user, self::currentYearId())->leadsSection($sectionCode);
    }

    /** @return list<int> the sections assigned to the person: the scope of a reviewer and of a print coordinator */
    public static function sectionIds(User $user): array
    {
        return $user->sections()->pluck('sections.id')->map(fn ($id) => (int) $id)->all();
    }

    /** A reviewer of the section, or an admin. */
    public static function reviewsSection(User $user, int $sectionId): bool
    {
        return self::isAdmin($user) || ($user->can('examinations.review') && in_array($sectionId, self::sectionIds($user), true));
    }

    /** The submitter, an admin, or the section's reviewer (exams): they see the review. A print coordinator sees only what printing needs, and the teacher's name. */
    public static function seesReview(User $user, ExaminationSubmission $paper): bool
    {
        return ($paper->submitted_by === $user->id && $user->can('examinations.submit')) || self::isAdmin($user)
            || ($paper->document_type === 'exam' && self::reviewsSection($user, $paper->sectionId()));
    }

    /** The submitter; an admin; a reviewer (exams) or a print coordinator (approved and printed only) of the class's section. */
    public static function canSee(User $user, ExaminationSubmission $paper): bool
    {
        if (! $user->is_active) {
            return false;
        }
        // Someone who no longer submits papers (changed job, permission revoked) loses their old ones too.
        if (($paper->submitted_by === $user->id && $user->can('examinations.submit')) || self::isAdmin($user)) {
            return true;
        }
        $reviews = $paper->document_type === 'exam' && $user->can('examinations.review');
        $prints = in_array($paper->status, ['approved', 'printed'], true) && $user->can('examinations.print');

        return ($reviews || $prints) && in_array($paper->sectionId(), self::sectionIds($user), true);
    }
}
