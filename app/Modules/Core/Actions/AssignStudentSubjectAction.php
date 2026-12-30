<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AssignStudentSubjectAction
{
    /**
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(
        User $actor,
        Student $student,
        Subject $subject,
        SchoolClass $class,
        AcademicYear $academicYear,
    ): StudentSubject {
        Gate::forUser($actor)->authorize('create', StudentSubject::class);

        $this->validate($actor, $student, $subject, $class, $academicYear);

        return DB::transaction(function () use ($actor, $student, $subject, $class, $academicYear): StudentSubject {
            if (StudentSubject::where([
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'academic_year_id' => $academicYear->id,
            ])->lockForUpdate()->exists()) {
                throw new \InvalidArgumentException('The student is already enrolled in this subject for this year.');
            }

            $studentSubject = StudentSubject::create([
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'class_id' => $class->id,
                'academic_year_id' => $academicYear->id,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
            ]);

            AuditService::log($actor, 'student_subject.assigned', StudentSubject::class, $studentSubject->id, null, [
                'student_id' => $student->id,
                'subject_id' => $subject->id,
                'class_id' => $class->id,
                'academic_year_id' => $academicYear->id,
            ]);

            return $studentSubject;
        });
    }

    /**
     * The rules for one pupil and one optional subject in a class; the bulk action asks the same question per subject.
     *
     * @throws \InvalidArgumentException
     */
    public function validate(
        User $actor,
        Student $student,
        Subject $subject,
        SchoolClass $class,
        AcademicYear $academicYear,
    ): void {
        if (! $subject->is_optional) {
            throw new \InvalidArgumentException('Only optional subjects require explicit student assignment.');
        }

        // Student must be actively enrolled in the class for this year.
        $enrolled = Enrollment::where([
            'student_id' => $student->id,
            'class_id' => $class->id,
            'academic_year_id' => $academicYear->id,
            'status' => 'active',
        ])->exists();

        if (! $enrolled) {
            throw new \InvalidArgumentException('The student is not actively enrolled in this class for this academic year.');
        }

        // Actor section access check.
        if ($actor->hasRole(['super_admin', 'admin'])) {
            return;
        }

        $class->loadMissing('yearGroup');
        $classSectionId = $class->yearGroup?->section_id;
        $userSectionIds = $actor->scopedSections()->pluck('sections.id');

        if ($classSectionId === null || $userSectionIds->isEmpty() || ! $userSectionIds->contains($classSectionId)) {
            throw new \InvalidArgumentException('You do not have access to this class section.');
        }
    }
}
