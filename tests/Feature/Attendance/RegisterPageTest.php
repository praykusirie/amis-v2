<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\Enrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

class RegisterPageTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    private function open(User $user, string $date = self::TODAY, $class = null): TestResponse
    {
        return $this->actingAs($user)->get('/attendance/register?class_id='.($class ?? $this->y3)->id.'&date='.$date);
    }

    public function test_rows_start_as_not_recorded_and_opening_the_page_writes_nothing(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);

        $this->open($teacher)->assertInertia(fn (AssertableInertia $p) => $p->component('attendance/register/index')->where('state', 'ready')
            ->where('rows.0.student_id', $a->id)->where('rows.0.status', null)->where('rows.0.version', 0)->where('can.record', true)->where('can.correct', false));
        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_a_date_without_a_term_shows_a_plain_message_not_an_error(): void
    {
        $this->open($this->homeroomOf($this->y3), '2026-12-22')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('state', 'no_term')->where('message', 'No open term for this date.')->where('rows', []));
    }

    public function test_weekend_closure_and_future_have_their_own_states(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        SchoolClosure::factory()->create(['start_date' => '2027-02-09', 'end_date' => '2027-02-09']);

        $this->open($teacher, '2027-02-06')->assertInertia(fn ($p) => $p->where('state', 'non_school'));
        $this->open($teacher, '2027-02-09')->assertInertia(fn ($p) => $p->where('state', 'non_school'));
        $this->open($teacher, '2027-02-11')->assertInertia(fn ($p) => $p->where('state', 'future'));
    }

    public function test_a_class_with_no_students_that_day_says_so(): void
    {
        $this->open($this->homeroomOf($this->y3))->assertInertia(fn ($p) => $p->where('state', 'no_students'));
    }

    public function test_a_class_outside_a_persons_scope_is_not_opened(): void
    {
        $this->open($this->homeroomOf($this->y4), self::TODAY, $this->y3)->assertInertia(fn ($p) => $p->where('state', 'no_class')->where('class_id', null));
    }

    public function test_reception_sees_the_register_but_cannot_record(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->open($this->makeUser('admission_officer'))->assertInertia(fn ($p) => $p->where('can.record', false)->where('rows.0.student_id', $a->id));
    }

    public function test_the_roster_follows_joins_withdrawals_and_transfers(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $joiner = $this->enrolStudent($this->y3);
        $leaver = $this->enrolStudent($this->y3);
        $mover = $this->enrolStudent($this->y3);
        Enrollment::where('student_id', $joiner->id)->update(['starts_on' => '2027-02-10']);
        Enrollment::where('student_id', $leaver->id)->update(['status' => 'left', 'ends_on' => '2027-02-09']);
        // Moved to Year 4 on the 10th: the old enrolment ends that day (exclusive), the new one starts that day.
        Enrollment::where('student_id', $mover->id)->update(['status' => 'transferred', 'ends_on' => '2027-02-10']);
        Enrollment::factory()->create(['student_id' => $mover->id, 'class_id' => $this->y4->id, 'academic_year_id' => $this->year->id, 'starts_on' => '2027-02-10']);

        $admin = $this->makeUser('admin');
        $on = fn (string $date, $class) => collect($this->open($admin, $date, $class)->original->getData()['page']['props']['rows'])->pluck('student_id')->sort()->values()->all();

        $this->assertSame(collect([$leaver->id, $mover->id])->sort()->values()->all(), $on('2027-02-08', $this->y3), 'before the join and the move');
        $this->assertSame(collect([$leaver->id, $mover->id])->sort()->values()->all(), $on('2027-02-09', $this->y3), 'left: the last day is inclusive');
        $this->assertSame([$joiner->id], $on('2027-02-10', $this->y3), 'a joiner is on the list from the first day; a leaver and a mover are not');
        $this->assertSame([$mover->id], $on('2027-02-10', $this->y4), 'on the move day the child is in the new class only');
    }
}
