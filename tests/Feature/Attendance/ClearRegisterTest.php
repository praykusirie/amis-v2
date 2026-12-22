<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Core\Models\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

class ClearRegisterTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    public function test_class_staff_clear_todays_register_or_one_student(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a), $this->rowFor($b, 'absent')])->assertOk();

        $this->clearRegister($teacher, $this->y3, self::TODAY, $a)->assertOk()->assertJsonPath('cleared', 1);
        $this->assertSame([$b->id], DailyAttendance::pluck('student_id')->all());

        $this->clearRegister($teacher, $this->y3)->assertOk()->assertJsonPath('cleared', 1);
        $this->assertSame(0, DailyAttendance::count());
        $this->assertSame(2, AuditEvent::where('action', 'attendance.cleared')->count());
    }

    public function test_an_earlier_day_is_never_cleared_not_even_by_an_admin(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a)], '2027-02-08')->assertOk();

        $this->clearRegister($teacher, $this->y3, '2027-02-08')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->clearRegister($this->makeUser('admin'), $this->y3, '2027-02-08')->assertUnprocessable();
        $this->assertSame(1, DailyAttendance::count());
    }

    public function test_only_people_who_may_record_the_class_clear_it(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($this->homeroomOf($this->y3), $this->y3, [$this->rowFor($a)])->assertOk();

        $this->clearRegister($this->makeUser('head_of_primary', 'primary'), $this->y3)->assertForbidden();
        $this->clearRegister($this->homeroomOf($this->y4), $this->y3)->assertForbidden();
        $this->clearRegister($this->makeUser('admission_officer'), $this->y3)->assertForbidden();
        $this->assertSame(1, DailyAttendance::count());
    }
}
