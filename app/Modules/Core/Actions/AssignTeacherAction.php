<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssignTeacherAction
{
    /**
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(
        User $actor,
        User $teacher,
        SchoolClass $class,
        Subject $subject,
        AcademicYear $academicYear,
    ): TeacherAssignment {
        Gate::forUser($actor)->authorize('create', TeacherAssignment::class);

        $this->validate($actor, $teacher, $class, $subject);

        return DB::transaction(function () use ($actor, $teacher, $class, $subject, $academicYear): TeacherAssignment {
            if (TeacherAssignment::where([
                'user_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
                'academic_year_id' => $academicYear->id,
            ])->lockForUpdate()->exists()) {
                throw new \InvalidArgumentException('This teacher assignment already exists.');
            }

            $assignment = TeacherAssignment::create([
                'user_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
                'academic_year_id' => $academicYear->id,
            ]);

            AuditService::log($actor, 'teacher_assignment.created', TeacherAssignment::class, $assignment->id, null, [
                'user_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
                'academic_year_id' => $academicYear->id,
            ]);

            return $assignment;
        });
    }

    private function validate(User $actor, User $teacher, SchoolClass $class, Subject $subject): void
    {
        if (! $teacher->is_active) {
            throw new \InvalidArgumentException('The teacher account is not active.');
        }

        if (! $teacher->roles()->whereNotIn('name', ['parent'])->exists()) {
            throw new \InvalidArgumentException('The user does not hold a staff-type role.');
        }

        // Subject's section must equal class's section.
        $class->loadMissing('yearGroup');
        $classSectionId = $class->yearGroup?->section_id;

        if ($classSectionId !== $subject->section_id) {
            throw new \InvalidArgumentException('The subject and class belong to different sections.');
        }

        // Section access check for the actor.
        if ($actor->hasRole(['super_admin', 'admin'])) {
            return;
        }

        $userSectionIds = $actor->scopedSections()->pluck('sections.id');

        if ($userSectionIds->isEmpty() || ! $userSectionIds->contains($classSectionId)) {
            throw new \InvalidArgumentException('You do not have access to this class section.');
        }
    }
}
