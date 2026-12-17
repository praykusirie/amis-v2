<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\LinkSchemeAction;
use App\Modules\Assessment\Actions\StoreGradeScaleAction;
use App\Modules\Assessment\Actions\StoreRatingScaleAction;
use App\Modules\Assessment\Actions\StoreSchemeAction;
use App\Modules\Assessment\Actions\StoreSchemeVersionAction;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Actions\DeleteSectionAction;
use App\Modules\Core\Actions\DeleteYearGroupAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Database\Seeders\YearGroupSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SchemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SectionSeeder::class, RolesAndPermissionsSeeder::class, YearGroupSeeder::class, AssessmentSchemeSeeder::class]);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function user(string $role, string ...$sections): User
    {
        $user = User::factory()->withConfirmedTwoFactor()->create();
        $user->assignRole($role);
        $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

        return $user;
    }

    private function section(string $code): Section
    {
        return Section::where('code', $code)->firstOrFail();
    }

    private function scheme(string $name): AssessmentScheme
    {
        return AssessmentScheme::where('name', $name)->firstOrFail();
    }

    private function version(string $name): SchemeVersion
    {
        return $this->scheme($name)->versions()->orderByDesc('version')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function weighted(int|float $cw, int|float $mid, int|float $end, string $scheme = 'IGCSE'): array
    {
        $row = fn (string $key, int|float $w, ?string $group = null) => [
            'key' => $key, 'label' => $key, 'group_key' => $group, 'weight' => $w, 'opens_window' => null,
        ];

        return [
            'grade_scale_id' => $this->version($scheme)->grade_scale_id,
            'missing_policy' => 'zero',
            'components' => [
                $row('cl1', $cw, 'classwork'), $row('cl2', $cw, 'classwork'), $row('cl3', $cw, 'classwork'),
                $row('midterm', $mid), $row('endterm', $end),
            ],
        ];
    }

    private function currentLevelTerm(string $level = 'secondary', int $order = 1): LevelTerm
    {
        $year = AcademicYear::firstWhere('is_current', true) ?? AcademicYear::factory()->create(['is_current' => true]);
        $term = Term::factory()->create(['academic_year_id' => $year->id, 'name' => "Term {$order}", 'sort_order' => $order]);
        $levelTerm = LevelTerm::factory()->create(['term_id' => $term->id, 'level' => $level, 'status' => 'open']);
        CurrentLevelTerm::firstOrCreate(['level' => $level], ['level_term_id' => $levelTerm->id]);

        return $levelTerm;
    }

    private function yearGroup(string $name): YearGroup
    {
        return YearGroup::where('name', $name)->firstOrFail();
    }

    private function link(User $actor, LevelTerm $levelTerm, string $yearGroup, string $kind, SchemeVersion $version): LevelTermScheme
    {
        return app(LinkSchemeAction::class)->execute([
            'level_term_id' => $levelTerm->id,
            'year_group_id' => $this->yearGroup($yearGroup)->id,
            'entry_kind' => $kind,
            'scheme_version_id' => $version->id,
        ], $actor);
    }

    // ── seeded data ──────────────────────────────────────────────────────────

    public function test_grade_scales_are_seeded_per_level_from_the_active_v1_rules(): void
    {
        $bands = fn (string $name) => GradeScale::where('name', $name)->firstOrFail()
            ->bands()->orderByDesc('min_score')->get()
            ->map(fn ($b) => [$b->label, (float) $b->min_score, $b->descriptor])->all();

        $this->assertSame([
            ['A', 81.0, 'Outstanding'], ['B', 66.0, 'High'], ['C', 51.0, 'Good'],
            ['D', 36.0, 'Aspiring'], ['E', 21.0, 'Basic'], ['F', 0.0, null],
        ], $bands('Lower Secondary'));
        $this->assertSame([
            ['A*', 90.0, null], ['A', 80.0, null], ['B', 70.0, null], ['C', 60.0, null], ['D', 50.0, null],
            ['E', 40.0, null], ['F', 30.0, null], ['G', 20.0, null], ['U', 0.0, null],
        ], $bands('IGCSE'));
        $short = [
            ['A*', 90.0, null], ['A', 80.0, null], ['B', 70.0, null], ['C', 60.0, null], ['D', 50.0, null],
            ['E', 40.0, null], ['U', 0.0, null],
        ];
        $this->assertSame($short, $bands('A-Level'));
        $this->assertSame($short, $bands('Primary'));
    }

    public function test_rating_scales_are_seeded_in_card_order_with_their_texts(): void
    {
        $options = fn (string $name) => RatingScale::where('name', $name)->firstOrFail()
            ->options()->orderBy('sort')->get();

        $this->assertSame(['Emerging', 'Developing', 'Secure'], $options('Skill-3')->pluck('label')->all());
        $this->assertSame('Progressing with some support', $options('Skill-3')[1]->description);
        $this->assertSame(
            ['Exceeding Expectations', 'Meeting Expectations', 'Developing', 'Emerging'],
            $options('Skill-4')->pluck('label')->all(),
        );
        $this->assertSame(['85% – 100%', '70% – 84%', '50% – 69%', 'Below 50%'], $options('Skill-4')->pluck('legend')->all());
        $this->assertSame(['Needs Improvement', 'Developing', 'Proficient'], $options('CPA')->pluck('label')->all());
    }

    public function test_schemes_are_seeded_with_components_and_report_subjects(): void
    {
        foreach (['Lower Secondary', 'IGCSE', 'A-Level'] as $name) {
            $this->assertSame(
                [['cl1', 'classwork', 25.0], ['cl2', 'classwork', 25.0], ['cl3', 'classwork', 25.0], ['midterm', null, 25.0], ['endterm', null, 50.0]],
                $this->version($name)->components()->orderBy('sort')->get()
                    ->map(fn ($c) => [$c->key, $c->group_key, (float) $c->weight])->all(),
            );
        }

        $primary = $this->version('Primary Numeric');
        $this->assertSame('mean_of_available', $this->scheme('Primary Numeric')->result_type);
        $this->assertSame('skip', $primary->missing_policy);
        $this->assertSame('cumulative_assessment', $primary->window_rule);
        $this->assertSame(
            ['monthly', 'midterm', 'endterm'],
            $primary->components()->orderBy('sort')->pluck('opens_window')->all(),
        );
        $this->assertSame(
            ['Mathematics', 'English', 'Science', 'French', 'Computing', 'Global Perspectives', 'Swahili'],
            $primary->reportSubjects()->with('subject')->orderBy('sort')->get()->pluck('subject.name')->all(),
        );
        foreach (['Primary CPA', 'Skill-3', 'Skill-4'] as $name) {
            $this->assertSame('ratings_only', $this->scheme($name)->result_type);
        }
        $this->assertSame(0, LevelTermScheme::count());
    }

    public function test_reseeding_keeps_admin_changes(): void
    {
        $admin = $this->user('admin');
        app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $this->weighted(20, 30, 50), $admin);
        $counts = [GradeScale::count(), RatingScale::count(), SchemeVersion::count(), Subject::count()];

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame($counts, [GradeScale::count(), RatingScale::count(), SchemeVersion::count(), Subject::count()]);
    }

    // ── versions and immutability ────────────────────────────────────────────

    public function test_an_edit_creates_a_new_version_and_leaves_the_old_one(): void
    {
        $old = $this->version('IGCSE');

        $new = app(StoreSchemeVersionAction::class)->execute($old->scheme, $this->weighted(20, 30, 50), $this->user('admin'));

        $this->assertSame(2, $new->version);
        $this->assertSame([25.0, 25.0, 25.0, 25.0, 50.0], $old->components()->orderBy('sort')->get()->map(fn ($c) => (float) $c->weight)->all());
        $this->assertSame([20.0, 20.0, 20.0, 30.0, 50.0], $new->components()->orderBy('sort')->get()->map(fn ($c) => (float) $c->weight)->all());
        $this->assertSame($old->rounding_steps, $new->rounding_steps);
        $this->assertDatabaseHas('audit_events', ['action' => 'assessment.scheme_version_created', 'entity_id' => (string) $new->id]);
    }

    public function test_versions_scales_and_their_rows_cannot_be_updated_or_deleted(): void
    {
        $version = $this->version('IGCSE');
        $scale = GradeScale::where('name', 'IGCSE')->firstOrFail();
        $rating = RatingScale::where('name', 'CPA')->firstOrFail();
        $rows = [
            $version, $version->components()->firstOrFail(), $this->version('Primary Numeric')->reportSubjects()->firstOrFail(),
            $scale, $scale->bands()->firstOrFail(), $rating, $rating->options()->firstOrFail(), $version->scheme,
        ];

        foreach ($rows as $row) {
            foreach (['update', 'delete', 'touch'] as $method) {
                try {
                    match ($method) {
                        'update' => $row->forceFill(['created_at' => now()->subYear()])->save(),
                        'delete' => $row->delete(),
                        'touch' => $row->touch(),
                    };
                    $this->fail(get_class($row)." allowed {$method}");
                } catch (\LogicException $e) {
                    $this->assertStringContainsString('immutable', $e->getMessage());
                }
            }
        }
    }

    // ── weights and shape ────────────────────────────────────────────────────

    public function test_weights_must_total_exactly_100(): void
    {
        $admin = $this->user('admin');

        foreach ([[20, 20, 50], [26, 25, 50], [25, 25, 49.99]] as [$cw, $mid, $end]) {
            try {
                app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $this->weighted($cw, $mid, $end), $admin);
                $this->fail("{$cw}/{$mid}/{$end} was accepted");
            } catch (ValidationException $e) {
                $this->assertStringContainsString('100', $e->errors()['components'][0]);
            }
        }
        $this->assertSame(1, $this->version('IGCSE')->version);
    }

    public function test_components_of_one_group_must_share_the_weight(): void
    {
        $data = $this->weighted(25, 25, 50);
        $data['components'][1]['weight'] = 20;

        $this->expectException(ValidationException::class);
        app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $data, $this->user('admin'));
    }

    public function test_a_scale_from_another_section_is_refused(): void
    {
        $data = $this->weighted(25, 25, 50);
        $data['grade_scale_id'] = GradeScale::where('name', 'Primary')->value('id');

        $this->expectException(ValidationException::class);
        app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $data, $this->user('admin'));
    }

    public function test_a_new_scheme_gets_rounding_and_window_rules_from_its_result_type(): void
    {
        $version = app(StoreSchemeAction::class)->execute(array_merge($this->weighted(25, 25, 50), [
            'section_id' => $this->section('igcse')->id,
            'name' => 'IGCSE resit',
            'result_type' => 'weighted_components',
        ]), $this->user('admin'));

        $this->assertSame(1, $version->version);
        $this->assertSame(['component', 'group_average', 'weighted_part', 'total'], array_column($version->rounding_steps, 'step'));
        $this->assertSame('term_open', $version->window_rule);
    }

    public function test_grade_scale_edit_is_a_new_version(): void
    {
        $scale = app(StoreGradeScaleAction::class)->execute([
            'section_id' => $this->section('igcse')->id,
            'name' => 'IGCSE',
            'bands' => [['label' => 'P', 'min_score' => 50, 'descriptor' => null], ['label' => 'U', 'min_score' => 0, 'descriptor' => null]],
        ], $this->user('admin'));

        $this->assertSame(2, $scale->version);
        $this->assertSame(9, GradeScale::where('name', 'IGCSE')->where('version', 1)->firstOrFail()->bands()->count());
    }

    public function test_bands_without_a_zero_or_with_duplicates_are_refused(): void
    {
        $band = fn (string $label, int $min) => ['label' => $label, 'min_score' => $min, 'descriptor' => null];

        foreach ([[$band('P', 50)], [$band('P', 0), $band('Q', 0)], [$band('P', 50), $band('P', 0)]] as $bands) {
            try {
                app(StoreGradeScaleAction::class)->execute(
                    ['section_id' => $this->section('igcse')->id, 'name' => 'Bad', 'bands' => $bands],
                    $this->user('admin'),
                );
                $this->fail('accepted '.json_encode($bands));
            } catch (ValidationException) {
                $this->assertSame(0, GradeScale::where('name', 'Bad')->count());
            }
        }
    }

    public function test_duplicate_rating_labels_are_refused(): void
    {
        $option = ['label' => 'Good', 'description' => null, 'legend' => null];

        $this->expectException(ValidationException::class);
        app(StoreRatingScaleAction::class)->execute(
            ['section_id' => $this->section('primary')->id, 'name' => 'Bad', 'options' => [$option, $option]],
            $this->user('admin'),
        );
    }

    // ── term links ───────────────────────────────────────────────────────────

    public function test_linking_a_version_to_a_term_is_audited_and_can_change_before_lock(): void
    {
        $admin = $this->user('admin');
        $levelTerm = $this->currentLevelTerm();
        $first = $this->version('IGCSE');
        $second = app(StoreSchemeVersionAction::class)->execute($first->scheme, $this->weighted(20, 30, 50), $admin);

        $this->link($admin, $levelTerm, 'Year 10', 'numeric', $first);
        $link = $this->link($admin, $levelTerm, 'Year 10', 'numeric', $second);

        $this->assertSame($second->id, $link->scheme_version_id);
        $this->assertSame(1, LevelTermScheme::count());
        $event = AuditEvent::where('action', 'assessment.scheme_linked')->latest('id')->firstOrFail();
        $this->assertSame($first->id, $event->before_json['scheme_version_id']);
    }

    public function test_a_locked_link_cannot_change_even_for_super_admin(): void
    {
        $admin = $this->user('super_admin');
        $levelTerm = $this->currentLevelTerm();
        $first = $this->version('IGCSE');
        $second = app(StoreSchemeVersionAction::class)->execute($first->scheme, $this->weighted(20, 30, 50), $admin);
        $this->link($admin, $levelTerm, 'Year 10', 'numeric', $first)->forceFill(['locked_at' => now()])->save();

        try {
            $this->link($admin, $levelTerm, 'Year 10', 'numeric', $second);
            $this->fail('locked link changed');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('next term', $e->errors()['scheme_version_id'][0]);
        }
        $this->assertSame($first->id, LevelTermScheme::firstOrFail()->scheme_version_id);
    }

    public function test_link_refuses_wrong_section_kind_level_closed_and_past_terms(): void
    {
        $admin = $this->user('admin');
        $past = $this->currentLevelTerm('secondary', 1);
        $current = $this->currentLevelTerm('secondary', 2);
        CurrentLevelTerm::where('level', 'secondary')->update(['level_term_id' => $current->id]);
        $primary = $this->currentLevelTerm('primary', 3);
        $closed = $this->currentLevelTerm('secondary', 4);
        $closed->update(['status' => 'closed']);
        $igcse = $this->version('IGCSE');

        $cases = [
            'scheme of another section' => [$current, 'Year 7', 'numeric', $igcse],
            'ratings scheme as numeric' => [$primary, 'Year 1', 'numeric', $this->version('Primary CPA')],
            'numeric scheme as cpa' => [$current, 'Year 10', 'cpa', $igcse],
            'primary level term for a secondary year' => [$primary, 'Year 10', 'numeric', $igcse],
            'closed term' => [$closed, 'Year 10', 'numeric', $igcse],
            'earlier term' => [$past, 'Year 10', 'numeric', $igcse],
        ];
        foreach ($cases as $case => [$levelTerm, $yearGroup, $kind, $version]) {
            try {
                $this->link($admin, $levelTerm, $yearGroup, $kind, $version);
                $this->fail("accepted: {$case}");
            } catch (ValidationException) {
                $this->assertSame(0, LevelTermScheme::count(), $case);
            }
        }
    }

    // ── authorization ────────────────────────────────────────────────────────

    public function test_heads_work_only_in_their_own_sections(): void
    {
        $primaryHead = $this->user('head_of_primary', 'early_years', 'primary');
        $secondaryHead = $this->user('head_of_secondary', 'lower_secondary', 'igcse', 'a_level');

        app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $this->weighted(20, 30, 50), $secondaryHead);

        $this->expectException(AuthorizationException::class);
        app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $this->weighted(25, 25, 50), $primaryHead);
    }

    public function test_actions_refuse_wrong_role_and_deactivated_user(): void
    {
        $deactivated = $this->user('admin');
        $deactivated->update(['is_active' => false]);

        foreach ([$this->user('subject_teacher', 'igcse'), $this->user('deputy_upper_secondary', 'igcse'), $deactivated] as $actor) {
            try {
                app(StoreSchemeVersionAction::class)->execute($this->scheme('IGCSE'), $this->weighted(25, 25, 50), $actor);
                $this->fail('accepted');
            } catch (AuthorizationException) {
                $this->assertSame(1, $this->version('IGCSE')->version);
            }
        }
    }

    public function test_every_other_action_checks_the_policy_itself(): void
    {
        $actor = $this->user('subject_teacher', 'igcse');
        $igcse = $this->section('igcse')->id;
        $levelTerm = $this->currentLevelTerm();
        $calls = [
            fn () => app(StoreGradeScaleAction::class)->execute(['section_id' => $igcse, 'name' => 'X', 'bands' => [['label' => 'U', 'min_score' => 0]]], $actor),
            fn () => app(StoreRatingScaleAction::class)->execute(['section_id' => $igcse, 'name' => 'X', 'options' => [['label' => 'a'], ['label' => 'b']]], $actor),
            fn () => $this->link($actor, $levelTerm, 'Year 10', 'numeric', $this->version('IGCSE')),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('accepted');
            } catch (AuthorizationException) {
                $this->assertSame(0, LevelTermScheme::count() + GradeScale::where('name', 'X')->count() + RatingScale::where('name', 'X')->count());
            }
        }
    }

    public function test_pages_and_posts_are_forbidden_without_settings_manage(): void
    {
        $this->actingAs($this->user('subject_teacher', 'igcse'));

        foreach (['schemes', 'schemes/create', 'grade-scales', 'grade-scales/create', 'rating-scales', 'rating-scales/create', 'term-schemes'] as $path) {
            $this->get("/assessment/{$path}")->assertForbidden();
        }
        // An empty body must still be refused, not answered with validation errors.
        foreach (['schemes', 'grade-scales', 'rating-scales', 'term-schemes'] as $path) {
            $this->post("/assessment/{$path}", [])->assertForbidden();
        }
        $this->post('/assessment/schemes/'.$this->scheme('IGCSE')->id.'/versions', [])->assertForbidden();
    }

    public function test_a_head_cannot_open_or_post_to_another_sections_scheme(): void
    {
        $this->actingAs($this->user('head_of_primary', 'early_years', 'primary'));
        $id = $this->scheme('IGCSE')->id;

        $this->get("/assessment/schemes/{$id}/versions/create")->assertForbidden();
        $this->post("/assessment/schemes/{$id}/versions", $this->weighted(25, 25, 50))->assertForbidden();
        $this->get('/assessment/schemes')->assertOk()->assertInertia(fn ($page) => $page
            ->component('assessment/schemes/index')
            ->has('schemes', 4));
    }

    public function test_a_head_sees_no_other_sections_links_and_cannot_probe_scale_ids(): void
    {
        $admin = $this->user('admin');
        $this->link($admin, $this->currentLevelTerm(), 'Year 10', 'numeric', $this->version('IGCSE'));
        $this->actingAs($this->user('head_of_primary', 'early_years', 'primary'));

        $this->get('/assessment/term-schemes')->assertOk()->assertInertia(fn ($page) => $page->where(
            'rows', fn ($rows) => collect($rows)->isNotEmpty() && ! collect($rows)->contains('year_group', 'Year 10'),
        ));

        foreach (['grade-scales' => GradeScale::class, 'rating-scales' => RatingScale::class] as $path => $model) {
            $foreign = $model::create(['section_id' => $this->section('igcse')->id, 'name' => 'Foreign', 'version' => 1]);
            $this->get("/assessment/{$path}/create?from={$foreign->id}")->assertOk()
                ->assertInertia(fn ($page) => $page->where('from', null));
        }
    }

    public function test_every_row_of_a_weighted_scheme_needs_a_weight(): void
    {
        $data = $this->weighted(25, 25, 50);
        foreach ([null, 'unset'] as $weight) {
            $rows = $data;
            $rows['components'][] = ['key' => 'extra', 'label' => 'Extra', 'weight' => null];
            if ($weight === 'unset') {
                unset($rows['components'][5]['weight']);
            }
            $this->actingAs($this->user('admin'))
                ->post('/assessment/schemes/'.$this->scheme('IGCSE')->id.'/versions', $rows)
                ->assertSessionHasErrors('components.5.weight');
        }
        $this->assertSame(1, $this->version('IGCSE')->version);
    }

    public function test_names_the_database_treats_as_equal_give_field_errors(): void
    {
        $this->actingAs($this->user('admin'));
        $igcse = $this->section('igcse')->id;

        $this->post('/assessment/grade-scales', ['section_id' => $igcse, 'name' => 'Accent', 'bands' => [
            ['label' => 'A', 'min_score' => 50], ['label' => 'Á', 'min_score' => 0],
        ]])->assertSessionHasErrors('bands');
        $this->post('/assessment/rating-scales', ['section_id' => $igcse, 'name' => 'Accent', 'options' => [
            ['label' => 'Secure'], ['label' => 'Sécure'],
        ]])->assertSessionHasErrors('options');

        $this->assertSame(0, GradeScale::where('name', 'Accent')->count() + RatingScale::where('name', 'Accent')->count());
    }

    public function test_deleting_a_section_or_year_group_in_use_is_refused_not_a_crash(): void
    {
        $admin = $this->user('super_admin');
        $section = Section::factory()->create(['code' => 'spare', 'name' => 'Spare']);
        GradeScale::create(['section_id' => $section->id, 'name' => 'Only', 'version' => 1]);
        $group = YearGroup::factory()->create(['section_id' => $this->section('igcse')->id, 'name' => 'Spare year']);
        LevelTermScheme::factory()->create(['year_group_id' => $group->id, 'scheme_version_id' => $this->version('IGCSE')->id]);

        foreach ([[DeleteSectionAction::class, $section], [DeleteYearGroupAction::class, $group]] as [$action, $model]) {
            try {
                app($action)->execute($model, $admin);
                $this->fail('deleted');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('assessment', $e->getMessage());
            }
        }
    }

    public function test_a_first_term_of_a_later_academic_year_can_be_linked(): void
    {
        $current = $this->currentLevelTerm('secondary', 3)->term->academicYear;
        $next = AcademicYear::factory()->create([
            'is_current' => false,
            'start_date' => $current->start_date->copy()->addYear(),
            'end_date' => $current->end_date->copy()->addYear(),
        ]);
        $term = Term::factory()->create(['academic_year_id' => $next->id, 'name' => 'Term 1', 'sort_order' => 1]);
        $levelTerm = LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'secondary', 'status' => 'open']);
        $admin = $this->user('admin');

        $this->link($admin, $levelTerm, 'Year 10', 'numeric', $this->version('IGCSE'));
        $this->assertDatabaseHas('level_term_schemes', ['level_term_id' => $levelTerm->id, 'source' => 'manual']);
    }

    // ── HTTP happy path and malformed input ──────────────────────────────────

    public function test_admin_sees_every_page_and_saves_over_http(): void
    {
        $this->actingAs($this->user('admin'));
        $this->currentLevelTerm();
        $id = $this->scheme('IGCSE')->id;

        foreach ([
            'schemes', 'schemes/create', "schemes/{$id}/versions/create", 'grade-scales', 'grade-scales/create',
            'rating-scales', 'rating-scales/create', 'term-schemes',
        ] as $path) {
            $this->get("/assessment/{$path}")->assertOk();
        }
        $this->post("/assessment/schemes/{$id}/versions", $this->weighted(20, 30, 50))
            ->assertRedirect('/assessment/schemes')->assertSessionHas('message');
        $this->assertSame(2, $this->version('IGCSE')->version);
    }

    public function test_malformed_and_oversized_input_is_refused_with_field_errors(): void
    {
        $this->actingAs($this->user('admin'));
        $id = $this->scheme('IGCSE')->id;
        $bad = $this->weighted(25, 25, 50);
        $bad['components'][0]['weight'] = 'abc';
        $bad['components'][1]['key'] = str_repeat('x', 500);
        $bad['components'][2]['weight'] = -1;

        $this->post("/assessment/schemes/{$id}/versions", $bad)
            ->assertSessionHasErrors(['components.0.weight', 'components.1.key', 'components.2.weight']);
        $this->post("/assessment/schemes/{$id}/versions", ['components' => array_fill(0, 500, [])])
            ->assertSessionHasErrors('components');
        $this->assertSame(1, $this->version('IGCSE')->version);
    }
}
