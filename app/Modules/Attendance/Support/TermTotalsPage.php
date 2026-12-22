<?php

namespace App\Modules\Attendance\Support;

use App\Models\User;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Policies\ReportAttendancePolicy;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;

/** What the term totals page shows for one class and term. Reads only: opening the page computes nothing and writes nothing. */
class TermTotalsPage
{
    /** @return array<string, mixed> */
    public function build(User $user, ?int $classId, ?int $termId): array
    {
        $access = new AttendanceAccess($user);
        $classes = $access->classes();
        $class = $classes->firstWhere('id', $classId) ?? ($classId === null ? $classes->first() : null);

        $terms = Term::with('academicYear:id,year_label')->whereDate('start_date', '<=', SchoolCalendar::today())->orderByDesc('start_date')->limit(9)->get();
        $currentId = SchoolCalendar::term(SchoolCalendar::today())?->id;
        $term = $terms->firstWhere('id', $termId) ?? $terms->firstWhere('id', $currentId) ?? $terms->first();

        $props = [
            'classes' => $classes->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => $c->display_name, 'section' => $c->yearGroup->section->name])->all(),
            'terms' => $terms->map(fn (Term $t) => ['id' => $t->id, 'name' => "{$t->academicYear->year_label} · {$t->name}"])->all(),
            'class_id' => $class?->id,
            'term_id' => $term?->id,
            'state' => 'ready',
            'message' => null,
            'rows' => [],
            'locked' => false,
            'can' => ['sync' => false, 'edit' => false, 'section' => false],
            'section' => null,
        ];
        if ($class === null) {
            return ['state' => 'no_class', 'message' => $classId !== null ? 'You may not open that class.' : 'There is no class for you to see. Class staff, heads, deputies and reception see classes here.'] + $props;
        }
        if ($term === null) {
            return ['state' => 'no_term', 'message' => 'No term has started yet.'] + $props;
        }

        $policy = new ReportAttendancePolicy;
        $locked = TermGate::lockedMessage($term, $class) !== null;
        $record = $access->canRecord($class) && ! $locked;
        $section = $class->yearGroup->section;
        $props['locked'] = $locked;
        $props['can'] = ['sync' => $record, 'edit' => $record, 'section' => ! $locked && $policy->syncSection($user, $section)];
        $props['section'] = ['id' => $section->id, 'name' => $section->name];

        $ids = TermTotals::studentIds($class, $term);
        $stored = ReportAttendance::with('updater:id,name')->where('term_id', $term->id)->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $props['rows'] = Student::whereIn('id', $ids)->orderBy('first_name')->orderBy('last_name')->get()->map(function (Student $s) use ($stored) {
            $row = $stored->get($s->id);

            return [
                'student_id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number,
                'days_of_school' => $row?->days_of_school, 'days_absent' => $row?->days_absent,
                'days_of_school_source' => $row?->days_of_school_source, 'days_absent_source' => $row?->days_absent_source,
                'updated_by' => $row?->updater?->name, 'updated_at' => $row?->updated_at?->toIso8601String(),
            ];
        })->all();
        if ($props['rows'] === []) {
            $props['state'] = 'no_students';
            $props['message'] = 'No students were on this class list in this term.';
        }

        return $props;
    }
}
