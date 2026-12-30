<?php

namespace Tests\Feature\Planning;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Planning\Models\SchemeRow;
use App\Modules\Planning\Support\PlanningTerms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8a-3: the leaders' Planning overview. Scope by decide-right, counts only, teaching rows only, no scheme text, no per-pair queries. */
class PlanningOverviewTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private Term $current;

    private SchoolClass $y3;

    private SchoolClass $y8;

    private SchoolClass $y10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->current = PlanningTerms::pick(new Request, Term::where('academic_year_id', $this->year->id)->orderBy('sort_order')->get());
        [$this->y3, $this->y8, $this->y10] = [$this->classOf('Year 3'), $this->classOf('Year 8'), $this->classOf('Year 10')];
    }

    private function pair(SchoolClass $class, string $subject, string $section, array $rows = [], ?User $teacher = null, ?Term $term = null): Subject
    {
        $s = $this->makeSubject($subject, $section);
        $this->assignTeacher($teacher ?? $this->makeUser('subject_teacher'), $class, $s);
        foreach ($rows as $i => $over) {
            SchemeRow::factory()->create($over + ['academic_year_id' => $this->year->id, 'term_id' => ($term ?? $this->current)->id, 'class_id' => $class->id, 'subject_id' => $s->id, 'week_no' => $i + 1]);
        }

        return $s;
    }

    /** @return array<string, mixed> the Inertia props */
    private function props(User $user, string $query = ''): array
    {
        return $this->actingAs($user)->get('/planning/overview'.$query)->assertOk()->viewData('page')['props'];
    }

    /** @return list<string> */
    private function listed(array $props): array
    {
        return collect($props['pairs']['data'])->map(fn ($p) => "{$p['class']}|{$p['subject']}")->sort()->values()->all();
    }

    private function threeLevels(): void
    {
        $this->pair($this->y3, 'English', 'primary', [[]]);
        $this->pair($this->y8, 'Mathematics', 'lower_secondary', [[]]);
        $this->pair($this->y10, 'Physics', 'igcse', [[]]);
    }

    // ── who sees what ────────────────────────────────────────────────────────

    public function test_each_leader_sees_only_the_pairs_they_may_decide_for(): void
    {
        $this->threeLevels();
        $deputyAll = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $deputyAll->givePermissionTo(Permission::firstOrCreate(['name' => 'deputy.all_classes', 'guard_name' => 'web']));

        $name = fn (SchoolClass $c, string $s) => "{$c->display_name}|{$s}";
        $this->assertSame([$name($this->y10, 'Physics'), $name($this->y3, 'English'), $name($this->y8, 'Mathematics')], $this->listed($this->props($this->makeUser('admin'))));
        $this->assertSame([$name($this->y3, 'English')], $this->listed($this->props($this->makeUser('head_of_primary', 'primary'))));
        $this->assertSame([$name($this->y10, 'Physics'), $name($this->y8, 'Mathematics')], $this->listed($this->props($this->makeUser('head_of_secondary', 'lower_secondary', 'igcse'))));
        $this->assertSame([$name($this->y8, 'Mathematics')], $this->listed($this->props($this->makeUser('deputy_lower_secondary', 'lower_secondary'))), 'no IGCSE pair for the lower-secondary deputy');
        $this->assertSame([$name($this->y10, 'Physics')], $this->listed($this->props($this->makeUser('deputy_upper_secondary', 'igcse'))));
        $this->assertSame([$name($this->y10, 'Physics'), $name($this->y8, 'Mathematics')], $this->listed($this->props($deputyAll)), 'all of secondary, never primary');
    }

    public function test_teachers_assistants_and_parents_are_refused(): void
    {
        $this->threeLevels();
        $teacher = $this->makeUser('subject_teacher');
        $homeroom = $this->makeUser('homeroom_teacher');
        $this->assignTeacher($teacher, $this->y10, $this->makeSubject('Physics', 'igcse'));

        foreach ([$teacher, $homeroom, $this->makeUser('assistant_teacher'), $this->makeUser('parent')] as $user) {
            $this->actingAs($user)->get('/planning/overview')->assertForbidden();
        }
    }

    public function test_a_section_outside_the_viewers_scope_or_unknown_is_a_404(): void
    {
        $this->threeLevels();
        $head = $this->makeUser('head_of_primary', 'primary');
        $igcse = (int) DB::table('sections')->where('code', 'igcse')->value('id');
        $primary = (int) DB::table('sections')->where('code', 'primary')->value('id');

        foreach ([$igcse, 'abc', '0', '-1', '9999999'] as $bad) {
            $this->actingAs($head)->get("/planning/overview?section={$bad}")->assertNotFound();
        }
        $this->assertSame(1, $this->props($head, "?section={$primary}")['kpi']['pairs']);
        $admin = $this->makeUser('admin');
        $this->assertSame(1, $this->props($admin, "?section={$igcse}")['kpi']['pairs']);
        $this->assertSame(3, $this->props($admin)['kpi']['pairs']);
    }

    public function test_a_pair_with_scheme_rows_but_no_assignment_is_not_listed(): void
    {
        $maths = $this->makeSubject('Mathematics', 'igcse');
        SchemeRow::factory()->create(['academic_year_id' => $this->year->id, 'term_id' => $this->current->id, 'class_id' => $this->y10->id, 'subject_id' => $maths->id]);

        $this->assertSame([], $this->listed($this->props($this->makeUser('admin'))));
    }

    // ── the numbers ──────────────────────────────────────────────────────────

    private function sixStates(): void
    {
        $y = $this->y10;
        $this->pair($y, 'A none', 'igcse');
        $this->pair($y, 'B not started', 'igcse', [['topic' => null], ['topic' => null]]);
        $this->pair($y, 'C in progress', 'igcse', [[], ['topic' => null]]);
        $this->pair($y, 'D waiting', 'igcse', [['status' => 'submitted'], []]);
        $this->pair($y, 'E returned', 'igcse', [['status' => 'rejected'], []]);
        // Not counted: assessment, break and holiday rows, even drafts without a topic.
        $this->pair($y, 'F complete', 'igcse', [['status' => 'approved'], ['status' => 'approved'], ['row_type' => 'assessment', 'topic' => null], ['row_type' => 'break', 'topic' => null], ['row_type' => 'holiday', 'topic' => null]]);
    }

    public function test_each_state_counts_only_teaching_rows(): void
    {
        $this->sixStates();

        $by = collect($this->props($this->makeUser('admin'))['pairs']['data'])->keyBy('subject');

        $this->assertSame(['not_set_up', 0], [$by['A none']['state'], $by['A none']['total']]);
        $this->assertSame(['not_started', 2, 0], [$by['B not started']['state'], $by['B not started']['total'], $by['B not started']['written']]);
        $this->assertSame(['in_progress', 2, 1, 50], [$by['C in progress']['state'], $by['C in progress']['total'], $by['C in progress']['written'], $by['C in progress']['written_pct']]);
        $this->assertSame(['waiting', 1], [$by['D waiting']['state'], $by['D waiting']['submitted']]);
        $this->assertSame(['returned', 1], [$by['E returned']['state'], $by['E returned']['rejected']]);
        $this->assertSame(['complete', 2, 100, 100], [$by['F complete']['state'], $by['F complete']['total'], $by['F complete']['approved_pct'], $by['F complete']['written_pct']], 'assessment, break and holiday rows are not counted');
        $this->assertNull($by['A none']['written_pct']);
        $this->assertNull($by['A none']['approved_pct']);
    }

    public function test_the_kpi_strip_and_chips_are_real_counts_and_the_chips_filter_the_table(): void
    {
        $this->sixStates();
        $admin = $this->makeUser('admin');

        $props = $this->props($admin);

        // counted rows: B2 + C2 + D2 + E2 + F2 = 10; written: 0 + 1 + 2 + 2 + 2 = 7; approved: 2
        $this->assertSame(['pairs' => 6, 'missing' => 2, 'waiting' => 1, 'written_pct' => 70, 'approved_pct' => 20], $props['kpi']);
        $this->assertSame(['all' => 6, 'missing' => 2, 'waiting' => 1, 'returned' => 1, 'complete' => 1], $props['chips']);
        foreach (['missing' => ['A none', 'B not started'], 'waiting' => ['D waiting'], 'returned' => ['E returned'], 'complete' => ['F complete']] as $chip => $subjects) {
            $this->assertSame($subjects, collect($this->props($admin, "?chip={$chip}")['pairs']['data'])->pluck('subject')->sort()->values()->all(), $chip);
        }
        $this->assertSame(6, $this->props($admin, '?chip=nonsense')['pairs']['total']);
    }

    public function test_with_no_counted_rows_coverage_is_empty_not_zero(): void
    {
        $this->pair($this->y10, 'Physics', 'igcse');

        $kpi = $this->props($this->makeUser('admin'))['kpi'];

        $this->assertSame([1, 1, null, null], [$kpi['pairs'], $kpi['missing'], $kpi['written_pct'], $kpi['approved_pct']]);
    }

    public function test_only_an_admin_can_pick_a_term_for_everyone_else_it_is_read_only(): void
    {
        $other = Term::factory()->create(['academic_year_id' => $this->year->id, 'name' => 'Term X', 'sort_order' => 9, 'start_date' => '2090-01-01', 'end_date' => '2090-03-01']);
        $this->pair($this->y10, 'Physics', 'igcse', [[]]);
        $this->pair($this->y10, 'Chemistry', 'igcse', [[], []], null, $other);

        $admin = $this->props($this->makeUser('admin'), "?term={$other->id}");
        $head = $this->props($this->makeUser('head_of_secondary', 'igcse'), "?term={$other->id}");

        $this->assertSame([true, $other->id], [$admin['is_admin'], $admin['term']['id']]);
        $this->assertSame([2, 0], [collect($admin['pairs']['data'])->firstWhere('subject', 'Chemistry')['total'], collect($admin['pairs']['data'])->firstWhere('subject', 'Physics')['total']]);
        $this->assertSame([false, $this->current->id], [$head['is_admin'], $head['term']['id']], 'the head cannot move to another term');
        $this->actingAs($this->makeUser('admin'))->get('/planning/overview?term=abc')->assertNotFound();
    }

    public function test_the_old_planning_list_no_longer_counts_assessment_rows(): void
    {
        $this->assertSame(['teaching'], SchemeRow::COUNTED_TYPES);
        $teacher = $this->makeUser('subject_teacher');
        $physics = $this->pair($this->y10, 'Physics', 'igcse', [['status' => 'draft'], ['status' => 'draft'], ['row_type' => 'assessment', 'status' => 'draft'], ['row_type' => 'break', 'status' => 'draft']], $teacher);

        $kpi = $this->actingAs($teacher)->get('/planning?term='.$this->current->id)->assertOk()->viewData('page')['props']['kpi'];

        $this->assertSame(2, $kpi['draft']);
        $this->assertNotNull($physics);
    }

    // ── who is named ─────────────────────────────────────────────────────────

    public function test_names_show_only_to_a_viewer_who_may_see_staff_and_never_twice(): void
    {
        $a = $this->makeUser('subject_teacher');
        $a->update(['name' => 'Alpha Teacher']);
        $b = $this->makeUser('subject_teacher');
        $b->update(['name' => 'Beta Teacher']);
        $physics = $this->pair($this->y10, 'Physics', 'igcse', [[]], $a);
        $this->assignTeacher($b, $this->y10, $physics);

        $admin = $this->props($this->makeUser('admin'));
        $head = $this->props($this->makeUser('head_of_secondary', 'igcse'));

        $this->assertSame([true, ['Alpha Teacher', 'Beta Teacher'], 2], [$admin['names_shown'], $admin['pairs']['data'][0]['teachers'], $admin['pairs']['data'][0]['teacher_count']]);
        $this->assertSame([false, [], 2], [$head['names_shown'], $head['pairs']['data'][0]['teachers'], $head['pairs']['data'][0]['teacher_count']]);
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->get('/planning/overview')->assertDontSee('Alpha Teacher');
    }

    // ── what never leaves ────────────────────────────────────────────────────

    public function test_no_scheme_text_reaches_the_props_or_the_page(): void
    {
        $this->pair($this->y10, 'Physics', 'igcse', [['topic' => 'Canary topic text', 'objective' => 'Canary objective text', 'reflection' => 'Canary remark text', 'decision_note' => 'Canary note text']]);

        $response = $this->actingAs($this->makeUser('admin'))->get('/planning/overview')->assertOk();
        $row = $response->viewData('page')['props']['pairs']['data'][0];

        foreach (['Canary topic', 'Canary objective', 'Canary remark', 'Canary note'] as $needle) {
            $response->assertDontSee($needle, false);
        }
        $this->assertEqualsCanonicalizing(['class_id', 'subject_id', 'class', 'section_id', 'section', 'subject', 'teachers', 'teacher_count', 'total', 'written', 'submitted', 'approved', 'rejected', 'state', 'written_pct', 'approved_pct'], array_keys($row));
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_pairs(): void
    {
        $this->pair($this->y10, 'First', 'igcse', [[]]);
        $admin = $this->makeUser('admin');
        $count = function () use ($admin): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get('/planning/overview')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $this->actingAs($admin)->get('/planning/overview');
        foreach (range(2, 5) as $i) {
            $this->pair($this->y10, "Subject {$i}", 'igcse', [[], []]);
        }
        $five = $count();
        foreach (range(6, 50) as $i) {
            $this->pair($this->y10, "Subject {$i}", 'igcse', [[], []]);
        }

        $this->assertSame($five, $count());
        $this->assertSame(50, $this->props($admin)['kpi']['pairs']);
    }
}
