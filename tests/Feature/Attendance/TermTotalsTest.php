<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Attendance\Support\TermTotals;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** R31 to R33 and R37: what a sync counts, what it never overwrites, and the term lock. Today is Wednesday 2027-02-10. */
class TermTotalsTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    private function record(SchoolClass $class, string $date, array $statuses): void
    {
        foreach ($statuses as $studentId => $status) {
            DailyAttendance::create(['class_id' => $class->id, 'student_id' => $studentId, 'term_id' => $this->termRow->id, 'attendance_date' => $date, 'status' => $status, 'version' => 1]);
        }
    }

    private function sync($actor, SchoolClass $class): TestResponse
    {
        return $this->actingAs($actor)->post('/attendance/term-totals/sync', ['class_id' => $class->id, 'term_id' => $this->termRow->id]);
    }

    private function edit($actor, SchoolClass $class, Student $student, array $numbers, string $reason = 'Corrected from the paper register'): TestResponse
    {
        return $this->actingAs($actor)->put('/attendance/term-totals', ['class_id' => $class->id, 'term_id' => $this->termRow->id, 'student_id' => $student->id, 'reason' => $reason] + $numbers);
    }

    private function totals(Student $s): ?ReportAttendance
    {
        return ReportAttendance::where('student_id', $s->id)->where('term_id', $this->termRow->id)->first();
    }

    public function test_r31_sync_counts_school_days_with_a_record_and_only_absent_days_as_absent(): void
    {
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->record($this->y3, '2027-02-05', [$a->id => 'present']);                    // only A saved: B's day still counts, the class was recorded
        $this->record($this->y3, '2027-02-08', [$a->id => 'present', $b->id => 'absent']);
        $this->record($this->y3, '2027-02-09', [$a->id => 'late', $b->id => 'excused']);  // late is present, excused is not absent
        $this->record($this->y3, '2027-02-10', [$a->id => 'absent', $b->id => 'present']);
        // 2027-02-04 has no record at all: not a school day for the totals.

        $this->sync($this->homeroomOf($this->y3), $this->y3)->assertRedirect();

        $this->assertSame([4, 1], [$this->totals($a)->days_of_school, $this->totals($a)->days_absent]);
        $this->assertSame([4, 1], [$this->totals($b)->days_of_school, $this->totals($b)->days_absent]);
        $this->assertSame(['auto', 'auto'], [$this->totals($a)->days_of_school_source, $this->totals($a)->days_absent_source]);
    }

    public function test_r31_a_closure_added_later_and_a_weekend_record_are_not_school_days(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->record($this->y3, '2027-02-03', [$a->id => 'absent']);
        $this->record($this->y3, '2027-02-06', [$a->id => 'absent']); // a Saturday
        $this->record($this->y3, '2027-02-08', [$a->id => 'present']);
        SchoolClosure::factory()->create(['start_date' => '2027-02-03', 'end_date' => '2027-02-03']);

        $this->sync($this->homeroomOf($this->y3), $this->y3)->assertRedirect();

        $this->assertSame([1, 0], [$this->totals($a)->days_of_school, $this->totals($a)->days_absent]);
    }

    public function test_r31_a_student_who_moved_is_counted_the_same_from_either_class(): void
    {
        $c = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $c->id, 'class_id' => $this->y3->id, 'academic_year_id' => $this->year->id, 'status' => 'transferred', 'starts_on' => '2027-01-04', 'ends_on' => '2027-02-08']);
        Enrollment::factory()->create(['student_id' => $c->id, 'class_id' => $this->y4->id, 'academic_year_id' => $this->year->id, 'status' => 'active', 'starts_on' => '2027-02-08']);
        $this->record($this->y3, '2027-02-05', [$c->id => 'present']);
        $this->record($this->y4, '2027-02-08', [$c->id => 'absent']);
        $this->record($this->y4, '2027-02-09', [$c->id => 'present']);

        $this->sync($this->homeroomOf($this->y4), $this->y4)->assertRedirect();
        $this->assertSame([3, 1], [$this->totals($c)->days_of_school, $this->totals($c)->days_absent]);

        $this->sync($this->homeroomOf($this->y3), $this->y3)->assertRedirect();
        $this->assertSame([3, 1], [$this->totals($c)->days_of_school, $this->totals($c)->days_absent]);
        $this->assertSame(1, ReportAttendance::count());
    }

    public function test_r31_computing_totals_runs_the_same_number_of_queries_for_3_and_30_students(): void
    {
        $ids = [];
        foreach (range(1, 30) as $i) {
            $s = $this->enrolStudent($this->y3);
            $ids[] = $s->id;
            $this->record($this->y3, '2027-02-08', [$s->id => 'absent']);
        }
        $queries = function (array $some) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            TermTotals::compute($this->termRow, $some);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($queries(array_slice($ids, 0, 3)), $queries($ids));
    }

    public function test_r31_a_second_sync_with_nothing_new_writes_nothing_and_logs_nothing(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->record($this->y3, '2027-02-08', [$a->id => 'present']);
        $teacher = $this->homeroomOf($this->y3);
        $this->sync($teacher, $this->y3);
        $stamp = $this->totals($a)->updated_at;
        $this->travel(5)->minutes();

        $this->sync($teacher, $this->y3)->assertRedirect();

        $this->assertEquals($stamp, $this->totals($a)->updated_at);
        $this->assertSame(1, AuditEvent::where('action', 'attendance.totals.synced')->count());
    }

    public function test_r32_sync_never_overwrites_a_typed_or_imported_number_but_fills_a_blank(): void
    {
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->record($this->y3, '2027-02-08', [$a->id => 'absent', $b->id => 'absent']);
        ReportAttendance::factory()->create(['student_id' => $a->id, 'term_id' => $this->termRow->id, 'days_of_school' => 70, 'days_absent' => 9, 'days_of_school_source' => 'auto', 'days_absent_source' => 'manual']);
        ReportAttendance::factory()->create(['student_id' => $b->id, 'term_id' => $this->termRow->id, 'days_of_school' => 61, 'days_absent' => null, 'days_of_school_source' => 'legacy', 'days_absent_source' => 'legacy']);

        $this->sync($this->homeroomOf($this->y3), $this->y3)->assertRedirect();

        $this->assertSame([1, 9], [$this->totals($a)->days_of_school, $this->totals($a)->days_absent]); // auto number refreshed, typed number kept
        $this->assertSame([61, 1], [$this->totals($b)->days_of_school, $this->totals($b)->days_absent]); // imported number kept, imported blank filled
        $this->assertSame(['legacy', 'auto'], [$this->totals($b)->days_of_school_source, $this->totals($b)->days_absent_source]);
    }

    public function test_r32_a_pupil_with_no_counted_school_day_gets_no_row_and_keeps_an_imported_blank(): void
    {
        [$a, $b, $c] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        ReportAttendance::factory()->legacy(null, 4)->create(['student_id' => $b->id, 'term_id' => $this->termRow->id]);
        ReportAttendance::factory()->create(['student_id' => $c->id, 'term_id' => $this->termRow->id, 'days_of_school' => 5, 'days_absent' => 1]);

        $this->sync($this->homeroomOf($this->y3), $this->y3)->assertRedirect();

        $this->assertNull($this->totals($a)); // nothing recorded: no row, so a card prints blank and not "0"
        $this->assertSame([null, 4], [$this->totals($b)->days_of_school, $this->totals($b)->days_absent]);
        $this->assertSame([null, null], [$this->totals($c)->days_of_school, $this->totals($c)->days_absent]); // an auto number with no register behind it goes blank
    }

    public function test_r32_an_auto_blank_is_filled(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->record($this->y3, '2027-02-08', [$a->id => 'present']);
        ReportAttendance::factory()->create(['student_id' => $a->id, 'term_id' => $this->termRow->id, 'days_of_school' => null, 'days_absent' => null]);

        $this->sync($this->homeroomOf($this->y3), $this->y3);

        $this->assertSame([1, 0], [$this->totals($a)->days_of_school, $this->totals($a)->days_absent]);
    }

    public function test_r33_a_closed_term_refuses_sync_and_edit_without_an_edit_window(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->record($this->y3, '2027-02-08', [$a->id => 'present']);
        $teacher = $this->homeroomOf($this->y3);
        $level = LevelTerm::where('term_id', $this->termRow->id)->where('level', 'primary')->firstOrFail();
        $level->update(['status' => 'closed']);

        $this->sync($teacher, $this->y3)->assertSessionHasErrors('term');
        $this->edit($teacher, $this->y3, $a, ['days_absent' => 1])->assertSessionHasErrors('term');
        $this->assertSame(0, ReportAttendance::count());

        $level->update(['unlock_until' => now()->addHour()]);
        $this->sync($teacher, $this->y3)->assertSessionHasNoErrors();
        $this->assertSame(1, ReportAttendance::count());
    }

    public function test_r33_a_released_term_refuses_sync_and_edit(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->record($this->y3, '2027-02-08', [$a->id => 'present']);
        LevelTerm::where('term_id', $this->termRow->id)->where('level', 'primary')->firstOrFail()->update(['results_released' => true]);

        $teacher = $this->homeroomOf($this->y3);

        $this->sync($teacher, $this->y3)->assertSessionHasErrors('term');
        $this->edit($teacher, $this->y3, $a, ['days_absent' => 1])->assertSessionHasErrors('term');
        $this->assertSame(0, ReportAttendance::count());
    }

    public function test_r33_values_change_only_on_a_sync_never_when_the_page_or_the_register_is_read_or_saved(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a, 'absent')])->assertOk();
        $this->assertSame(0, ReportAttendance::count());

        $this->actingAs($teacher)->get('/attendance/term-totals?class_id='.$this->y3->id)->assertOk();
        $this->assertSame(0, ReportAttendance::count());

        $this->sync($teacher, $this->y3);
        $before = $this->totals($a)->only(['days_of_school', 'days_absent']);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($this->enrolStudent($this->y3), 'absent')], '2027-02-08')->assertOk();
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a, 'present', null, 1)])->assertOk();
        $this->actingAs($teacher)->get('/attendance/term-totals?class_id='.$this->y3->id)->assertOk();

        $this->assertSame($before, $this->totals($a)->only(['days_of_school', 'days_absent']));
    }

    public function test_r37_a_legacy_row_may_hold_blank_days_and_no_updater_and_one_row_per_student_and_term(): void
    {
        $s = Student::factory()->create();
        $row = ReportAttendance::factory()->create(['student_id' => $s->id, 'term_id' => $this->termRow->id, 'days_of_school' => null, 'days_absent' => 4, 'days_of_school_source' => 'legacy', 'days_absent_source' => 'legacy', 'updated_by' => null]);

        $this->assertNull($row->fresh()->days_of_school);
        $this->assertNull($row->fresh()->updated_by);
        $this->assertSame('legacy', $row->fresh()->days_of_school_source);
        $this->expectException(UniqueConstraintViolationException::class);
        ReportAttendance::factory()->create(['student_id' => $s->id, 'term_id' => $this->termRow->id]);
    }

    public function test_the_absent_rule_lives_in_one_place(): void
    {
        $this->assertSame(['absent'], TermTotals::ABSENT_STATUSES);
    }
}
