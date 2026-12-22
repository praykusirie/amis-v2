<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Actions\SyncTermTotalsAction;
use App\Modules\Attendance\Jobs\SyncSectionTermTotalsJob;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AttendanceWorld;
use Tests\TestCase;

/** Manual edits (R31 to R33), who may do what, the page, the section job, the audit, and the read path report cards use (R34). */
class TermTotalsEditAccessTest extends TestCase
{
    use AttendanceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceSetUp();
    }

    private function edit(User $actor, Student $student, array $numbers, string $reason = 'Corrected from the paper register', $class = null): TestResponse
    {
        return $this->actingAs($actor)->put('/attendance/term-totals', ['class_id' => ($class ?? $this->y3)->id, 'term_id' => $this->termRow->id, 'student_id' => $student->id, 'reason' => $reason] + $numbers);
    }

    private function sync(User $actor, $class = null): TestResponse
    {
        return $this->actingAs($actor)->post('/attendance/term-totals/sync', ['class_id' => ($class ?? $this->y3)->id, 'term_id' => $this->termRow->id]);
    }

    private function totals(Student $s): ?ReportAttendance
    {
        return ReportAttendance::where('student_id', $s->id)->where('term_id', $this->termRow->id)->first();
    }

    public function test_a_manual_edit_marks_only_the_fields_sent_as_manual_and_a_later_sync_keeps_them(): void
    {
        $a = $this->enrolStudent($this->y3);
        $teacher = $this->homeroomOf($this->y3);
        DailyAttendance::create(['class_id' => $this->y3->id, 'student_id' => $a->id, 'term_id' => $this->termRow->id, 'attendance_date' => '2027-02-08', 'status' => 'present', 'version' => 1]);
        $this->sync($teacher);

        $this->edit($teacher, $a, ['days_absent' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['auto', 'manual', 1], [$this->totals($a)->days_of_school_source, $this->totals($a)->days_absent_source, $this->totals($a)->days_absent]);
        $this->assertSame($teacher->id, $this->totals($a)->updated_by);

        $this->edit($teacher, $a, ['days_of_school' => 50])->assertSessionHasNoErrors();
        $this->sync($teacher);
        $this->assertSame([50, 1], [$this->totals($a)->days_of_school, $this->totals($a)->days_absent]);
    }

    public function test_a_manual_edit_on_a_student_with_no_row_creates_it_and_leaves_the_other_field_for_a_sync(): void
    {
        $a = $this->enrolStudent($this->y3);

        $this->edit($this->homeroomOf($this->y3), $a, ['days_of_school' => 0])->assertSessionHasNoErrors();

        $row = $this->totals($a);
        $this->assertSame([0, null, 'manual', 'auto'], [$row->days_of_school, $row->days_absent, $row->days_of_school_source, $row->days_absent_source]);
    }

    public function test_a_manual_edit_needs_a_reason_of_ten_characters_a_number_and_a_possible_pair(): void
    {
        $a = $this->enrolStudent($this->y3);
        $teacher = $this->homeroomOf($this->y3);

        $this->edit($teacher, $a, ['days_absent' => 1], 'too short')->assertSessionHasErrors('reason');
        $this->edit($teacher, $a, [])->assertSessionHasErrors(['days_of_school', 'days_absent']);
        $this->edit($teacher, $a, ['days_of_school' => 10, 'days_absent' => 11])->assertSessionHasErrors('days_absent');
        $this->edit($teacher, $a, ['days_absent' => -1])->assertSessionHasErrors('days_absent');
        $this->assertSame(0, ReportAttendance::count());
    }

    public function test_a_manual_edit_refuses_a_student_who_was_not_on_the_class_list(): void
    {
        $other = $this->enrolStudent($this->y4);

        $this->edit($this->homeroomOf($this->y3), $other, ['days_absent' => 1])->assertSessionHasErrors('student_id');
        $this->assertSame(0, ReportAttendance::count());
    }

    public function test_who_may_sync_and_edit_a_class_follows_the_register_and_reception_only_views(): void
    {
        $a = $this->enrolStudent($this->y3);
        $yes = ['admin' => $this->makeUser('admin'), 'super_admin' => $this->makeUser('super_admin'), 'head_of_primary' => $this->makeUser('head_of_primary', 'primary'),
            'homeroom' => $this->homeroomOf($this->y3), 'assistant' => $this->homeroomOf($this->y3, 'assistant_teacher')];
        $no = ['reception' => $this->makeUser('admission_officer'), 'head_of_secondary' => $this->makeUser('head_of_secondary', 'igcse'),
            'deputy_lower' => $this->makeUser('deputy_lower_secondary', 'lower_secondary'), 'other_teacher' => $this->homeroomOf($this->y4),
            'subject_teacher' => $this->makeUser('subject_teacher', 'primary'), 'accountant' => $this->makeUser('accountant'), 'parent' => $this->makeUser('parent')];

        foreach ($yes as $name => $user) {
            $this->sync($user)->assertRedirect();
            $this->edit($user, $a, ['days_absent' => 0])->assertSessionHasNoErrors();
        }
        foreach ($no as $name => $user) {
            $this->sync($user)->assertForbidden();
            $this->edit($user, $a, ['days_absent' => 5])->assertForbidden();
        }
        $this->assertSame(0, $this->totals($a)->days_absent);
    }

    public function test_reception_stays_view_only_even_when_given_the_record_permission_and_every_section(): void
    {
        $a = $this->enrolStudent($this->y3);
        $reception = $this->makeUser('admission_officer');
        $reception->givePermissionTo('attendance.daily.manage');
        $reception->sections()->sync(Section::pluck('id'));

        $this->sync($reception)->assertForbidden();
        $this->edit($reception, $a, ['days_absent' => 1])->assertForbidden();
        $this->assertSame(0, ReportAttendance::count());
    }

    public function test_the_action_refuses_a_person_whose_right_was_taken_away_after_the_request_began(): void
    {
        $a = $this->enrolStudent($this->y3);
        $teacher = $this->homeroomOf($this->y3);
        ClassStaff::where('user_id', $teacher->id)->delete();

        $this->expectException(AuthorizationException::class);
        app(SyncTermTotalsAction::class)->execute($this->y3->id, $this->termRow->id, $teacher);
    }

    public function test_the_page_shows_the_class_with_blanks_and_zeros_as_they_are_and_never_computes(): void
    {
        [$a, $b, $c] = [$this->enrolStudent($this->y3), $this->enrolStudent($this->y3), $this->enrolStudent($this->y3)];
        foreach ([$a, $b, $c] as $i => $student) {
            $student->update(['first_name' => 'Pupil'.$i]); // the page sorts by first name
        }
        ReportAttendance::factory()->create(['student_id' => $a->id, 'term_id' => $this->termRow->id, 'days_of_school' => 0, 'days_absent' => 0]);
        ReportAttendance::factory()->legacy(null, 4)->create(['student_id' => $b->id, 'term_id' => $this->termRow->id]);
        DailyAttendance::create(['class_id' => $this->y3->id, 'student_id' => $c->id, 'term_id' => $this->termRow->id, 'attendance_date' => '2027-02-08', 'status' => 'absent', 'version' => 1]);

        $this->actingAs($this->homeroomOf($this->y3))->get('/attendance/term-totals?class_id='.$this->y3->id.'&term_id='.$this->termRow->id)
            ->assertInertia(fn (AssertableInertia $p) => $p->component('attendance/term-totals/index')->where('state', 'ready')->where('can.sync', true)->where('can.section', false)
                ->where('rows.0.days_of_school', 0)->where('rows.0.days_absent', 0)
                ->where('rows.1.days_of_school', null)->where('rows.1.days_absent', 4)->where('rows.1.days_of_school_source', 'legacy')
                ->where('rows.2.days_of_school', null)->where('rows.2.days_of_school_source', null));
        $this->assertSame(2, ReportAttendance::count());
    }

    public function test_reception_sees_the_page_read_only_and_an_accountant_does_not_see_it(): void
    {
        $this->enrolStudent($this->y3);

        $this->actingAs($this->makeUser('admission_officer'))->get('/attendance/term-totals?class_id='.$this->y3->id)
            ->assertInertia(fn ($p) => $p->where('state', 'ready')->where('can.sync', false)->where('can.edit', false)->where('can.section', false));
        $this->actingAs($this->makeUser('accountant'))->get('/attendance/term-totals')->assertForbidden();
    }

    public function test_a_locked_term_shows_read_only_on_the_page(): void
    {
        $this->enrolStudent($this->y3);
        LevelTerm::where('term_id', $this->termRow->id)->where('level', 'primary')->firstOrFail()->update(['status' => 'closed']);

        $this->actingAs($this->homeroomOf($this->y3))->get('/attendance/term-totals?class_id='.$this->y3->id)
            ->assertInertia(fn ($p) => $p->where('locked', true)->where('can.sync', false)->where('can.edit', false));
    }

    public function test_a_whole_section_is_queued_only_by_someone_who_may_record_every_class_in_it(): void
    {
        Queue::fake();
        $primary = Section::where('code', 'primary')->firstOrFail();
        $body = ['section_id' => $primary->id, 'term_id' => $this->termRow->id];

        $this->actingAs($this->homeroomOf($this->y3))->post('/attendance/term-totals/sync-section', $body)->assertForbidden();
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->post('/attendance/term-totals/sync-section', $body)->assertForbidden();
        $this->actingAs($this->makeUser('admission_officer'))->post('/attendance/term-totals/sync-section', $body)->assertForbidden();
        Queue::assertNothingPushed();

        $this->actingAs($this->makeUser('head_of_primary', 'primary'))->post('/attendance/term-totals/sync-section', $body)->assertRedirect();
        $this->actingAs($this->makeUser('admin'))->post('/attendance/term-totals/sync-section', $body)->assertRedirect();
        Queue::assertPushed(SyncSectionTermTotalsJob::class, 2);
    }

    public function test_the_section_job_syncs_each_class_skips_a_locked_term_and_audits_counts_only(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $a = $this->enrolStudent($this->y3);
        $b = $this->enrolStudent($this->y4);
        foreach ([[$this->y3, $a], [$this->y4, $b]] as [$class, $s]) {
            DailyAttendance::create(['class_id' => $class->id, 'student_id' => $s->id, 'term_id' => $this->termRow->id, 'attendance_date' => '2027-02-08', 'status' => 'absent', 'version' => 1]);
        }
        $section = Section::where('code', 'primary')->firstOrFail();

        (new SyncSectionTermTotalsJob($head->id, $section->id, $this->termRow->id))->handle(app(SyncTermTotalsAction::class));

        $this->assertSame([1, 1], [$this->totals($a)->days_absent, $this->totals($b)->days_absent]);
        $event = AuditEvent::where('action', 'attendance.totals.section_synced')->firstOrFail();
        $this->assertEquals(['written' => 4, 'skipped_locked' => 0], array_intersect_key($event->after_json, ['written' => 0, 'skipped_locked' => 0]));
        $this->assertGreaterThanOrEqual(2, $event->after_json['classes']);

        ReportAttendance::query()->delete();
        LevelTerm::where('term_id', $this->termRow->id)->where('level', 'primary')->firstOrFail()->update(['status' => 'closed']);
        (new SyncSectionTermTotalsJob($head->id, $section->id, $this->termRow->id))->handle(app(SyncTermTotalsAction::class));
        $this->assertSame(0, ReportAttendance::count());
        $this->assertGreaterThanOrEqual(2, AuditEvent::where('action', 'attendance.totals.section_synced')->latest('id')->first()->after_json['skipped_locked']);
    }

    public function test_the_section_job_skips_classes_the_person_may_no_longer_record(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        DailyAttendance::create(['class_id' => $this->y3->id, 'student_id' => $a->id, 'term_id' => $this->termRow->id, 'attendance_date' => '2027-02-08', 'status' => 'absent', 'version' => 1]);

        (new SyncSectionTermTotalsJob($teacher->id, Section::where('code', 'primary')->value('id'), $this->termRow->id))->handle(app(SyncTermTotalsAction::class));

        $this->assertSame(1, ReportAttendance::count()); // only the class they teach
        $this->assertGreaterThan(0, AuditEvent::where('action', 'attendance.totals.section_synced')->firstOrFail()->after_json['skipped_forbidden']);
    }

    public function test_the_audit_holds_counts_and_ids_never_a_name_or_a_register_note(): void
    {
        $teacher = $this->homeroomOf($this->y3);
        $a = $this->enrolStudent($this->y3);
        $this->saveRegister($teacher, $this->y3, [$this->rowFor($a, 'absent', 'SECRET-NOTE-TEXT')])->assertOk();
        $this->sync($teacher);
        $this->edit($teacher, $a, ['days_of_school' => 40, 'days_absent' => 2], 'Parent sent a medical letter');

        $events = AuditEvent::whereIn('action', ['attendance.totals.synced', 'attendance.totals.edited'])->orderBy('id')->get();
        $this->assertSame(['attendance.totals.synced', 'attendance.totals.edited'], $events->pluck('action')->all());
        $this->assertSame(1, $events[0]->after_json['students']);
        $this->assertSame(2, $events[1]->after_json['days_absent']);
        $this->assertSame('Parent sent a medical letter', $events[1]->after_json['reason']);

        $dump = json_encode($events->map->only(['actor_name', 'entity_id', 'before_json', 'after_json'])->all());
        foreach (['SECRET-NOTE-TEXT', $a->first_name, $a->last_name] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $dump);
        }
    }

    public function test_r34_report_cards_read_only_report_attendance_and_the_read_path_is_documented(): void
    {
        $design = (string) file_get_contents(base_path('docs/02-design.md'));
        $this->assertStringContainsString('Phase 4 report cards read attendance ONLY from `report_attendance`', $design);
        $this->assertStringContainsString('a zero prints as 0 and a NULL as blank', $design);

        // The page hands the stored numbers on exactly: 0 stays 0 and a blank stays null, so the card can print them as the design says.
        $a = $this->enrolStudent($this->y3);
        ReportAttendance::factory()->create(['student_id' => $a->id, 'term_id' => $this->termRow->id, 'days_of_school' => 0, 'days_absent' => null]);
        $this->actingAs($this->homeroomOf($this->y3))->get('/attendance/term-totals?class_id='.$this->y3->id)
            ->assertInertia(fn ($p) => $p->where('rows.0.days_of_school', 0)->where('rows.0.days_absent', null));
    }
}
