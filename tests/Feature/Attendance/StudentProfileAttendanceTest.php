<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** The attendance ring on the student profile: this term only, only for viewers who may open the class. */
class StudentProfileAttendanceTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->travelTo('2027-02-10 09:00:00');
    }

    private function mark(Student $student, SchoolClass $class, string $status, string $date): void
    {
        DailyAttendance::create(['class_id' => $class->id, 'student_id' => $student->id, 'term_id' => $this->termRow->id, 'attendance_date' => $date, 'status' => $status, 'version' => 1]);
    }

    public function test_the_profile_shows_this_terms_counts_and_rate(): void
    {
        $s = $this->enrolStudent($this->y3);
        $this->mark($s, $this->y3, 'present', '2027-02-08');
        $this->mark($s, $this->y3, 'late', '2027-02-09');
        $this->mark($s, $this->y3, 'absent', '2027-02-05');
        $this->mark($s, $this->y3, 'excused', '2027-02-04');

        $this->actingAs($this->homeroomOf($this->y3))->get("/students/{$s->id}")
            ->assertInertia(fn ($page) => $page
                ->where('attendanceCard.total', 4)
                ->where('attendanceCard.present', 1)
                ->where('attendanceCard.late', 1)
                ->where('attendanceCard.absent', 1)
                ->where('attendanceCard.excused', 1)
                ->where('attendanceCard.rate', 50)
                ->where('attendanceCard.term', $this->termRow->name));
    }

    public function test_nothing_recorded_gives_no_rate_not_zero_percent(): void
    {
        $s = $this->enrolStudent($this->y3);

        $this->actingAs($this->homeroomOf($this->y3))->get("/students/{$s->id}")
            ->assertInertia(fn ($page) => $page->where('attendanceCard.total', 0)->where('attendanceCard.rate', null));
    }

    public function test_a_viewer_who_may_not_see_attendance_gets_no_card(): void
    {
        $s = $this->enrolStudent($this->y3);
        $this->mark($s, $this->y3, 'absent', '2027-02-09');

        $this->actingAs($this->makeUser('accountant'))->get("/students/{$s->id}")
            ->assertInertia(fn ($page) => $page->where('attendanceCard', null));
    }

    public function test_no_card_when_no_term_runs_today(): void
    {
        $this->travelTo('2027-06-15 09:00:00');
        $s = $this->enrolStudent($this->y3);

        $this->actingAs($this->homeroomOf($this->y3))->get("/students/{$s->id}")
            ->assertInertia(fn ($page) => $page->where('attendanceCard', null));
    }
}
