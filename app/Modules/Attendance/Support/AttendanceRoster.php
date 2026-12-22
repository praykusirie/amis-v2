<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who is on a class register on one date: enrolled in that class that academic year and not yet gone.
 * A transfer closes the old enrolment on the day the new one opens, so ends_on is exclusive and the child is in the new class that day.
 * A withdrawal stores the last day present, so for 'left' ends_on is inclusive.
 */
class AttendanceRoster
{
    /** @return Collection<int, Student> sorted by name */
    public static function students(SchoolClass $class, Term $term, string $date): Collection
    {
        $ids = Enrollment::where('class_id', $class->id)
            ->where('academic_year_id', $term->academic_year_id)
            ->where('starts_on', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')
                ->orWhere('ends_on', '>', $date)
                ->orWhere(fn (Builder $q) => $q->where('status', 'left')->where('ends_on', '>=', $date)))
            ->pluck('student_id');

        return Student::whereIn('id', $ids)->orderBy('first_name')->orderBy('last_name')->get();
    }
}
