<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RemoveStudentSubjectAction
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, StudentSubject $studentSubject): void
    {
        Gate::forUser($actor)->authorize('delete', $studentSubject);

        DB::transaction(function () use ($actor, $studentSubject): void {
            $before = $studentSubject->only(['student_id', 'subject_id', 'class_id', 'academic_year_id']);

            $studentSubject->delete();

            AuditService::log($actor, 'student_subject.removed', StudentSubject::class, $studentSubject->id, $before, null);
        });
    }
}
