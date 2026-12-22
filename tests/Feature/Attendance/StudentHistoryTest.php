<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** R29: per-student history, newest first, only in classes the viewer may open, capped and paged. */
class StudentHistoryTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    private function mark(Student $student, SchoolClass $class, string $status, string $date, ?string $note = null): void
    {
        DailyAttendance::create(['class_id' => $class->id, 'student_id' => $student->id, 'term_id' => $this->termRow->id, 'attendance_date' => $date, 'status' => $status, 'note' => $note, 'version' => 1]);
    }

    public function test_r29_history_lists_newest_first_with_a_summary(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $s = $this->enrolStudent($this->y3);
        $this->mark($s, $this->y3, 'present', '2027-02-08');
        $this->mark($s, $this->y3, 'absent', '2027-02-09', 'Sick');
        $this->mark($s, $this->y3, 'late', '2027-02-10');

        $json = $this->actingAs($teacher)->getJson("/attendance/students/{$s->id}/history")->assertOk()->json();

        $this->assertSame(['2027-02-10', '2027-02-09', '2027-02-08'], array_column($json['rows'], 'date'));
        $this->assertSame(['present' => 1, 'absent' => 1, 'late' => 1, 'excused' => 0, 'total' => 3], $json['summary']);
        $this->assertSame($s->full_name, $json['student']['name']);
        $this->assertSame('Sick', $json['rows'][1]['note']);
        $this->assertSame($this->y3->display_name, $json['rows'][0]['class_name']);
        $this->assertFalse($json['has_more']);
    }

    public function test_r29_a_viewer_only_gets_the_history_of_students_in_their_scope(): void
    {
        $s = $this->enrolStudent($this->y3);
        $this->mark($s, $this->y3, 'absent', '2027-02-09');
        $allowed = [$this->homeroomOf($this->y3), $this->makeUser('head_of_primary', 'primary'), $this->makeUser('admission_officer'), $this->makeUser('admin')];
        $refused = [$this->homeroomOf($this->y4), $this->makeUser('head_of_secondary', 'igcse', 'lower_secondary'), $this->makeUser('deputy_lower_secondary', 'lower_secondary'), $this->makeUser('accountant'), $this->makeUser('parent')];

        foreach ($allowed as $user) {
            $this->actingAs($user)->getJson("/attendance/students/{$s->id}/history")->assertOk();
        }
        foreach ($refused as $user) {
            $this->actingAs($user)->getJson("/attendance/students/{$s->id}/history")->assertForbidden();
        }
        $this->actingAs($allowed[0])->getJson('/attendance/students/999999/history')->assertNotFound();
    }

    public function test_r29_after_a_move_each_viewer_sees_only_the_rows_of_their_own_class(): void
    {
        $s = $this->enrolStudent($this->y3);
        $this->mark($s, $this->y3, 'present', '2027-02-05');
        $this->mark($s, $this->y4, 'absent', '2027-02-09');
        Enrollment::where('student_id', $s->id)->update(['status' => 'transferred', 'ends_on' => '2027-02-09']);
        Enrollment::create(['student_id' => $s->id, 'academic_year_id' => $this->year->id, 'class_id' => $this->y4->id, 'status' => 'active', 'starts_on' => '2027-02-09']);

        $rowsFor = fn ($user) => array_column($this->actingAs($user)->getJson("/attendance/students/{$s->id}/history")->assertOk()->json('rows'), 'class_name');

        $this->assertSame([$this->y3->display_name], $rowsFor($this->homeroomOf($this->y3)));
        $this->assertSame([$this->y4->display_name], $rowsFor($this->homeroomOf($this->y4)));
        $this->assertSame([$this->y4->display_name, $this->y3->display_name], $rowsFor($this->makeUser('admin')));
    }

    public function test_r29_history_is_paged_and_capped(): void
    {
        config(['attendance.history_page_size' => 10, 'attendance.history_cap' => 25]);
        $s = $this->enrolStudent($this->y3);
        for ($i = 0; $i < 30; $i++) {
            $this->mark($s, $this->y3, 'present', date('Y-m-d', strtotime('2027-01-01 +'.$i.' days')));
        }
        $viewer = $this->makeUser('admin');
        $get = fn (int $page) => $this->actingAs($viewer)->getJson("/attendance/students/{$s->id}/history?page=$page");

        $one = $get(1)->assertOk()->json();
        $three = $get(3)->assertOk()->json();

        $this->assertCount(10, $one['rows']);
        $this->assertSame('2027-01-30', $one['rows'][0]['date']);
        $this->assertTrue($one['has_more']);
        $this->assertCount(5, $three['rows'], 'the cap of 25 rows ends page 3');
        $this->assertFalse($three['has_more']);
        $this->assertTrue($three['capped']);
        $this->assertSame('2027-01-06', $three['rows'][4]['date']);
        $get(4)->assertUnprocessable();
        $get(0)->assertUnprocessable();
    }
}
