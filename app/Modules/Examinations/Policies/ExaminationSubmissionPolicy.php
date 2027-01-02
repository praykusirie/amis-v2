<?php

namespace App\Modules\Examinations\Policies;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Auth\Access\Response;

class ExaminationSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('examinations.submit');
    }

    public function submit(User $user, SchoolClass $class, Subject $subject): bool
    {
        return ExamAccess::canSubmit($user, $class, $subject);
    }

    /** A reviewer or coordinator looking outside their scope gets 404; anyone with no exam duty gets 403. */
    public function view(User $user, ExaminationSubmission $paper): Response
    {
        if (ExamAccess::canSee($user, $paper)) {
            return Response::allow();
        }

        return $user->can('examinations.review') || $user->can('examinations.print') ? Response::denyAsNotFound() : Response::deny();
    }

    public function viewReviewQueue(User $user): bool
    {
        return $user->is_active && $user->can('examinations.review');
    }

    /** A reviewer of the section or an admin, never for their own paper. */
    public function review(User $user, ExaminationSubmission $paper): Response
    {
        if (! $this->viewReviewQueue($user)) {
            return Response::deny();
        }
        if (! ExamAccess::reviewsSection($user, $paper->sectionId())) {
            return Response::denyAsNotFound();
        }

        return $paper->submitted_by === $user->id ? Response::deny('You cannot review your own paper.') : Response::allow();
    }

    /** Sending a rejected paper again: the submitter, while they still teach that class and subject. */
    public function resubmit(User $user, ExaminationSubmission $paper): bool
    {
        return $paper->submitted_by === $user->id && ExamAccess::canSubmit($user, $paper->schoolClass, $paper->subject);
    }

    public function viewPrintQueue(User $user): bool
    {
        return $user->is_active && $user->can('examinations.print');
    }

    /** The coordinator of the job's section, or an admin. Which state it must be in is checked under a lock in the action. */
    public function print(User $user, ExaminationSubmission $paper): Response
    {
        return $this->inPrintScope($user, $paper, 'examinations.print');
    }

    public function editCopies(User $user, ExaminationSubmission $paper): Response
    {
        return $this->inPrintScope($user, $paper, 'examinations.edit_copies');
    }

    private function inPrintScope(User $user, ExaminationSubmission $paper, string $permission): Response
    {
        if (! $user->is_active || ! $user->can($permission)) {
            return Response::deny();
        }

        return ExamAccess::isAdmin($user) || in_array($paper->sectionId(), ExamAccess::sectionIds($user), true) ? Response::allow() : Response::denyAsNotFound();
    }

    public function download(User $user, ExaminationSubmission $paper): Response
    {
        return $this->view($user, $paper);
    }

    /** The submitter (super_admin passes every policy, and the change is audited). Whether it is still open to change is a state check, made under a lock in the action. */
    public function changeCopies(User $user, ExaminationSubmission $paper): bool
    {
        return $user->is_active && $paper->submitted_by === $user->id && $user->can('examinations.submit');
    }
}
