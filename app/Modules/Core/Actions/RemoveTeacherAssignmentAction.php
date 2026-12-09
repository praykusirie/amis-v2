<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RemoveTeacherAssignmentAction
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, TeacherAssignment $assignment): void
    {
        Gate::forUser($actor)->authorize('delete', $assignment);

        DB::transaction(function () use ($actor, $assignment): void {
            $before = $assignment->only(['user_id', 'class_id', 'subject_id', 'academic_year_id']);

            $assignment->delete();

            AuditService::log($actor, 'teacher_assignment.removed', TeacherAssignment::class, $assignment->id, $before, null);
        });
    }
}
