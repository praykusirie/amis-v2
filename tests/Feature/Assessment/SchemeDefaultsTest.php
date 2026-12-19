<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\LinkSchemeAction;
use App\Modules\Assessment\Actions\StoreSchemeDefaultAction;
use App\Modules\Assessment\Actions\StoreSchemeVersionAction;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Actions\DeleteYearGroupAction;
use App\Modules\Core\Actions\SetCurrentAcademicYearAction;
use App\Modules\Core\Actions\SwitchCurrentTermAction;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Database\Seeders\YearGroupSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class SchemeDefaultsTest extends TestCase
{
    use RefreshDatabase;

    /** Year groups per seeded default: 3 early years, 6 primary (two kinds), 7 secondary. */
    private const PRIMARY_LINKS = 15;

    private const SECONDARY_LINKS = 7;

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

    private function group(string $name): YearGroup
    {
        return YearGroup::where('name', $name)->firstOrFail();
    }

    private function scheme(string $name): AssessmentScheme
    {
        return AssessmentScheme::where('name', $name)->firstOrFail();
    }

    private function latest(string $name): SchemeVersion
    {
        return $this->scheme($name)->versions()->orderByDesc('version')->firstOrFail();
    }

    private function levelTerm(string $level = 'secondary', int $order = 1, bool $current = true, string $status = 'open'): LevelTerm
    {
        $year = AcademicYear::firstWhere('is_current', true) ?? AcademicYear::factory()->create(['is_current' => true]);
        $term = Term::firstWhere(['academic_year_id' => $year->id, 'sort_order' => $order])
            ?? Term::factory()->create(['academic_year_id' => $year->id, 'name' => "Term {$order}", 'sort_order' => $order]);
        $levelTerm = LevelTerm::factory()->create(['term_id' => $term->id, 'level' => $level, 'status' => $status]);
        if ($current) {
            CurrentLevelTerm::updateOrCreate(['level' => $level], ['level_term_id' => $levelTerm->id]);
        }

        return $levelTerm;
    }

    private function resolve(LevelTerm $term, string $group, string $kind = 'numeric'): LevelTermScheme
    {
        return app(ResolveTermScheme::class)->resolve($term, $this->group($group), $kind, 'test');
    }

    private function setDefault(User $actor, string $group, string $kind, string $scheme): YearGroupSchemeDefault
    {
        return app(StoreSchemeDefaultAction::class)->execute([
            'year_group_id' => $this->group($group)->id,
            'entry_kind' => $kind,
            'assessment_scheme_id' => $this->scheme($scheme)->id,
        ], $actor);
    }

    private function newVersion(string $name): SchemeVersion
    {
        $old = $this->latest($name)->load('components');

        return app(StoreSchemeVersionAction::class)->execute($this->scheme($name), [
            'grade_scale_id' => $old->grade_scale_id,
            'missing_policy' => $old->missing_policy,
            'components' => $old->components->map->only(['key', 'label', 'group_key', 'weight', 'opens_window'])->all(),
        ], $this->user('admin'));
    }

    private function markFor(LevelTerm $term, ?string $group): void
    {
        $student = Student::factory()->create();
        if ($group !== null) {
            $class = SchoolClass::where('year_group_id', $this->group($group)->id)->firstOrFail();
            Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => $term->term->academic_year_id]);
        }
        NumericScore::factory()->create([
            'student_id' => $student->id,
            'level_term_id' => $term->id,
            'scheme_component_id' => $this->latest('IGCSE')->components()->value('id'),
            'subject_id' => Subject::firstOrCreate(['section_id' => Section::where('code', 'igcse')->value('id'), 'name' => 'Physics'], ['subject_type' => 'Academic', 'is_optional' => false, 'is_active' => true])->id,
        ]);
    }

    private function copyOfScheme(string $name, string $as): AssessmentScheme
    {
        $original = $this->scheme($name);
        $copy = AssessmentScheme::create(['section_id' => $original->section_id, 'name' => $as, 'result_type' => $original->result_type]);
        $version = $this->latest($name)->replicate()->fill(['assessment_scheme_id' => $copy->id]);
        $version->save();

        return $copy;
    }

    // ── R1 seeded defaults ───────────────────────────────────────────────────

    public function test_every_year_group_gets_the_default_the_school_already_uses(): void
    {
        $map = YearGroupSchemeDefault::with('yearGroup', 'scheme')->get()
            ->map(fn ($d) => "{$d->yearGroup->name}:{$d->entry_kind}:{$d->scheme->name}")->sort()->values()->all();

        $expected = ['Nursery:skill:Skill-3', 'Junior:skill:Skill-4', 'Senior:skill:Skill-4'];
        foreach (range(1, 6) as $y) {
            array_push($expected, "Year {$y}:numeric:Primary Numeric", "Year {$y}:cpa:Primary CPA");
        }
        foreach ([7 => 'Lower Secondary', 8 => 'Lower Secondary', 9 => 'Lower Secondary', 10 => 'IGCSE', 11 => 'IGCSE', 12 => 'A-Level', 13 => 'A-Level'] as $y => $name) {
            $expected[] = "Year {$y}:numeric:{$name}";
        }
        sort($expected);

        $this->assertSame($expected, $map);
    }

    public function test_seeding_again_keeps_an_edited_default(): void
    {
        $this->copyOfScheme('IGCSE', 'IGCSE Extended');
        $this->setDefault($this->user('admin'), 'Year 10', 'numeric', 'IGCSE Extended');

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame('IGCSE Extended', YearGroupSchemeDefault::where('year_group_id', $this->group('Year 10')->id)->first()->scheme->name);
        $this->assertSame(22, YearGroupSchemeDefault::count());
    }

    public function test_a_year_group_with_a_default_can_still_be_deleted(): void
    {
        $group = YearGroup::factory()->create(['section_id' => Section::where('code', 'igcse')->value('id'), 'name' => 'Spare']);
        YearGroupSchemeDefault::create(['year_group_id' => $group->id, 'entry_kind' => 'numeric', 'assessment_scheme_id' => $this->scheme('IGCSE')->id]);

        app(DeleteYearGroupAction::class)->execute($group, $this->user('super_admin'));

        $this->assertDatabaseMissing('year_groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('year_group_scheme_defaults', ['year_group_id' => $group->id]);
    }

    public function test_unused_automatic_links_do_not_block_deleting_a_year_group_but_chosen_ones_do(): void
    {
        $term = $this->levelTerm();
        $group = fn (string $name) => YearGroup::factory()->create(['section_id' => Section::where('code', 'igcse')->value('id'), 'name' => $name]);
        [$auto, $chosen] = [$group('Auto'), $group('Chosen')];
        foreach ([[$auto, 'default'], [$chosen, 'manual']] as [$g, $source]) {
            LevelTermScheme::create([
                'level_term_id' => $term->id, 'year_group_id' => $g->id, 'entry_kind' => 'numeric',
                'scheme_version_id' => $this->latest('IGCSE')->id, 'source' => $source,
            ]);
        }
        $actor = $this->user('super_admin');
        YearGroupSchemeDefault::create(['year_group_id' => $auto->id, 'entry_kind' => 'numeric', 'assessment_scheme_id' => $this->scheme('IGCSE')->id]);
        $link = LevelTermScheme::where('year_group_id', $auto->id)->firstOrFail();

        app(DeleteYearGroupAction::class)->execute($auto, $actor);
        $before = AuditEvent::where('action', 'delete')->where('entity_type', 'year_group')->firstOrFail()->before_json;
        $this->assertSame([$link->auditRow()], $before['removed_links']);
        $this->assertSame([['entry_kind' => 'numeric', 'assessment_scheme_id' => $this->scheme('IGCSE')->id]], $before['removed_defaults']);
        $this->assertRefused(fn () => app(DeleteYearGroupAction::class)->execute($chosen, $actor), \InvalidArgumentException::class);

        $this->assertDatabaseMissing('year_groups', ['id' => $auto->id]);
        $this->assertDatabaseHas('year_groups', ['id' => $chosen->id]);
    }

    // ── R2 kinds ─────────────────────────────────────────────────────────────

    public function test_a_kind_the_year_group_does_not_use_is_refused_everywhere(): void
    {
        $admin = $this->user('admin');
        $primary = $this->levelTerm('primary');
        $cases = [['Nursery', 'cpa', 'Skill-3'], ['Year 1', 'skill', 'Primary CPA'], ['Nursery', 'numeric', 'Skill-3'], ['Year 10', 'cpa', 'IGCSE']];

        foreach ($cases as [$group, $kind, $scheme]) {
            $this->assertRefused(fn () => $this->setDefault($admin, $group, $kind, $scheme));
            $this->assertRefused(fn () => app(LinkSchemeAction::class)->execute([
                'level_term_id' => $primary->id, 'year_group_id' => $this->group($group)->id,
                'entry_kind' => $kind, 'scheme_version_id' => $this->latest($scheme)->id,
            ], $admin));
        }
        $this->assertRefused(fn () => $this->resolve($primary, 'Nursery', 'cpa'));
        $this->assertDatabaseCount('level_term_schemes', 0);
    }

    public function test_a_default_must_be_a_scheme_of_the_same_section_and_shape(): void
    {
        $admin = $this->user('admin');

        $this->assertRefused(fn () => $this->setDefault($admin, 'Year 10', 'numeric', 'A-Level'));
        $this->assertRefused(fn () => $this->setDefault($admin, 'Year 1', 'numeric', 'Primary CPA'));
        $this->assertRefused(fn () => $this->setDefault($admin, 'Year 1', 'cpa', 'Primary Numeric'));
    }

    // ── R3 resolve ───────────────────────────────────────────────────────────

    public function test_resolving_twice_creates_one_link_at_the_latest_version_and_audits_it_as_system(): void
    {
        $term = $this->levelTerm();
        $v2 = $this->newVersion('IGCSE');

        $first = $this->resolve($term, 'Year 10');
        $second = $this->resolve($term, 'Year 10');

        $this->assertSame($first->id, $second->id);
        $this->assertSame($v2->id, $first->scheme_version_id);
        $this->assertSame('default', $first->source);
        $this->assertDatabaseCount('level_term_schemes', 1);
        $events = AuditEvent::where('action', 'assessment.term_links_created')->get();
        $this->assertCount(1, $events);
        $this->assertSame('system', $events[0]->actor_name);
        $this->assertSame('test', $events[0]->after_json['triggered_by']);
        $this->assertSame([LevelTerm::class, (string) $term->id], [$events[0]->entity_type, $events[0]->entity_id]);
        $this->assertNull($events[0]->before_json['links'][0]['scheme_version_id']);
        $this->assertSame($v2->id, $events[0]->after_json['links'][0]['scheme_version_id']);
    }

    public function test_a_link_created_by_someone_else_in_between_is_returned_not_duplicated(): void
    {
        $term = $this->levelTerm();
        $competing = $this->latest('IGCSE')->id;
        LevelTermScheme::creating(function (LevelTermScheme $link) use ($competing): void {
            DB::table('level_term_schemes')->insert([
                'level_term_id' => $link->level_term_id, 'year_group_id' => $link->year_group_id,
                'entry_kind' => $link->entry_kind, 'scheme_version_id' => $competing, 'source' => 'manual',
            ]);
        });

        $link = $this->resolve($term, 'Year 10');

        $this->assertSame('manual', $link->source);
        $this->assertDatabaseCount('level_term_schemes', 1);
        $this->assertDatabaseMissing('audit_events', ['action' => 'assessment.term_links_created']);
    }

    public function test_no_default_is_refused_with_the_year_group_named(): void
    {
        $term = $this->levelTerm();
        YearGroupSchemeDefault::where('year_group_id', $this->group('Year 9')->id)->delete();

        try {
            $this->resolve($term, 'Year 9');
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Year 9', $e->getMessage());
        }
        $this->assertDatabaseCount('level_term_schemes', 0);
    }

    public function test_a_term_of_the_other_level_is_refused(): void
    {
        $this->assertRefused(fn () => $this->resolve($this->levelTerm('secondary'), 'Year 1'));
        $this->assertDatabaseCount('level_term_schemes', 0);
    }

    public function test_marks_without_a_link_are_never_given_a_guessed_version(): void
    {
        $past = $this->levelTerm(current: false, status: 'closed');
        $this->markFor($past, 'Year 10');

        try {
            $this->resolve($past, 'Year 10');
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Year 10', $e->getMessage());
            $this->assertStringContainsString('marks', $e->getMessage());
        }

        // Another year group's marks in the same term say nothing about this one.
        $this->assertNotNull($this->resolve($past, 'Year 12')->id);
    }

    public function test_marks_of_a_student_with_no_enrolment_block_every_year_group(): void
    {
        $past = $this->levelTerm(current: false, status: 'closed');
        $this->markFor($past, null);

        $this->assertRefused(fn () => $this->resolve($past, 'Year 12'));
    }

    public function test_an_existing_link_is_returned_even_when_the_term_has_marks(): void
    {
        $term = $this->levelTerm();
        $link = $this->resolve($term, 'Year 10');
        $this->markFor($term, 'Year 10');

        $this->assertSame($link->id, $this->resolve($term, 'Year 10')->id);
    }

    public function test_numeric_marks_block_only_the_numeric_link_of_a_year_group(): void
    {
        $past = $this->levelTerm('primary', current: false, status: 'closed');
        $this->markFor($past, 'Year 3');

        $this->assertRefused(fn () => $this->resolve($past, 'Year 3', 'numeric'));
        $this->assertSame('cpa', $this->resolve($past, 'Year 3', 'cpa')->entry_kind);
    }

    public function test_only_authorizing_actions_and_the_command_reach_the_service(): void
    {
        $callers = collect(File::allFiles(app_path()))
            ->filter(fn ($f) => str_contains($f->getContents(), 'ResolveTermScheme') && $f->getFilename() !== 'ResolveTermScheme.php')
            ->map(fn ($f) => $f->getFilename())->sort()->values()->all();

        // Term1LinksStep is a console import step run by the owner on a target he confirmed (13c), like the command.
        // MarkWriteAction, RatingWriteAction and SkillWriteAction are the bases of the save and clear actions and authorize before the service (checked below).
        $this->assertSame(['CreateTermLinksCommand.php', 'MarkWriteAction.php', 'RatingWriteAction.php', 'SetCurrentAcademicYearAction.php', 'SkillWriteAction.php', 'SwitchCurrentTermAction.php', 'Term1LinksStep.php'], $callers);

        foreach (['Core/Actions/SetCurrentAcademicYearAction', 'Core/Actions/SwitchCurrentTermAction', 'Assessment/Actions/MarkWriteAction', 'Assessment/Actions/RatingWriteAction', 'Assessment/Actions/SkillWriteAction'] as $action) {
            $source = File::get(app_path("Modules/{$action}.php"));
            $this->assertLessThan(
                strpos($source, str_contains($source, 'ResolveTermScheme::class') ? 'ResolveTermScheme::class' : '->schemes->resolve('),
                strpos($source, 'Gate::forUser($actor)->authorize('),
            );
        }
    }

    // ── R4 term becomes current ──────────────────────────────────────────────

    public function test_switching_term_creates_every_link_with_one_audit_entry_and_no_duplicates(): void
    {
        $admin = $this->user('admin');
        $this->levelTerm('primary', 1);
        $next = $this->levelTerm('primary', 2, current: false);

        app(SwitchCurrentTermAction::class)->execute($next, $admin);

        $this->assertSame(self::PRIMARY_LINKS, LevelTermScheme::where('level_term_id', $next->id)->count());
        $events = AuditEvent::where('action', 'assessment.term_links_created')->get();
        $this->assertCount(1, $events);
        $this->assertCount(self::PRIMARY_LINKS, $events[0]->after_json['links']);
        $this->assertSame(['system', $admin->id], [$events[0]->actor_name, $events[0]->after_json['triggered_by']]);

        $this->artisan('assessment:create-term-links')->assertSuccessful();
        $this->assertSame(self::PRIMARY_LINKS, LevelTermScheme::count());
    }

    public function test_a_new_current_year_creates_links_for_both_levels(): void
    {
        $this->levelTerm('primary');
        $this->levelTerm('secondary');
        $start = AcademicYear::where('is_current', true)->firstOrFail()->start_date->copy()->addYear();
        $year = AcademicYear::factory()->create(['year_label' => 'Next', 'start_date' => $start, 'end_date' => $start->copy()->addYear(), 'is_current' => false]);
        $term = Term::factory()->create(['academic_year_id' => $year->id, 'sort_order' => 1]);
        LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'primary']);
        LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'secondary']);

        $admin = $this->user('admin');
        app(SetCurrentAcademicYearAction::class)->execute($year, $admin);

        $this->assertSame(self::PRIMARY_LINKS + self::SECONDARY_LINKS, LevelTermScheme::count());
        $this->assertSame(
            [$admin->id, $admin->id],
            AuditEvent::where('action', 'assessment.term_links_created')->get()->map(fn ($e) => $e->after_json['triggered_by'])->all(),
        );
    }

    public function test_a_failure_while_creating_links_does_not_undo_the_switch(): void
    {
        Exceptions::fake();
        $admin = $this->user('admin');
        $this->levelTerm('secondary', 1);
        $next = $this->levelTerm('secondary', 2, current: false);
        DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'insert into `level_term_schemes`')) {
                throw new RuntimeException('disk full');
            }
        });

        app(SwitchCurrentTermAction::class)->execute($next, $admin);

        $this->assertSame($next->id, CurrentLevelTerm::where('level', 'secondary')->value('level_term_id'));
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_command_creates_what_it_can_and_names_the_year_groups_it_cannot(): void
    {
        $this->levelTerm('secondary');
        YearGroup::factory()->create(['section_id' => Section::where('code', 'igcse')->value('id'), 'name' => 'Spare']);
        $this->group('Year 13')->update(['is_active' => false]);

        $this->artisan('assessment:create-term-links')->expectsOutputToContain('Spare')->assertSuccessful();

        $this->assertSame(self::SECONDARY_LINKS - 1, LevelTermScheme::count());
        $event = AuditEvent::where('action', 'assessment.term_links_created')->firstOrFail();
        $this->assertSame(['system', 'assessment:create-term-links'], [$event->actor_name, $event->after_json['triggered_by']]);
    }

    public function test_the_command_alone_creates_missing_defaults_and_keeps_edited_ones(): void
    {
        $this->levelTerm('primary');
        $this->levelTerm('secondary');
        $this->copyOfScheme('IGCSE', 'IGCSE Extended');
        $this->setDefault($this->user('admin'), 'Year 10', 'numeric', 'IGCSE Extended');
        YearGroupSchemeDefault::where('year_group_id', '!=', $this->group('Year 10')->id)->delete();

        $this->artisan('assessment:create-term-links')->assertSuccessful();

        $this->assertSame(22, YearGroupSchemeDefault::count());
        $this->assertSame('IGCSE Extended', YearGroupSchemeDefault::where('year_group_id', $this->group('Year 10')->id)->firstOrFail()->scheme->name);
        $this->assertSame(self::PRIMARY_LINKS + self::SECONDARY_LINKS, LevelTermScheme::count());
        $events = fn () => AuditEvent::where('action', 'assessment.scheme_defaults_created')->orderByDesc('id')->get();
        $event = $events()->firstOrFail();
        $this->assertSame(['system', 'assessment:create-term-links'], [$event->actor_name, $event->after_json['triggered_by']]);
        $this->assertCount(21, $event->after_json['defaults']);
        $count = $events()->count();

        $this->artisan('assessment:create-term-links')->assertSuccessful();
        $this->assertSame(22, YearGroupSchemeDefault::count());
        $this->assertCount($count, $events());
    }

    public function test_the_command_names_a_scheme_that_is_missing(): void
    {
        YearGroupSchemeDefault::query()->delete();
        DB::table('assessment_schemes')->where('name', 'Skill-3')->update(['name' => 'Renamed']);

        $this->artisan('assessment:create-term-links')->expectsOutputToContain('Skill-3')->assertSuccessful();

        $this->assertSame(21, YearGroupSchemeDefault::count());
    }

    public function test_the_seeder_creates_links_for_the_term_already_current(): void
    {
        $this->levelTerm('secondary');

        $this->seed(AssessmentSchemeSeeder::class);

        $this->assertSame(self::SECONDARY_LINKS, LevelTermScheme::count());
    }

    public function test_a_link_saved_while_the_batch_runs_does_not_lose_the_others(): void
    {
        $term = $this->levelTerm();
        $version = $this->latest('IGCSE')->id;
        $raced = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$raced, $term, $version): void {
            if (! $raced && str_starts_with($sql, 'insert into `level_term_schemes`')) {
                $raced = true;
                DB::table('level_term_schemes')->insert([
                    'level_term_id' => $term->id, 'year_group_id' => $this->group('Year 10')->id,
                    'entry_kind' => 'numeric', 'scheme_version_id' => $version,
                ]);
            }
        });

        app(ResolveTermScheme::class)->createForTerm($term, 'test');

        $this->assertTrue($raced);
        $this->assertSame(self::SECONDARY_LINKS, LevelTermScheme::count());
    }

    public function test_a_section_added_later_can_still_be_given_a_marks_scheme(): void
    {
        $section = Section::create(['code' => 'sixth_form', 'name' => 'Sixth Form', 'sort_order' => 9, 'is_active' => true]);
        $group = YearGroup::factory()->create(['section_id' => $section->id, 'name' => 'Upper Sixth']);
        $scheme = AssessmentScheme::create(['section_id' => $section->id, 'name' => 'Sixth', 'result_type' => 'weighted_components']);
        $this->latest('A-Level')->replicate()->fill(['assessment_scheme_id' => $scheme->id])->save();

        $this->setDefault($this->user('admin'), 'Upper Sixth', 'numeric', 'Sixth');

        $this->assertSame($group->id, $this->resolve($this->levelTerm(), 'Upper Sixth')->year_group_id);
    }

    // ── R5, R6 versions and default changes ──────────────────────────────────

    public function test_a_new_version_moves_only_unlocked_default_links_of_open_terms(): void
    {
        $closed = $this->levelTerm(order: 1, current: false, status: 'closed');
        $closedLink = $this->resolve($closed, 'Year 10');
        $current = $this->levelTerm(order: 2);
        $moving = $this->resolve($current, 'Year 10');
        $locked = $this->resolve($current, 'Year 11');
        DB::table('level_term_schemes')->where('id', $locked->id)->update(['locked_at' => now()]);
        $later = $this->levelTerm(order: 3, current: false);
        $manual = app(LinkSchemeAction::class)->execute([
            'level_term_id' => $later->id, 'year_group_id' => $this->group('Year 10')->id,
            'entry_kind' => 'numeric', 'scheme_version_id' => $this->latest('IGCSE')->id,
        ], $this->user('admin'));
        $v1 = $this->latest('IGCSE')->id;

        $v2 = $this->newVersion('IGCSE')->id;

        $this->assertSame($v2, $moving->fresh()->scheme_version_id);
        $this->assertSame([$v1, $v1, $v1], [$closedLink->fresh()->scheme_version_id, $locked->fresh()->scheme_version_id, $manual->fresh()->scheme_version_id]);
        $events = AuditEvent::where('action', 'assessment.term_links_moved')->get();
        $this->assertCount(1, $events);
        $this->assertSame([AssessmentScheme::class, (string) $this->scheme('IGCSE')->id], [$events[0]->entity_type, $events[0]->entity_id]);
        $this->assertSame([['id' => $moving->id, 'level_term_id' => $current->id, 'year_group_id' => $moving->year_group_id, 'entry_kind' => 'numeric', 'scheme_version_id' => $v1]], $events[0]->before_json['links']);
        $this->assertSame($v2, $events[0]->after_json['links'][0]['scheme_version_id']);
    }

    public function test_changing_a_default_affects_only_links_created_afterwards(): void
    {
        $admin = $this->user('admin');
        $current = $this->levelTerm();
        $existing = $this->resolve($current, 'Year 10');
        $locked = $this->resolve($current, 'Year 11');
        DB::table('level_term_schemes')->where('id', $locked->id)->update(['locked_at' => now()]);
        $this->copyOfScheme('IGCSE', 'IGCSE Extended');

        $this->setDefault($admin, 'Year 10', 'numeric', 'IGCSE Extended');
        $this->setDefault($admin, 'Year 11', 'numeric', 'IGCSE Extended');

        $igcse = $this->latest('IGCSE')->id;
        $this->assertSame($igcse, $existing->fresh()->scheme_version_id);
        $this->assertSame($igcse, $locked->fresh()->scheme_version_id);
        $new = $this->resolve($this->levelTerm(order: 2, current: false), 'Year 10');
        $this->assertSame($this->latest('IGCSE Extended')->id, $new->scheme_version_id);
        $this->assertDatabaseHas('audit_events', ['action' => 'assessment.scheme_default_set']);
    }

    // ── R7 who may edit ──────────────────────────────────────────────────────

    public function test_a_head_edits_only_their_own_section(): void
    {
        $head = $this->user('head_of_primary', 'primary');
        $term = $this->levelTerm('secondary');
        $default = ['year_group_id' => $this->group('Year 10')->id, 'entry_kind' => 'numeric', 'assessment_scheme_id' => $this->scheme('IGCSE')->id];

        $this->actingAs($head)->post('/assessment/term-schemes/defaults', $default)->assertForbidden();
        $this->actingAs($head)->post('/assessment/term-schemes', [
            'level_term_id' => $term->id, 'year_group_id' => $default['year_group_id'],
            'entry_kind' => 'numeric', 'scheme_version_id' => $this->latest('IGCSE')->id,
        ])->assertForbidden();
        $this->assertRefused(fn () => $this->setDefault($head, 'Year 10', 'numeric', 'IGCSE'), AuthorizationException::class);
        $this->assertDatabaseCount('level_term_schemes', 0);

        $this->actingAs($head)->post('/assessment/term-schemes/defaults', [
            'year_group_id' => $this->group('Year 1')->id, 'entry_kind' => 'numeric', 'assessment_scheme_id' => $this->scheme('Primary Numeric')->id,
        ])->assertRedirect()->assertSessionHas('message');
    }

    public function test_teachers_see_and_change_nothing(): void
    {
        $teacher = $this->user('subject_teacher', 'igcse');

        $this->actingAs($teacher)->get('/assessment/term-schemes')->assertForbidden();
        $this->actingAs($teacher)->post('/assessment/term-schemes/defaults', [
            'year_group_id' => $this->group('Year 10')->id, 'entry_kind' => 'numeric', 'assessment_scheme_id' => $this->scheme('IGCSE')->id,
        ])->assertForbidden();
    }

    // ── R8, R9 screens ───────────────────────────────────────────────────────

    public function test_the_screen_shows_every_year_group_and_writes_nothing(): void
    {
        $this->levelTerm('secondary');
        YearGroupSchemeDefault::where('year_group_id', $this->group('Year 9')->id)->delete();
        $locked = $this->resolve($this->currentOf('secondary'), 'Year 10');
        DB::table('level_term_schemes')->where('id', $locked->id)->update(['locked_at' => now()]);
        $this->resolve($this->currentOf('secondary'), 'Year 11');

        $this->actingAs($this->user('admin'))->get('/assessment/term-schemes')->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $rows = collect($page->toArray()['props']['rows'])->keyBy(fn ($r) => "{$r['year_group']}:{$r['kind']}");
                // Secondary rows only have a term; primary and early years have none set in this test.
                $this->assertSame('locked', $rows['Year 10:numeric']['state']);
                $this->assertFalse($rows['Year 10:numeric']['can_change']);
                $this->assertSame('open', $rows['Year 11:numeric']['state']);
                $this->assertSame('unpinned', $rows['Year 12:numeric']['state']);
                $this->assertSame('A-Level, version 1', $rows['Year 12:numeric']['scheme']);
                $this->assertSame('no_default', $rows['Year 9:numeric']['state']);
                $this->assertSame('no_term', $rows['Year 1:numeric']['state']);
                $this->assertArrayHasKey('Year 1:cpa', $rows->all());
                $this->assertArrayHasKey('Nursery:skill', $rows->all());
            });

        $this->assertDatabaseCount('level_term_schemes', 2);
    }

    public function test_the_screen_tells_admins_what_was_created_or_moved(): void
    {
        $this->levelTerm('secondary');
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/assessment/term-schemes')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('note', null));

        $this->artisan('assessment:create-term-links');
        $this->actingAs($admin)->get('/assessment/term-schemes')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('note.action', 'created')->where('note.count', self::SECONDARY_LINKS));

        $this->newVersion('IGCSE');
        $this->actingAs($admin)->get('/assessment/term-schemes')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('note.action', 'moved')->where('note.count', 2));
    }

    public function test_the_note_counts_both_levels_and_skips_other_sections_changes(): void
    {
        $this->levelTerm('primary');
        $this->levelTerm('secondary');
        $head = $this->user('head_of_primary', 'primary');
        $this->artisan('assessment:create-term-links');

        $this->actingAs($this->user('admin'))->get('/assessment/term-schemes')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('note.count', self::PRIMARY_LINKS + self::SECONDARY_LINKS));

        // A later secondary change must not hide the head's own note.
        $this->newVersion('IGCSE');
        $this->actingAs($head)->get('/assessment/term-schemes')
            ->assertInertia(fn (AssertableInertia $p) => $p->where('note.action', 'created')->where('note.count', 12));
    }

    public function test_the_schemes_screen_says_which_year_groups_use_each_scheme(): void
    {
        $this->actingAs($this->user('admin'))->get('/assessment/schemes')->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $used = collect($page->toArray()['props']['schemes'])->pluck('used_by', 'name');
                $this->assertSame(['Year 10', 'Year 11'], $used['IGCSE']);
                $this->assertSame(['Junior', 'Senior'], $used['Skill-4']);
            });
    }

    // ── R10 query counts ─────────────────────────────────────────────────────

    public function test_queries_do_not_grow_with_the_number_of_year_groups(): void
    {
        $admin = $this->user('admin');
        $count = function (callable $work): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $work();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $secondary = $this->levelTerm('secondary');
        YearGroup::whereNotIn('id', [$this->group('Year 10')->id])->update(['is_active' => false]);
        $this->actingAs($admin)->get('/assessment/term-schemes'); // warm the permission cache
        $oneCreate = $count(fn () => app(ResolveTermScheme::class)->createForTerm($secondary, 'test'));
        $oneRead = $count(fn () => $this->actingAs($admin)->get('/assessment/term-schemes')->assertOk());

        YearGroup::query()->update(['is_active' => true]);
        DB::table('level_term_schemes')->delete();
        $manyCreate = $count(fn () => app(ResolveTermScheme::class)->createForTerm($secondary, 'test'));
        $manyRead = $count(fn () => $this->actingAs($admin)->get('/assessment/term-schemes')->assertOk());

        $this->assertSame($oneCreate, $manyCreate);
        $this->assertSame($oneRead, $manyRead);
    }

    private function currentOf(string $level): LevelTerm
    {
        return CurrentLevelTerm::where('level', $level)->firstOrFail()->levelTerm;
    }

    /** @param  class-string<\Throwable>  $expected */
    private function assertRefused(callable $work, string $expected = ValidationException::class): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($expected, $e);

            return;
        }
        $this->fail('Expected a refusal.');
    }
}
