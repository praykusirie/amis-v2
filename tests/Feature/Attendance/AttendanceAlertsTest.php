<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\AttendanceAlerts;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** R27 and R28: the two dashboard alerts. Fake school; the clock is moved with travelTo (Dar es Salaam). */
class AttendanceAlertsTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->admin = $this->makeUser('admin');
    }

    private function at(string $dateTime): void
    {
        $this->travelTo(CarbonImmutable::parse($dateTime, 'Africa/Dar_es_Salaam'));
    }

    private function mark(Student $student, SchoolClass $class, string $status, string $date): void
    {
        DailyAttendance::create(['class_id' => $class->id, 'student_id' => $student->id, 'term_id' => $this->termRow->id, 'attendance_date' => $date, 'status' => $status, 'version' => 1]);
    }

    /** @return array<string, mixed> */
    private function unrecorded(?User $user = null): array
    {
        $user ??= $this->admin;

        return app(AttendanceAlerts::class)->unrecorded((new AttendanceAccess($user->fresh()))->classes());
    }

    /** @return array<string, mixed> */
    private function absences(?User $user = null): array
    {
        $user ??= $this->admin;

        return app(AttendanceAlerts::class)->consecutiveAbsences((new AttendanceAccess($user->fresh()))->classes());
    }

    /** @return list<int> */
    private function unrecordedIds(?User $user = null): array
    {
        return array_column($this->unrecorded($user)['classes'], 'class_id');
    }

    public function test_r27_today_is_not_an_alert_before_ten_and_is_one_after(): void
    {
        $this->termRow->update(['start_date' => '2027-02-08']);
        $student = $this->enrolStudent($this->y3);
        $this->mark($student, $this->y3, 'present', '2027-02-08');
        $this->mark($student, $this->y3, 'present', '2027-02-09');

        $this->at('2027-02-10 09:59:00');
        $this->assertSame([], $this->unrecordedIds(), 'before 10:00 today does not count; the earlier days are recorded');

        $this->at('2027-02-10 10:00:00');
        $row = collect($this->unrecorded()['classes'])->firstWhere('class_id', $this->y3->id);
        $this->assertSame([1, true, ['2027-02-10']], [$row['days'], $row['includes_today'], $row['latest']]);
    }

    public function test_r27_a_class_with_one_record_is_recorded_and_a_class_without_students_is_not_an_alert(): void
    {
        $this->termRow->update(['start_date' => '2027-02-08']);
        $a = $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y3);
        foreach (['2027-02-08', '2027-02-09', '2027-02-10'] as $day) {
            $this->mark($a, $this->y3, 'present', $day); // one record is enough: the class was recorded
        }
        $this->at('2027-02-10 11:00:00');

        $this->assertNotContains($this->y3->id, $this->unrecordedIds(), 'a class with a record each day is recorded');
        $this->assertNotContains($this->y4->id, $this->unrecordedIds(), 'a class with no students is not an alert');
    }

    public function test_r27_earlier_school_days_of_the_term_always_count_and_weekends_and_closures_do_not(): void
    {
        $this->enrolStudent($this->y3);
        SchoolClosure::create(['start_date' => '2027-02-02', 'end_date' => '2027-02-02', 'reason' => 'Holiday']);
        $this->at('2027-02-10 07:00:00'); // before the cut-off, still counts the past

        $row = collect($this->unrecorded()['classes'])->firstWhere('class_id', $this->y3->id);
        // 4 Jan to 9 Feb: 27 weekdays, minus the closure on 2 Feb
        $this->assertSame(26, $row['days']);
        $this->assertFalse($row['includes_today']);
        $this->assertSame(['2027-02-09', '2027-02-08', '2027-02-05', '2027-02-04', '2027-02-03'], $row['latest'], 'newest first, no weekend (6 and 7 Feb), no closure');

        $this->at('2027-02-13 12:00:00'); // Saturday: today is not a school day, nothing is added for it
        $this->assertNotContains('2027-02-13', collect($this->unrecorded()['classes'])->firstWhere('class_id', $this->y3->id)['latest']);
        $this->at('2027-12-01 12:00:00'); // no term today: no alert at all
        $this->assertSame(['total' => 0, 'classes' => []], $this->unrecorded());
    }

    public function test_r27_a_student_who_joined_later_does_not_make_the_earlier_days_unrecorded(): void
    {
        $s = $this->enrolStudent($this->y3);
        Enrollment::where('student_id', $s->id)->update(['starts_on' => '2027-02-09']);
        $this->at('2027-02-10 10:30:00');

        $this->assertSame(['2027-02-10', '2027-02-09'], collect($this->unrecorded()['classes'])->firstWhere('class_id', $this->y3->id)['latest']);
    }

    public function test_r27_a_head_sees_the_alerts_of_their_own_classes_only(): void
    {
        $this->enrolStudent($this->y3);
        $this->enrolStudent($this->y10);
        $this->at('2027-02-10 10:30:00');
        $head = $this->makeUser('head_of_primary', 'primary');

        $this->assertSame([$this->y3->id], $this->unrecordedIds($head));
        $this->assertEqualsCanonicalizing([$this->y3->id, $this->y10->id], $this->unrecordedIds($this->admin));
        $this->assertSame([], $this->unrecordedIds($this->makeUser('accountant')));
    }

    public function test_r28_three_absent_school_days_in_a_row_raise_the_alert_and_any_other_day_breaks_the_run(): void
    {
        [$a, $b, $c, $d, $e] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $days = ['2027-02-04', '2027-02-05', '2027-02-08']; // Thu, Fri, Mon: the weekend between is skipped
        $this->at('2027-02-08 10:30:00');
        foreach ($days as $day) {
            $this->mark($a, $this->y3, 'absent', $day);
            $this->mark($b, $this->y3, $day === '2027-02-05' ? 'late' : 'absent', $day);
            $this->mark($c, $this->y3, $day === '2027-02-05' ? 'excused' : 'absent', $day);
            $this->mark($d, $this->y3, $day === '2027-02-05' ? 'present' : 'absent', $day);
            if ($day !== '2027-02-05') {
                $this->mark($e, $this->y3, 'absent', $day); // no record on the Friday
            }
        }

        $result = $this->absences();
        $this->assertSame($days, $result['days'], 'the last three school days, the weekend skipped');
        $this->assertSame([$a->id], array_column($result['students'], 'student_id'), 'late, excused, present or no record each break the run');
        $this->assertSame(1, $result['total']);
        $this->assertSame($this->y3->display_name, $result['students'][0]['class_name']);
    }

    public function test_r28_closures_are_skipped_and_two_absences_are_not_enough(): void
    {
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        SchoolClosure::create(['start_date' => '2027-02-09', 'end_date' => '2027-02-09', 'reason' => 'Holiday']);
        $this->at('2027-02-10 10:30:00');
        foreach (['2027-02-05', '2027-02-08', '2027-02-10'] as $day) { // the Tuesday closure is skipped
            $this->mark($a, $this->y3, 'absent', $day);
        }
        $this->mark($b, $this->y3, 'absent', '2027-02-08');
        $this->mark($b, $this->y3, 'absent', '2027-02-10');

        $result = $this->absences();
        $this->assertSame(['2027-02-05', '2027-02-08', '2027-02-10'], $result['days']);
        $this->assertSame([$a->id], array_column($result['students'], 'student_id'));
    }

    public function test_r28_today_counts_only_after_ten_so_a_morning_does_not_hide_the_run(): void
    {
        $a = $this->enrolStudent($this->y3);
        foreach (['2027-02-05', '2027-02-08', '2027-02-09'] as $day) {
            $this->mark($a, $this->y3, 'absent', $day);
        }
        $this->at('2027-02-10 08:00:00');
        $this->assertSame([$a->id], array_column($this->absences()['students'], 'student_id'), 'before 10:00 the unrecorded morning does not break the run');

        $this->at('2027-02-10 10:01:00');
        $this->assertSame([], $this->absences()['students'], 'after 10:00 today is a school day with no record, which breaks the run');
    }

    public function test_r28_the_alert_is_limited_to_the_viewers_classes(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->at('2027-02-09 10:30:00');
        foreach (['2027-02-05', '2027-02-08', '2027-02-09'] as $day) {
            $this->mark($a, $this->y3, 'absent', $day);
        }

        $this->assertCount(1, $this->absences()['students']);
        $this->assertCount(1, $this->absences($this->homeroomOf($this->y3))['students']);
        $this->assertSame([], $this->absences($this->homeroomOf($this->y4))['students']);
        $this->assertSame([], $this->absences($this->makeUser('head_of_secondary', 'igcse'))['students']);
    }

    public function test_r27_r28_the_alert_queries_do_not_grow_with_the_number_of_classes(): void
    {
        $this->at('2027-02-09 10:30:00');
        $measure = function (): array {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $counts = [];
            foreach (['unrecorded', 'absences'] as $alert) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $alert === 'unrecorded' ? $this->unrecorded() : $this->absences();
                $counts[] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            return $counts;
        };
        $add = function (int $n, string $prefix): void {
            for ($i = 0; $i < $n; $i++) {
                $class = SchoolClass::factory()->create(['year_group_id' => $this->y3->year_group_id, 'stream' => $prefix.$i]);
                $s = $this->enrolStudent($class);
                foreach (['2027-02-05', '2027-02-08', '2027-02-09'] as $day) {
                    $this->mark($s, $class, 'absent', $day);
                }
            }
        };

        $add(3, 'a');
        $few = $measure();
        $add(27, 'b');

        $this->assertSame($few, $measure());
        $this->assertGreaterThanOrEqual(30, $this->absences()['total']);
    }
}
