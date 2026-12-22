<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Actions\ClearRegisterAction;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\DailyAttendanceTrash;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** Heads recording, the 90-day Trash for cleared registers, restore and purge. */
class AttendanceTrashTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    private User $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
        $this->head = $this->makeUser('head_of_primary', 'primary');
    }

    private function restore(User $actor, DailyAttendanceTrash $entry): TestResponse
    {
        return $this->actingAs($actor)->post("/attendance/trash/{$entry->id}/restore");
    }

    /** A register recorded by the teacher, then cleared by them: returns the Trash entry and the pupils. */
    private function clearedRegister(string $date = '2027-02-08'): array
    {
        $teacher = $this->homeroomOf($this->y3);
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a), $this->rowFor($b, 'absent', 'SECRET-NOTE')], $date)->assertOk();
        $this->clearRegister($teacher, $this->y3, $date)->assertOk();

        return [DailyAttendanceTrash::firstOrFail(), $a, $b, $teacher];
    }

    // R40-R44: heads
    public function test_a_head_records_and_clears_inside_their_own_sections_under_the_same_rules(): void
    {
        $a = $this->enrolStudent($this->y3);

        $this->saveRegister($this->head, $this->y3, [$this->rowFor($a, 'absent')])->assertOk();
        $this->saveRegister($this->head, $this->y3, [$this->rowFor($a, 'present', null, 1)], '2027-02-06')->assertUnprocessable(); // weekend
        $this->saveRegister($this->head, $this->y3, [$this->rowFor($a)], '2027-02-11')->assertUnprocessable(); // future
        $this->saveRegister($this->head, $this->y3, [$this->rowFor($this->enrolStudent($this->y4))])->assertUnprocessable(); // not on this class list
        SchoolClosure::factory()->create(['start_date' => '2027-02-09', 'end_date' => '2027-02-09']);
        $this->saveRegister($this->head, $this->y3, [$this->rowFor($a)], '2027-02-09')->assertUnprocessable();
        LevelTerm::where('level', 'primary')->update(['status' => 'closed']);
        $this->saveRegister($this->head, $this->y3, [$this->rowFor($a, 'late', null, 1)])->assertStatus(423);
        $this->clearRegister($this->head, $this->y3)->assertStatus(423);
        $this->assertSame('absent', DailyAttendance::firstOrFail()->status);
    }

    public function test_a_head_of_another_section_and_deputies_cannot_record(): void
    {
        $a = $this->enrolStudent($this->y3);
        $other = $this->makeUser('head_of_secondary', 'igcse');

        $this->saveRegister($other, $this->y3, [$this->rowFor($a)])->assertForbidden();
        $this->saveRegister($this->makeUser('deputy_lower_secondary', 'lower_secondary'), $this->y3, [$this->rowFor($a)])->assertForbidden();
        $this->saveRegister($this->head, $this->y10, [$this->rowFor($this->enrolStudent($this->y10))])->assertForbidden();
        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_a_heads_recording_is_audited_with_counts_only(): void
    {
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($this->head, $this->y3, [$this->rowFor($a, 'absent', 'SECRET-NOTE')])->assertOk();

        $event = AuditEvent::where('action', 'attendance.recorded')->firstOrFail();
        $this->assertSame($this->head->id, $event->actor_id);
        $this->assertSame(['absent' => 1], $event->after_json['counts']);
        $this->assertStringNotContainsString('SECRET-NOTE', json_encode($event->after_json));
    }

    // R45-R47: clear archives
    public function test_clearing_any_day_archives_ids_statuses_and_notes_without_names(): void
    {
        [$entry, $a, $b, $teacher] = $this->clearedRegister();

        $this->assertSame(0, DailyAttendance::count());
        $this->assertSame($teacher->id, $entry->cleared_by);
        $this->assertSame('2027-02-08', $entry->attendance_date->toDateString());
        $this->assertSame($entry->cleared_at->copy()->addDays(90)->toDateTimeString(), $entry->purge_after->toDateTimeString());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($entry->payload, 'student_id'));
        $this->assertStringNotContainsString($a->last_name, json_encode($entry->payload));
        $this->assertContains('SECRET-NOTE', array_column($entry->payload, 'note'));
    }

    public function test_a_failed_archive_clears_nothing(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a)])->assertOk();
        DailyAttendanceTrash::creating(fn () => throw new \RuntimeException('archive failed'));

        try {
            app(ClearRegisterAction::class)->execute(['class_id' => $this->y3->id, 'date' => self::TODAY], $teacher);
            $this->fail('the clear should have failed');
        } catch (\RuntimeException) {
        }

        $this->assertSame(1, DailyAttendance::count());
        $this->assertSame(0, DailyAttendanceTrash::count());
    }

    public function test_clearing_one_pupil_archives_only_that_row(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        [$a, $b] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a), $this->rowFor($b)])->assertOk();

        $this->clearRegister($teacher, $this->y3, self::TODAY, $a)->assertOk();

        $this->assertSame([$a->id], array_column(DailyAttendanceTrash::firstOrFail()->payload, 'student_id'));
        $this->assertSame([$b->id], DailyAttendance::pluck('student_id')->all());
    }

    // R48-R54: restore
    public function test_a_head_restores_the_register_exactly_and_it_is_audited(): void
    {
        [$entry, $a, $b, $teacher] = $this->clearedRegister();

        $this->restore($this->head, $entry)->assertRedirect();

        $rows = DailyAttendance::orderBy('student_id')->get();
        $this->assertSame([$a->id, $b->id], $rows->pluck('student_id')->all());
        $this->assertSame(['present', 'absent'], $rows->pluck('status')->all());
        $this->assertSame('SECRET-NOTE', $rows[1]->note);
        $this->assertSame($teacher->id, $rows[1]->recorded_by);
        $entry->refresh();
        $this->assertSame($this->head->id, $entry->restored_by);
        $event = AuditEvent::where('action', 'attendance.restored')->firstOrFail();
        $this->assertSame(['present' => 1, 'absent' => 1], $event->after_json['counts']);
        $this->assertStringNotContainsString('SECRET-NOTE', json_encode($event->after_json));
    }

    public function test_restore_needs_the_trash_right_and_access_to_the_class(): void
    {
        [$entry, , , $teacher] = $this->clearedRegister();

        $this->restore($teacher, $entry)->assertForbidden(); // may record, holds no trash.restore
        $this->restore($this->makeUser('head_of_secondary', 'igcse'), $entry)->assertForbidden(); // trash.restore, wrong section
        $this->restore($this->makeUser('deputy_lower_secondary', 'lower_secondary'), $entry)->assertForbidden(); // trash.restore, view only
        $granted = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($granted, $this->y3, 'assistant');
        $granted->givePermissionTo(Permission::findByName('trash.restore'));
        $this->restore($granted, $entry)->assertRedirect(); // both rights

        $this->assertSame(2, DailyAttendance::count());
    }

    public function test_restore_is_refused_when_attendance_was_recorded_again(): void
    {
        [$entry, $a, , $teacher] = $this->clearedRegister();
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a, 'late')], '2027-02-08')->assertOk();

        $this->restore($this->head, $entry)->assertSessionHasErrors('trash');

        $this->assertSame(1, DailyAttendance::count());
        $this->assertNull($entry->fresh()->restored_at);
    }

    public function test_restore_is_refused_in_a_locked_term_and_for_a_pupil_who_left(): void
    {
        [$entry, $a] = $this->clearedRegister();
        Enrollment::where('student_id', $a->id)->update(['status' => 'left', 'ends_on' => '2027-02-07']);
        $this->restore($this->head, $entry)->assertSessionHasErrors('trash');
        Enrollment::where('student_id', $a->id)->update(['status' => 'active', 'ends_on' => null]);

        LevelTerm::where('level', 'primary')->update(['status' => 'closed']);
        $this->restore($this->head, $entry)->assertStatus(423);

        $this->assertSame(0, DailyAttendance::count());
    }

    public function test_an_entry_restores_once_and_never_after_90_days(): void
    {
        [$entry] = $this->clearedRegister();
        $this->restore($this->head, $entry)->assertRedirect();
        // Cleared again, so no rows block a second restore: only "already restored" can refuse it.
        $this->clearRegister($this->head, $this->y3, '2027-02-08')->assertOk();
        $this->restore($this->head, $entry)->assertSessionHasErrors(['trash' => 'This register was already restored.']);
        $this->assertSame(0, DailyAttendance::count());

        $old = DailyAttendanceTrash::factory()->create(['class_id' => $this->y3->id, 'term_id' => $this->termRow->id, 'attendance_date' => '2027-02-03', 'purge_after' => now()->subDay(), 'payload' => []]);
        $this->restore($this->head, $old)->assertSessionHasErrors('trash');
    }

    // R55-R57: purge
    public function test_purge_removes_only_entries_past_their_date_and_is_idempotent(): void
    {
        $keep = DailyAttendanceTrash::factory()->create(['class_id' => $this->y3->id, 'term_id' => $this->termRow->id, 'purge_after' => now()->addDay(), 'payload' => [['student_id' => 1, 'status' => 'absent', 'note' => 'SECRET-NOTE', 'recorded_by' => null, 'version' => 1]]]);
        DailyAttendanceTrash::factory()->create(['class_id' => $this->y3->id, 'term_id' => $this->termRow->id, 'purge_after' => now()->subMinute(), 'payload' => [['student_id' => 2, 'status' => 'absent', 'note' => 'SECRET-NOTE', 'recorded_by' => null, 'version' => 1]]]);

        $this->artisan('attendance:purge-trash')->assertSuccessful();
        $this->artisan('attendance:purge-trash')->assertSuccessful();

        $this->assertSame([$keep->id], DailyAttendanceTrash::pluck('id')->all());
        $events = AuditEvent::where('action', 'attendance.trash_purged')->get();
        $this->assertCount(1, $events);
        $this->assertSame(['entries' => 1, 'rows' => 1], $events[0]->after_json);
        $this->assertStringNotContainsString('SECRET-NOTE', json_encode($events[0]->after_json));
    }

    public function test_the_purge_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('attendance:purge-trash')->assertSuccessful();
    }

    // R58-R59: the page
    public function test_the_trash_list_is_scoped_and_costs_the_same_number_of_queries_for_one_entry_or_ten(): void
    {
        $viewer = $this->makeUser('admission_officer');
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->head)->get('/attendance/register?class_id='.$this->y3->id.'&date='.self::TODAY)->assertOk();

            return count(DB::getQueryLog());
        };
        DailyAttendanceTrash::factory()->create(['class_id' => $this->y3->id, 'term_id' => $this->termRow->id, 'cleared_by' => $this->head->id, 'payload' => [['student_id' => 1, 'status' => 'absent', 'note' => null, 'recorded_by' => null, 'version' => 1]]]);
        $count(); // first request warms the permission cache
        $one = $count();
        foreach ($this->makeManyUsers(9) as $u) {
            DailyAttendanceTrash::factory()->create(['class_id' => $this->y3->id, 'term_id' => $this->termRow->id, 'cleared_by' => $u->id, 'payload' => []]);
        }
        $this->assertSame($one, $count());

        $this->actingAs($this->head)->get('/attendance/register?class_id='.$this->y3->id)->assertInertia(fn (AssertableInertia $p) => $p->has('trash', 10)->where('can.restore', true));
        $this->actingAs($viewer)->get('/attendance/register?class_id='.$this->y3->id)->assertInertia(fn (AssertableInertia $p) => $p->where('trash', []));
        $this->actingAs($this->homeroomOf($this->y3))->get('/attendance/register?class_id='.$this->y3->id)->assertInertia(fn (AssertableInertia $p) => $p->has('trash', 10)->where('can.restore', false));
    }

    /** @return list<User> */
    private function makeManyUsers(int $n): array
    {
        return array_map(fn () => User::factory()->create(), range(1, $n));
    }
}
