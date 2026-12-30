<?php

namespace Tests\Feature\Planning;

use App\Models\User;
use App\Modules\Attendance\Models\SchoolClosure;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8a-1: set up, save with a version check, submit, approve, reject, reopen, copy, text limits. */
class SchemeActionsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private Term $planTerm;

    private SchoolClass $y10;

    private SchoolClass $y3;

    private Subject $physics;

    private User $teacher;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        // Term 2 starts Monday 4 January 2027 and runs 12 weeks, so the week count is read from the dates, not fixed at 13.
        $this->planTerm = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => 'Term 2', 'sort_order' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-03-26']);
        [$this->y10, $this->y3] = [$this->classOf('Year 10'), $this->classOf('Year 3')];
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
        $this->admin = $this->makeUser('admin');
    }

    private function url(string $path, ?SchoolClass $c = null, ?Subject $s = null): string
    {
        return '/planning/schemes/'.($c ?? $this->y10)->id.'/'.($s ?? $this->physics)->id."/{$path}";
    }

    private function setUpAs(User $u, ?SchoolClass $c = null, ?Subject $s = null): void
    {
        $this->actingAs($u)->post($this->url('setup', $c, $s), ['term_id' => $this->planTerm->id])->assertRedirect();
    }

    public function test_set_up_makes_one_row_per_real_week_and_is_safe_to_click_twice(): void
    {
        $this->setUpAs($this->teacher);
        $this->assertSame(12, SchemeRow::where('class_id', $this->y10->id)->count());
        $this->assertSame(0, SchemeRow::where('day_no', '!=', 0)->count());
        $first = SchemeRow::orderBy('week_no')->first();
        $this->assertSame(['2027-01-04', '2027-01-08'], [$first->week_start->toDateString(), $first->week_end->toDateString()]);

        $this->actingAs($this->teacher)->post($this->url('setup'), ['term_id' => $this->planTerm->id])->assertSessionHas('message', 'Nothing to add: every week is already set up.');
        $this->assertSame(12, SchemeRow::count());
    }

    public function test_a_primary_class_gets_five_day_rows_per_week(): void
    {
        $eng = $this->makeSubject('English', 'primary');
        $hp = $this->makeUser('head_of_primary', 'primary');
        $this->setUpAs($hp, $this->y3, $eng);

        $this->assertSame(60, SchemeRow::where('class_id', $this->y3->id)->count());
        $this->assertSame([1, 2, 3, 4, 5], SchemeRow::where('week_no', 1)->orderBy('day_no')->pluck('day_no')->all());
    }

    public function test_a_closure_becomes_a_holiday_row_with_its_reason_and_is_not_counted(): void
    {
        SchoolClosure::create(['start_date' => '2027-01-12', 'end_date' => '2027-01-12', 'reason' => 'Zanzibar Revolution Day', 'created_by' => $this->admin->id]);
        $eng = $this->makeSubject('English', 'primary');
        $this->setUpAs($this->makeUser('head_of_primary', 'primary'), $this->y3, $eng);

        $row = SchemeRow::where('class_id', $this->y3->id)->whereDate('week_start', '2027-01-12')->firstOrFail();
        $this->assertSame(['holiday', 'Zanzibar Revolution Day'], [$row->row_type, $row->topic]);
        $this->assertNotContains('holiday', SchemeRow::COUNTED_TYPES);
    }

    public function test_save_checks_the_version_and_a_stale_save_changes_nothing(): void
    {
        $this->setUpAs($this->teacher);
        $row = SchemeRow::firstOrFail();
        $body = ['row_type' => 'teaching', 'topic' => 'Forces', 'objective' => '- push', 'week_start' => '2027-01-04', 'week_end' => '2027-01-08'];

        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", $body + ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame([2, 'Forces'], [$row->fresh()->version, $row->fresh()->topic]);

        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", ['topic' => 'Other'] + $body + ['version' => 1])->assertSessionHasErrors('version');
        $this->assertSame('Forces', $row->fresh()->topic);
    }

    public function test_text_limits_and_dates_are_validated(): void
    {
        $this->setUpAs($this->teacher);
        $row = SchemeRow::firstOrFail();
        $ok = ['version' => 1, 'row_type' => 'teaching'];

        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", $ok + ['objective' => str_repeat('a', 4001)])->assertSessionHasErrors('objective');
        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", $ok + ['topic' => str_repeat('a', 256)])->assertSessionHasErrors('topic');
        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", array_merge($ok, ['row_type' => 'exam']))->assertSessionHasErrors('row_type');
        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", $ok + ['week_start' => '2027-01-08', 'week_end' => '2027-01-04'])->assertSessionHasErrors('week_end');
        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", $ok + ['objective' => str_repeat('a', 4000)])->assertSessionHasNoErrors();
    }

    public function test_html_is_stored_as_plain_text_and_sent_to_the_page_as_a_string(): void
    {
        $this->setUpAs($this->teacher);
        $row = SchemeRow::firstOrFail();
        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", ['version' => 1, 'row_type' => 'teaching', 'topic' => '<script>alert(1)</script>'])->assertSessionHasNoErrors();

        $props = $this->actingAs($this->teacher)->get(rtrim($this->url(''), '/').'?term='.$this->planTerm->id)->viewData('page')['props'];
        $this->assertSame('<script>alert(1)</script>', collect($props['rows'])->firstWhere('id', $row->id)['topic']);
    }

    public function test_submit_then_a_different_person_approves_and_the_actor_who_wrote_it_cannot(): void
    {
        $this->setUpAs($this->teacher);
        SchemeRow::query()->update(['topic' => 'Topic']);
        $this->actingAs($this->teacher)->post($this->url('submit'), ['term_id' => $this->planTerm->id])->assertRedirect();
        $this->assertSame(12, SchemeRow::where('status', 'submitted')->count());

        // The admin writes one row too, so it is theirs and they may not approve it (Q7); the other 11 are fine.
        $mine = SchemeRow::first();
        $mine->update(['updated_by' => $this->admin->id]);
        $this->actingAs($this->admin)->post($this->url('approve'), ['term_id' => $this->planTerm->id])->assertRedirect();
        $this->assertSame(11, SchemeRow::where('status', 'approved')->count());
        $this->assertSame('submitted', $mine->fresh()->status);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'scheme.approved')->count());
    }

    public function test_a_row_that_is_not_submitted_cannot_be_approved_or_rejected(): void
    {
        $this->setUpAs($this->teacher);
        $this->actingAs($this->admin)->post($this->url('approve'), ['term_id' => $this->planTerm->id])->assertRedirect();
        $this->actingAs($this->admin)->post($this->url('reject'), ['term_id' => $this->planTerm->id, 'note' => 'this note is long enough'])->assertRedirect();
        $this->assertSame(12, SchemeRow::where('status', 'draft')->count());
    }

    public function test_rejecting_needs_a_note_of_ten_characters_and_keeps_it_for_the_teacher(): void
    {
        $this->setUpAs($this->teacher);
        $row = SchemeRow::firstOrFail();
        $row->update(['status' => 'submitted', 'topic' => 'T']);

        $this->actingAs($this->admin)->post($this->url('reject'), ['term_id' => $this->planTerm->id, 'row_id' => $row->id, 'note' => 'short'])->assertSessionHasErrors('note');
        $this->assertSame('submitted', $row->fresh()->status);
        $this->actingAs($this->admin)->post($this->url('reject'), ['term_id' => $this->planTerm->id, 'row_id' => $row->id, 'note' => 'Please add objectives'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'Please add objectives'], [$row->fresh()->status, $row->fresh()->decision_note]);
    }

    public function test_editing_an_approved_row_reopens_it_and_the_audit_holds_field_names_not_text(): void
    {
        $this->setUpAs($this->teacher);
        $row = SchemeRow::firstOrFail();
        $row->update(['status' => 'approved', 'topic' => 'Old']);

        $this->actingAs($this->teacher)->put("/planning/rows/{$row->id}", ['version' => 1, 'row_type' => 'teaching', 'topic' => 'Secret new topic text'])->assertSessionHasNoErrors();
        $this->assertSame('draft', $row->fresh()->status);
        $log = DB::table('audit_events')->where('action', 'scheme.row_saved')->latest('id')->first();
        $this->assertStringNotContainsString('Secret new topic text', json_encode($log->after_json));
        $this->assertStringContainsString('topic', json_encode($log->after_json));
    }

    public function test_copy_from_a_previous_term_copies_text_only_as_drafts(): void
    {
        $t1 = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => 'Term X', 'sort_order' => 3, 'start_date' => '2026-09-07', 'end_date' => '2026-11-27']);
        SchemeRow::factory()->create([
            'academic_year_id' => $this->year->id, 'term_id' => $t1->id, 'class_id' => $this->y10->id, 'subject_id' => $this->physics->id,
            'week_no' => 1, 'topic' => 'Motion', 'objective' => '- speed', 'status' => 'approved', 'decision_note' => 'secret', 'row_type' => 'teaching', 'week_start' => '2026-09-07',
        ]);
        $this->setUpAs($this->teacher);

        $this->actingAs($this->teacher)->post($this->url('copy'), ['term_id' => $this->planTerm->id, 'from_term_id' => $t1->id])->assertSessionHasNoErrors();
        $copy = SchemeRow::where(['term_id' => $this->planTerm->id, 'week_no' => 1])->firstOrFail();
        $this->assertSame(['Motion', '- speed', 'draft', null], [$copy->topic, $copy->objective, $copy->status, $copy->decision_note]);
        $this->assertSame('2027-01-04', $copy->week_start->toDateString());
    }

    public function test_the_unique_key_blocks_a_second_row_for_the_same_slot(): void
    {
        $this->setUpAs($this->teacher);
        $this->expectException(UniqueConstraintViolationException::class);
        SchemeRow::factory()->create(['academic_year_id' => $this->year->id, 'term_id' => $this->planTerm->id, 'class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'week_no' => 1, 'day_no' => 0]);
    }
}
