<?php

namespace Tests\Feature\Attendance;

use App\Modules\Core\Models\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

class AttendanceAuditTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    public function test_every_write_is_audited_with_counts_and_never_a_name_or_a_note(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $b = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a, 'present'), $this->rowFor($b, 'absent', 'SECRET-NOTE-TEXT')])->assertOk();
        $this->clearRegister($teacher, $this->y3, self::TODAY, $b)->assertOk();

        $events = AuditEvent::where('action', 'like', 'attendance.%')->orderBy('id')->get();
        $this->assertSame(['attendance.recorded', 'attendance.cleared'], $events->pluck('action')->all());
        $this->assertSame(['present' => 1, 'absent' => 1], $events[0]->after_json['counts']);
        $this->assertSame(2, $events[0]->after_json['created']);
        $this->assertSame(['absent' => 1], $events[1]->before_json['counts']);

        $dump = json_encode($events->map->only(['actor_name', 'entity_id', 'before_json', 'after_json'])->all());
        foreach (['SECRET-NOTE-TEXT', $a->first_name, $a->last_name, $b->first_name, $b->last_name] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $dump);
        }
    }

    public function test_a_save_that_changes_nothing_writes_no_audit_row(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a)])->assertOk();
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a)])->assertOk();

        $this->assertSame(1, AuditEvent::where('action', 'like', 'attendance.%')->count());
    }
}
