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
