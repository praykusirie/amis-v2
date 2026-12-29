<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\TeacherAssignment;

/**
 * Real numbers for one class's details page, for the current academic year:
 * active students, class staff and the subject-teacher assignments.
 */
class GetClassOverviewAction
{
    /**
     * Staff and teacher names are only loaded when the viewer holds the matching permission, so they never
     * reach the browser otherwise; their counts are null then.
     *
     * @return array{
     *     academicYear: AcademicYear|null,
     *     staff: list<array{id: int, user_id: int, name: string, role: string, has_photo: bool}>,
     *     subjects: list<array{id: int, subject: string, teacher: string}>,
     *     stats: array{students: int, staff: int|null, subjects: int|null}
     * }
     */
    public function execute(SchoolClass $class, bool $withStaff = false, bool $withAssignments = false): array
    {
        $year = AcademicYear::query()->where('is_current', true)->first();

        $staff = ! $withStaff ? [] : ClassStaff::query()
            ->where('class_id', $class->id)
            ->with(['user' => fn ($q) => $q->select('id', 'name')->withHasPhoto()])
            ->get()
            ->sortBy(fn (ClassStaff $s) => $s->role === 'homeroom' ? 0 : 1)
            ->map(fn (ClassStaff $s) => ['id' => $s->id, 'user_id' => $s->user_id, 'name' => $s->user->name, 'role' => $s->role, 'has_photo' => (bool) $s->user->has_photo])
            ->values()
            ->all();

        $subjects = $year && $withAssignments
            ? TeacherAssignment::query()
                ->where('class_id', $class->id)
                ->where('academic_year_id', $year->id)
                ->with(['subject:id,name', 'user:id,name'])
                ->get()
                ->map(fn (TeacherAssignment $a) => ['id' => $a->id, 'subject' => $a->subject->name, 'teacher' => $a->user->name])
                ->sortBy('subject')
                ->values()
                ->all()
            : [];

        $students = $year
            ? Enrollment::query()->where('class_id', $class->id)->where('academic_year_id', $year->id)->where('status', 'active')->count()
            : 0;

        return [
            'academicYear' => $year,
            'staff' => $staff,
            'subjects' => $subjects,
            'stats' => [
                'students' => $students,
                'staff' => $withStaff ? count($staff) : null,
                'subjects' => $withAssignments ? count($subjects) : null,
            ],
        ];
    }
}
