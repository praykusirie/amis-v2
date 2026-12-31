<?php

namespace App\Modules\Examinations\Policies;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamAccess;
use Illuminate\Auth\Access\Response;

class ExaminationWindowPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('examinations.windows.manage');
    }

    public function create(User $user, Section $section): Response
    {
        if (! $this->viewAny($user)) {
            return Response::deny();
        }

        return ExamAccess::leadsSection($user, $section->code) ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, ExaminationWindow $window): Response
    {
        return $this->create($user, $window->loadMissing('section')->section);
    }
}
