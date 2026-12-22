<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

class SaveRegisterTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->teacher = $this->homeroomOf($this->y3);
    }

    private function primaryTerm(): LevelTerm
    {
        return LevelTerm::where('level', 'primary')->firstOrFail();
    }

    public function test_class_staff_save_today_and_the_row_carries_term_and_version(): void
    {
        $a = $this->enrolStudent($this->y3);
        $b = $this->enrolStudent($this->y3);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'present'), $this->rowFor($b, 'absent', 'Malaria')])
            ->assertOk()->assertJsonPath('saved', 2)->assertJsonPath('rows.1.version', 1)->assertJsonPath('rows.1.recorded_by', $this->teacher->name);

        $row = DailyAttendance::where('student_id', $b->id)->firstOrFail();
        $this->assertSame([$this->termRow->id, 'absent', 'Malaria', $this->teacher->id], [$row->term_id, $row->status, $row->note, $row->recorded_by]);
    }

    public function test_saving_the_same_register_again_changes_nothing(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)])->assertOk();

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'present', null, 0)])->assertOk()->assertJsonPath('saved', 0);

        $this->assertSame(1, DailyAttendance::count());
        $this->assertSame(1, DailyAttendance::first()->version);
        $this->assertSame(1, AuditEvent::where('action', 'like', 'attendance.%')->count());
    }

    public function test_status_and_note_are_validated(): void
    {
        $a = $this->enrolStudent($this->y3);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'sick')])->assertUnprocessable()->assertJsonValidationErrors('rows.0.status');
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'absent', str_repeat('x', 256))])->assertUnprocessable()->assertJsonValidationErrors('rows.0.note');
        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_a_future_day_is_refused(): void
    {
        $a = $this->enrolStudent($this->y3);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)], '2027-02-11')->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_today_is_school_time_not_utc(): void
    {
        $a = $this->enrolStudent($this->y3);
        // 23:30 UTC on the 10th is 02:30 on Thursday the 11th in Dar es Salaam.
        $this->travelTo(CarbonImmutable::parse('2027-02-10 23:30:00', 'UTC'));

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)], '2027-02-11')->assertOk();
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)], '2027-02-12')->assertUnprocessable();
    }

    public function test_a_weekend_and_a_closure_have_no_register(): void
    {
        $a = $this->enrolStudent($this->y3);
        SchoolClosure::factory()->create(['start_date' => '2027-02-09', 'end_date' => '2027-02-09']);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)], '2027-02-06')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)], '2027-02-09')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_a_day_outside_every_term_is_refused(): void
    {
        $a = $this->enrolStudent($this->y3);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)], '2026-12-22')->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'No open term for this date.');
    }

    public function test_only_students_on_the_list_that_day_are_accepted_and_one_bad_row_saves_nothing(): void
    {
        $a = $this->enrolStudent($this->y3);
        $stranger = $this->enrolStudent($this->y4);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a), $this->rowFor($stranger)])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a), $this->rowFor($a, 'absent')])->assertUnprocessable()->assertJsonValidationErrors('rows');

        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_a_second_writer_gets_a_conflict_with_the_stored_rows_and_nothing_is_saved(): void
    {
        $a = $this->enrolStudent($this->y3);
        $b = $this->enrolStudent($this->y3);
        $assistant = $this->homeroomOf($this->y3, 'assistant_teacher');
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'present')])->assertOk();

        $this->saveRegister($assistant, $this->y3, [$this->rowFor($a, 'absent', null, 0), $this->rowFor($b, 'late')])
            ->assertStatus(409)->assertJsonPath('rows.0.status', 'present')->assertJsonPath('rows.0.version', 1);

        $this->assertSame(['present'], DailyAttendance::pluck('status')->all());
        $this->saveRegister($assistant, $this->y3, [$this->rowFor($a, 'absent', null, 1)])->assertOk();
        $this->assertSame(2, DailyAttendance::where('student_id', $a->id)->value('version'));
    }

    public function test_a_closed_term_is_read_only_until_an_edit_window_opens(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->primaryTerm()->update(['status' => 'closed']);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)])->assertStatus(423);
        $this->assertSame(0, DailyAttendance::count());

        $this->primaryTerm()->update(['unlock_until' => now()->addDay()]);
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)])->assertOk();
    }

    public function test_a_released_term_is_read_only(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->primaryTerm()->update(['results_released' => true]);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)])->assertStatus(423);
    }

    public function test_a_day_never_recorded_can_be_backfilled_by_class_staff(): void
    {
        $a = $this->enrolStudent($this->y3);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'absent')], '2027-02-08')->assertOk()->assertJsonPath('saved', 1);

        $this->assertSame('attendance.backfilled', AuditEvent::where('action', 'like', 'attendance.%')->value('action'));
    }

    public function test_changing_a_recorded_earlier_day_needs_an_admin_and_a_reason(): void
    {
        $a = $this->enrolStudent($this->y3);
        $admin = $this->makeUser('admin');
        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a, 'absent')], '2027-02-08')->assertOk();
        $change = [$this->rowFor($a, 'present', null, 1)];

        $this->saveRegister($this->teacher, $this->y3, $change, '2027-02-08', 'Parent phoned the office')->assertUnprocessable();
        $this->saveRegister($admin, $this->y3, $change, '2027-02-08')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->saveRegister($admin, $this->y3, $change, '2027-02-08', 'too short')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame('absent', DailyAttendance::first()->status);

        $this->saveRegister($admin, $this->y3, $change, '2027-02-08', 'Parent phoned the office')->assertOk();
        $this->assertSame('present', DailyAttendance::first()->status);
        $this->assertSame('Parent phoned the office', AuditEvent::where('action', 'attendance.corrected')->firstOrFail()->after_json['reason']);
    }

    public function test_an_admin_records_any_class_today(): void
    {
        $a = $this->enrolStudent($this->y10);

        $this->saveRegister($this->makeUser('admin'), $this->y10, [$this->rowFor($a)])->assertOk();
    }

    public function test_a_student_who_left_before_the_day_is_not_accepted(): void
    {
        $a = $this->enrolStudent($this->y3);
        Enrollment::where('student_id', $a->id)->update(['status' => 'left', 'ends_on' => '2027-02-09']);

        $this->saveRegister($this->teacher, $this->y3, [$this->rowFor($a)])->assertUnprocessable();
    }
}
