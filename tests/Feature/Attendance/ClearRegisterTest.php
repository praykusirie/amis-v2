<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\DailyAttendanceTrash;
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

    public function test_any_earlier_day_can_be_cleared_by_whoever_may_record_it(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a)], '2027-02-08')->assertOk();

        $this->clearRegister($teacher, $this->y3, '2027-02-08')->assertOk()->assertJsonPath('cleared', 1);
        $this->assertSame(0, DailyAttendance::count());
        $this->assertSame(1, DailyAttendanceTrash::count());
    }

    public function test_only_people_who_may_record_the_class_clear_it(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($this->homeroomOf($this->y3), $this->y3, [$this->rowFor($a)])->assertOk();

        $this->clearRegister($this->makeUser('head_of_secondary', 'igcse'), $this->y3)->assertForbidden();
        $this->clearRegister($this->makeUser('deputy_lower_secondary', 'lower_secondary'), $this->y3)->assertForbidden();
        $this->clearRegister($this->homeroomOf($this->y4), $this->y3)->assertForbidden();
        $this->clearRegister($this->makeUser('admission_officer'), $this->y3)->assertForbidden();
        $this->assertSame(1, DailyAttendance::count());
    }
}
