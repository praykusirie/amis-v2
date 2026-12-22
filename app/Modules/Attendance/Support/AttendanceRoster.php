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
        $ids = self::onRoll([$class->id], $term->academic_year_id, $date)->pluck('student_id');

        return Student::whereIn('id', $ids)->orderBy('first_name')->orderBy('last_name')->get();
    }

    /**
     * The enrolments on the register of these classes on one date. The dashboard counts with this same query, so it cannot disagree with the register.
     *
     * @param  list<int>  $classIds
     * @return Builder<Enrollment>
     */
    public static function onRoll(array $classIds, int $academicYearId, string $date): Builder
    {
        return Enrollment::whereIn('class_id', $classIds)
            ->where('academic_year_id', $academicYearId)
            ->where('starts_on', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')
                ->orWhere('ends_on', '>', $date)
                ->orWhere(fn (Builder $q) => $q->where('status', 'left')->where('ends_on', '>=', $date)));
    }

    /** The same rule for rows already loaded (week and month views count many days from one query). Keep in step with onRoll. @param  object{status: string, starts_on: string, ends_on: ?string}  $e */
    public static function covers(object $e, string $date): bool
    {
        return $e->starts_on <= $date
            && ($e->ends_on === null || $e->ends_on > $date || ($e->status === 'left' && $e->ends_on >= $date));
    }
}
