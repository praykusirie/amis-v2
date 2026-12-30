<?php

namespace Tests\Feature\Planning;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Models\FrameworkCode;
use App\Modules\Planning\Models\LessonPlan;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8a-2: optional lesson plans. Two states only, owner-only writing, drafts private, plans never change any scheme number. */
class LessonPlanTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private Term $planTerm;

    private SchoolClass $y10;

    private SchoolClass $y8;

    private Subject $physics;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->planTerm = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => 'Term 2', 'sort_order' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-03-26']);
        [$this->y10, $this->y8] = [$this->classOf('Year 10'), $this->classOf('Year 8')];
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
    }

    private function row(?SchoolClass $c = null, ?Subject $s = null, array $over = []): SchemeRow
    {
        return SchemeRow::factory()->create($over + ['academic_year_id' => $this->year->id, 'term_id' => $this->planTerm->id, 'class_id' => ($c ?? $this->y10)->id,
            'subject_id' => ($s ?? $this->physics)->id, 'topic' => 'Forces', 'objective' => 'Explain Newton 1']);
    }

    private function plan(User $owner, array $over = [], ?SchemeRow $row = null): LessonPlan
    {
        $row ??= $this->row();

        return LessonPlan::factory()->create($over + ['academic_year_id' => $this->year->id, 'term_id' => $this->planTerm->id, 'class_id' => $row->class_id,
            'subject_id' => $row->subject_id, 'scheme_row_id' => $row->id, 'week_no' => $row->week_no, 'day_no' => $row->day_no, 'owner_id' => $owner->id]);
    }

    /** @return array<string, mixed> */
    private function props(User $u, string $url): array
    {
        return $this->actingAs($u)->get($url)->assertOk()->viewData('page')['props'];
    }

    public function test_a_teacher_starts_a_draft_prefilled_from_the_scheme_row_and_gets_lesson_two_next(): void
    {
        $row = $this->row();
        $this->actingAs($this->teacher)->post("/planning/rows/{$row->id}/lessons")->assertRedirect();
        $first = LessonPlan::firstOrFail();
        $this->assertSame(['draft', 1, 'Forces', $this->teacher->id, $row->id], [$first->status, $first->lesson_no, $first->topic, $first->owner_id, $first->scheme_row_id]);
        $this->assertSame(['Explain Newton 1'], $first->objectives->pluck('text')->all());

        $this->actingAs($this->teacher)->post("/planning/rows/{$row->id}/lessons")->assertRedirect();
        $this->assertSame([1, 2], LessonPlan::orderBy('lesson_no')->pluck('lesson_no')->all());
        $this->assertDatabaseHas('audit_events', ['action' => 'lesson_plan.created', 'actor_id' => $this->teacher->id]);
    }

    public function test_only_someone_who_may_write_that_pair_can_start_a_plan(): void
    {
        $row = $this->row();
        $other = $this->makeUser('subject_teacher');
        $this->assignTeacher($other, $this->y8, $this->makeSubject('Maths', 'lower_secondary'));
        $deputy = $this->makeUser('deputy_upper_secondary', 'igcse');
        foreach ([$other, $deputy, $this->makeUser('assistant_teacher'), $this->makeUser('parent')] as $user) {
            $this->actingAs($user)->post("/planning/rows/{$row->id}/lessons")->assertForbidden();
        }
        $this->assertSame(0, LessonPlan::count());
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->post("/planning/rows/{$row->id}/lessons")->assertRedirect();
    }

    public function test_a_break_or_holiday_row_takes_no_lesson_plan(): void
    {
        $row = $this->row(null, null, ['row_type' => 'break']);
        $this->actingAs($this->teacher)->post("/planning/rows/{$row->id}/lessons")->assertSessionHasErrors('form');
        $this->assertSame(0, LessonPlan::count());
    }

    public function test_a_draft_is_private_to_its_owner_and_every_other_id_is_a_404(): void
    {
        $plan = $this->plan($this->teacher);
        $colleague = $this->makeUser('subject_teacher');
        $this->assignTeacher($colleague, $this->y10, $this->physics);
        foreach ([$colleague, $this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('admin')] as $user) {
            $this->actingAs($user)->get("/planning/lessons/{$plan->id}")->assertNotFound();
            $this->actingAs($user)->put("/planning/lessons/{$plan->id}", ['version' => 1, 'topic' => 'Hijack'])->assertNotFound();
            $this->actingAs($user)->post("/planning/lessons/{$plan->id}/submit")->assertNotFound();
        }
        $this->actingAs($this->makeUser('assistant_teacher'))->get("/planning/lessons/{$plan->id}")->assertNotFound();
        $this->actingAs($this->makeUser('parent'))->get("/planning/lessons/{$plan->id}")->assertForbidden(); // a parent-only account never leaves the portal
        $this->actingAs($this->teacher)->get("/planning/lessons/{$plan->id}")->assertOk();
        $this->assertSame('draft', $plan->fresh()->status);
    }

    public function test_a_submitted_plan_is_seen_inside_the_scope_and_a_lower_deputy_sees_no_igcse_plan(): void
    {
        $plan = $this->plan($this->teacher, ['status' => 'submitted', 'submitted_at' => now()]);
        $colleague = $this->makeUser('subject_teacher');
        $this->assignTeacher($colleague, $this->y10, $this->physics);
        foreach ([$colleague, $this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('deputy_upper_secondary', 'igcse'), $this->makeUser('admin')] as $user) {
            $this->actingAs($user)->get("/planning/lessons/{$plan->id}")->assertOk();
        }
        $outsiders = [$this->makeUser('deputy_lower_secondary', 'lower_secondary'), $this->makeUser('head_of_primary', 'primary')];
        $stranger = $this->makeUser('subject_teacher');
        $this->assignTeacher($stranger, $this->y8, $this->makeSubject('Maths', 'lower_secondary'));
        foreach ([...$outsiders, $stranger] as $user) {
            $this->actingAs($user)->get("/planning/lessons/{$plan->id}")->assertNotFound();
        }
        $this->actingAs($this->makeUser('assistant_teacher'))->get("/planning/lessons/{$plan->id}")->assertNotFound();
        $this->actingAs($this->makeUser('parent'))->get("/planning/lessons/{$plan->id}")->assertForbidden(); // a parent-only account never leaves the portal
    }

    public function test_a_submitted_plan_is_read_only_for_everyone_and_only_the_owner_can_reopen_it(): void
    {
        $plan = $this->plan($this->teacher, ['topic' => 'Forces']);
        $this->actingAs($this->teacher)->post("/planning/lessons/{$plan->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('submitted', $plan->fresh()->status);

        $this->actingAs($this->teacher)->put("/planning/lessons/{$plan->id}", ['version' => $plan->fresh()->version, 'topic' => 'Changed'])->assertSessionHasErrors('form');
        $this->assertSame('Forces', $plan->fresh()->topic);

        $colleague = $this->makeUser('subject_teacher');
        $this->assignTeacher($colleague, $this->y10, $this->physics);
        foreach ([$colleague, $this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('admin')] as $user) {
            $this->actingAs($user)->put("/planning/lessons/{$plan->id}", ['version' => 9, 'topic' => 'No'])->assertForbidden();
            $this->actingAs($user)->post("/planning/lessons/{$plan->id}/reopen")->assertForbidden();
        }
        $this->assertSame('submitted', $plan->fresh()->status);

        $this->actingAs($this->teacher)->post("/planning/lessons/{$plan->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(['draft', null], [$plan->fresh()->status, $plan->fresh()->submitted_at]);
        $this->actingAs($this->teacher)->post("/planning/lessons/{$plan->id}/reopen")->assertSessionHasErrors('form');
    }

    public function test_a_plan_with_no_topic_cannot_be_submitted(): void
    {
        $plan = $this->plan($this->teacher, ['topic' => null]);
        $this->actingAs($this->teacher)->post("/planning/lessons/{$plan->id}/submit")->assertSessionHasErrors('form');
        $this->assertSame('draft', $plan->fresh()->status);
    }

    public function test_save_replaces_objectives_keeps_html_as_plain_text_and_refuses_a_stale_version(): void
    {
        $plan = $this->plan($this->teacher);
        $body = ['version' => 1, 'topic' => 'Forces', 'timing_minutes' => 40, 'resources' => '<script>alert(1)</script>',
            'objectives' => [['kind' => 'objective', 'text' => 'Define force'], ['kind' => 'success_criteria', 'text' => 'I can name two forces'], ['kind' => 'objective', 'text' => '  ']]];
        $this->actingAs($this->teacher)->put("/planning/lessons/{$plan->id}", $body)->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertSame('<script>alert(1)</script>', $plan->resources);
        $this->assertSame([['objective', 'Define force'], ['success_criteria', 'I can name two forces']], $plan->objectives->map(fn ($o) => [$o->kind, $o->text])->all());
        $this->assertSame([2, 40], [$plan->version, $plan->timing_minutes]);

        $this->actingAs($this->teacher)->put("/planning/lessons/{$plan->id}", ['version' => 1, 'topic' => 'Late'])->assertSessionHasErrors('form');
        $this->assertSame('Forces', $plan->fresh()->topic);
    }

    public function test_text_limits_and_bad_values_are_refused(): void
    {
        $plan = $this->plan($this->teacher);
        $bad = [['evidence' => str_repeat('a', 4001)], ['timing_minutes' => 0], ['timing_minutes' => 601], ['objectives' => [['kind' => 'other', 'text' => 'x']]],
            ['objectives' => [['kind' => 'objective', 'text' => str_repeat('a', 1001)]]], ['topic' => str_repeat('a', 256)]];
        foreach ($bad as $extra) {
            $this->actingAs($this->teacher)->put("/planning/lessons/{$plan->id}", ['version' => 1] + $extra)->assertSessionHasErrors();
        }
        $this->assertSame(1, $plan->fresh()->version);
    }

    public function test_the_framework_picker_is_empty_without_codes_and_codes_stay_inside_their_own_subject(): void
    {
        $plan = $this->plan($this->teacher);
        $this->assertSame([], $this->props($this->teacher, "/planning/lessons/{$plan->id}")['codes']);

        $maths = $this->makeSubject('Mathematics', 'igcse');
        $mine = FrameworkCode::factory()->create(['subject_id' => $maths->id, 'code' => 'GEN', 'title' => 'Generalising']);
        $off = FrameworkCode::factory()->create(['subject_id' => $maths->id, 'is_active' => false]);
        $this->assertSame([], $this->props($this->teacher, "/planning/lessons/{$plan->id}")['codes'], 'a physics plan never lists maths codes');

        $this->assignTeacher($this->teacher, $this->y10, $maths);
        $mathsPlan = $this->plan($this->teacher, [], $this->row($this->y10, $maths));
        $this->assertSame(['GEN'], collect($this->props($this->teacher, "/planning/lessons/{$mathsPlan->id}")['codes'])->pluck('code')->all());

        $this->actingAs($this->teacher)->put("/planning/lessons/{$mathsPlan->id}", ['version' => 1, 'framework_code_ids' => [$mine->id, $off->id, 99999]])->assertSessionHasNoErrors();
        $this->assertSame([$mine->id], $mathsPlan->fresh()->frameworkCodes->pluck('id')->all());
        $this->actingAs($this->teacher)->put("/planning/lessons/{$plan->id}", ['version' => 1, 'framework_code_ids' => [$mine->id]])->assertSessionHasNoErrors();
        $this->assertSame([], $plan->fresh()->frameworkCodes->pluck('id')->all());
    }

    public function test_the_audit_holds_field_names_and_ids_never_the_plan_text(): void
    {
        $plan = $this->plan($this->teacher);
        $this->actingAs($this->teacher)->put("/planning/lessons/{$plan->id}", ['version' => 1, 'topic' => 'CANARYTOPIC', 'evidence' => 'CANARYEVIDENCE'])->assertSessionHasNoErrors();
        $this->actingAs($this->teacher)->post("/planning/lessons/{$plan->id}/submit");
        $dump = DB::table('audit_events')->get()->map(fn ($e) => json_encode($e))->implode(' ');
        $this->assertStringNotContainsString('CANARY', $dump);
        $saved = DB::table('audit_events')->where('action', 'lesson_plan.saved')->first();
        $this->assertSame(['topic', 'evidence'], json_decode($saved->after_json, true)['fields']);
        $this->assertDatabaseHas('audit_events', ['action' => 'lesson_plan.submitted']);
        $this->assertTrue(class_exists(AuditService::class));
    }

    public function test_the_one_plan_per_slot_key_holds(): void
    {
        $plan = $this->plan($this->teacher);
        $this->expectException(UniqueConstraintViolationException::class);
        $this->plan($this->makeUser('subject_teacher'), ['lesson_no' => $plan->lesson_no], $plan->schemeRow);
    }

    public function test_plans_never_change_the_planning_or_overview_numbers_or_reach_those_pages(): void
    {
        $admin = $this->makeUser('admin');
        $row = $this->row();
        $before = [$this->props($admin, '/planning')['kpi'], $this->props($admin, '/planning/overview')['pairs']];
        $this->plan($this->teacher, ['topic' => 'PLANCANARY', 'status' => 'submitted'], $row);
        $this->plan($this->teacher, ['lesson_no' => 2, 'topic' => 'PLANCANARY2'], $row);
        $after = [$this->props($admin, '/planning')['kpi'], $this->props($admin, '/planning/overview')['pairs']];

        $this->assertSame($before, $after);
        foreach (['/planning', '/planning/overview'] as $url) {
            $this->assertStringNotContainsString('PLANCANARY', $this->actingAs($admin)->get($url)->getContent());
        }
    }

    public function test_the_scheme_page_counts_only_the_plans_the_viewer_may_see_and_carries_no_plan_text(): void
    {
        $row = $this->row();
        $colleague = $this->makeUser('subject_teacher');
        $this->assignTeacher($colleague, $this->y10, $this->physics);
        $this->plan($this->teacher, ['topic' => 'SECRETDRAFT'], $row);
        $this->plan($this->teacher, ['lesson_no' => 2, 'status' => 'submitted'], $row);
        $url = "/planning/schemes/{$this->y10->id}/{$this->physics->id}?term={$this->planTerm->id}";

        $this->assertSame(2, $this->props($this->teacher, $url)['rows'][0]['lessons']);
        $this->assertSame(1, $this->props($colleague, $url)['rows'][0]['lessons']);
        $this->assertStringNotContainsString('SECRETDRAFT', $this->actingAs($colleague)->get($url)->getContent());
        $list = $this->props($colleague, "/planning/rows/{$row->id}/lessons")['plans'];
        $this->assertSame([2], array_column($list, 'lesson_no'));
    }

    public function test_the_lesson_list_is_scoped_like_the_scheme_and_another_class_is_refused(): void
    {
        $row = $this->row();
        $this->actingAs($this->makeUser('parent'))->get("/planning/rows/{$row->id}/lessons")->assertForbidden();
        $this->actingAs($this->makeUser('assistant_teacher'))->get("/planning/rows/{$row->id}/lessons")->assertForbidden();
        $this->actingAs($this->makeUser('deputy_lower_secondary', 'lower_secondary'))->get("/planning/rows/{$row->id}/lessons")->assertForbidden();
        $this->actingAs($this->makeUser('deputy_upper_secondary', 'igcse'))->get("/planning/rows/{$row->id}/lessons")->assertOk();
        $this->actingAs($this->teacher)->get('/planning/rows/999999/lessons')->assertNotFound();
        $this->actingAs($this->teacher)->get('/planning/lessons/999999')->assertNotFound();
    }

    public function test_query_count_does_not_grow_with_the_number_of_plans(): void
    {
        $row = $this->row();
        $count = function () use ($row): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->teacher)->get("/planning/rows/{$row->id}/lessons")->assertOk();
            $this->actingAs($this->teacher)->get("/planning/schemes/{$this->y10->id}/{$this->physics->id}?term={$this->planTerm->id}")->assertOk();

            return count(DB::getQueryLog());
        };
        $others = collect(range(2, 9))->map(fn () => $this->makeUser('subject_teacher')); // all users first: creating one clears the permission cache and would add queries
        $this->plan($this->teacher, [], $row);
        $count(); // warm the permission cache
        $one = $count();
        foreach ($others as $i => $other) {
            $this->plan($other, ['lesson_no' => $i + 2, 'status' => 'submitted'], $row);
        }
        $this->assertSame($one, $count());
    }
}
