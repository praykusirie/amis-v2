<?php

namespace App\Modules\Assessment\Policies;

use App\Models\User;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Support\MarkAccess;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;

/**
 * Comment rules: `rules.manage`, in the user's own sections. Comments: single rows are admin-level only; the work
 * is per class (writeOverall) or per class and subject (writeSubject), through the same access as marks.
 */
class CommentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('rules.manage');
    }

    public function create(User $user, ?Section $section = null): bool
    {
        return $this->viewAny($user) && ($section === null || $this->inSection($user, $section->id));
    }

    public function update(User $user, CommentRule|ReportComment|SubjectComment $model): bool
    {
        if ($model instanceof CommentRule) {
            return $this->viewAny($user) && $this->inSection($user, $model->sectionId());
        }

        return $user->hasRole(['super_admin', 'admin']) && $user->can('results.save');
    }

    public function writeOverall(User $user, SchoolClass $class, int $academicYearId): bool
    {
        return (new MarkAccess($user, $academicYearId))->canWriteOverallComment($class);
    }

    public function writeSubject(User $user, SchoolClass $class, Subject $subject, int $academicYearId): bool
    {
        $class->loadMissing('yearGroup.section');

        // Same as entering that subject's marks. A primary class is refused by the Action, with a message.
        return (new MarkAccess($user, $academicYearId))->canEnter($class, $subject);
    }

    private function inSection(User $user, int $sectionId): bool
    {
        return $user->hasRole(['super_admin', 'admin'])
            || $user->scopedSections()->pluck('sections.id')->contains($sectionId);
    }
}
