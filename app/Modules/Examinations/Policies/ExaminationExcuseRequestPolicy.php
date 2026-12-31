<?php

namespace App\Modules\Examinations\Policies;

use App\Models\User;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Auth\Access\Response;

class ExaminationExcuseRequestPolicy
{
    /** A reviewer of the window's section, or an admin, and never for their own request. */
    public function decide(User $user, ExaminationExcuseRequest $excuse): Response
    {
        if (! $user->is_active || ! $user->can('examinations.review')) {
            return Response::deny();
        }
        if (! ExamAccess::reviewsSection($user, (int) $excuse->window()->value('section_id'))) {
            return Response::denyAsNotFound();
        }

        return $excuse->teacher_id === $user->id ? Response::deny('You cannot decide your own request.') : Response::allow();
    }
}
