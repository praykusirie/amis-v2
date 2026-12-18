<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;

/** Who is on a class's mark sheet for a subject: enrolled in the class that year, and taking it if it is optional. */
class MarkRoster
{
    /** Left and transferred students are on another sheet or none; their marks stay where they were saved. */
    private const STATUSES = ['active', 'promoted', 'repeated', 'graduated'];

    /**
     * Everyone on the class list this year, whatever the subject (for class-wide steps such as absence).
     *
     * @return list<int>
     */
    public static function classStudentIds(SchoolClass $class, int $academicYearId): array
    {
        return Enrollment::where('class_id', $class->id)->where('academic_year_id', $academicYearId)
            ->whereIn('status', self::STATUSES)->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return list<int> */
    public static function studentIds(SchoolClass $class, Subject $subject, int $academicYearId): array
    {
        $ids = Enrollment::where('class_id', $class->id)->where('academic_year_id', $academicYearId)
            ->whereIn('status', self::STATUSES)->pluck('student_id');

        if ($subject->is_optional) {
            $ids = StudentSubject::where('subject_id', $subject->id)->where('academic_year_id', $academicYearId)
                ->whereIn('student_id', $ids)->pluck('student_id');
        }

        return $ids->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
