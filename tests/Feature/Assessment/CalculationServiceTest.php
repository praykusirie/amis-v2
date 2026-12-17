<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\StoreSchemeVersionAction;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SectionSeeder;
use Database\Seeders\YearGroupSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CalculationServiceTest extends TestCase
{
    use RefreshDatabase;

    private LevelTerm $term;

    private Student $student;

    private Subject $maths;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed([SectionSeeder::class, RolesAndPermissionsSeeder::class, YearGroupSeeder::class, AssessmentSchemeSeeder::class]);
        $this->term = LevelTerm::factory()->create(['level' => 'secondary']);
        $this->student = Student::factory()->create();
        $this->maths = $this->subject('igcse', 'Maths');
    }

    private function subject(string $section, string $name, string $type = 'Academic'): Subject
    {
        return Subject::firstOrCreate(
            ['section_id' => Section::where('code', $section)->value('id'), 'name' => $name],
            ['subject_type' => $type, 'is_optional' => false, 'is_active' => true],
        );
    }

    private function version(string $scheme): SchemeVersion
    {
        return AssessmentScheme::where('name', $scheme)->firstOrFail()->versions()->orderByDesc('version')->firstOrFail();
    }

    /** @param  array<string, int|float|string>  $marks  component key => score, or 'absent' / 'not_entered' */
    private function marks(array $marks, ?Student $student = null, ?Subject $subject = null, string $scheme = 'IGCSE', ?SchemeVersion $version = null): void
    {
        $components = ($version ?? $this->version($scheme))->components()->pluck('id', 'key');
        foreach ($marks as $key => $mark) {
            NumericScore::create([
                'student_id' => ($student ?? $this->student)->id,
                'subject_id' => ($subject ?? $this->maths)->id,
                'level_term_id' => $this->term->id,
                'scheme_component_id' => $components[$key],
                'value' => is_numeric($mark) ? $mark : null,
                'status' => is_numeric($mark) ? 'entered' : $mark,
            ]);
        }
    }

    /** @param  array<string, mixed>  $payload */
    private function snapshot(array $payload, int $version = 1, ?Student $student = null, ?Subject $subject = null): ResultSnapshot
    {
        return ResultSnapshot::create([
            'student_id' => ($student ?? $this->student)->id,
            'subject_id' => ($subject ?? $this->maths)->id,
            'level_term_id' => $this->term->id,
            'snapshot_version' => $version,
            'scheme_version_id' => $this->version('IGCSE')->id,
            'result_type' => 'weighted_components',
            'payload' => $payload,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function read(?Student $student = null, ?Subject $subject = null): ?array
    {
        $student ??= $this->student;

        return app(CalculationService::class)->results($this->term->id, [$student->id])[$student->id][($subject ?? $this->maths)->id] ?? null;
    }

    public function test_a_result_is_computed_from_the_score_rows(): void
    {
        $this->marks(['cl1' => 82, 'cl2' => 83, 'midterm' => 74, 'endterm' => 75]);

        $result = $this->read();

        $this->assertSame([78, 'B', 'computed', $this->version('IGCSE')->id], [$result['final'], $result['grade'], $result['source'], $result['scheme_version_id']]);
        $this->assertNull($this->read(Student::factory()->create()), 'no scores, no result');
    }

    public function test_not_entered_is_not_zero_and_zero_is_not_blank(): void
    {
        $this->marks(['cl1' => 'not_entered', 'midterm' => 'not_entered']);
        $this->assertNull($this->read()['final']);

        $other = Student::factory()->create();
        $this->marks(['cl1' => 0], $other);
        $this->assertSame([0, 'U'], [$this->read($other)['final'], $this->read($other)['grade']]);
    }

    public function test_absent_is_left_out_of_the_primary_mean(): void
    {
        $maths = $this->subject('primary', 'Mathematics');
        $this->marks(['monthly' => 60, 'midterm' => 'absent', 'endterm' => 70], subject: $maths, scheme: 'Primary Numeric');

        $result = $this->read(subject: $maths);

        $this->assertSame([65, 'C', ['midterm']], [$result['final'], $result['grade'], $result['absent']]);
    }

    public function test_the_version_the_scores_point_at_is_used_after_the_scheme_changes(): void
    {
        $this->marks(['cl1' => 70, 'cl2' => 80, 'cl3' => 90, 'midterm' => 60, 'endterm' => 80]);
        $old = $this->version('IGCSE');
        $row = fn (string $key, int $weight, ?string $group = null) => ['key' => $key, 'label' => $key, 'group_key' => $group, 'weight' => $weight, 'opens_window' => null];
        app(StoreSchemeVersionAction::class)->execute($old->scheme, [
            'grade_scale_id' => $old->grade_scale_id,
            'missing_policy' => 'zero',
            'components' => [$row('cl1', 20, 'classwork'), $row('cl2', 20, 'classwork'), $row('cl3', 20, 'classwork'), $row('midterm', 30), $row('endterm', 50)],
        ], tap(User::factory()->withConfirmedTwoFactor()->create())->assignRole('admin'));

        $this->assertSame([75, $old->id], [$this->read()['final'], $this->read()['scheme_version_id']]);
    }

    public function test_scores_under_two_versions_are_flagged_and_never_totalled(): void
    {
        $this->marks(['cl1' => 70]);
        $this->marks(['midterm' => 60], scheme: 'A-Level', version: $this->version('A-Level'));
        $science = $this->subject('igcse', 'Science');
        $this->marks(['endterm' => 80], subject: $science);

        $result = $this->read();
        $this->assertTrue($result['mixed_versions']);
        $this->assertNull($result['final']);
        $this->assertNull($result['grade']);

        $overall = app(CalculationService::class)->overalls($this->term->id, [$this->student->id])[$this->student->id];
        $this->assertNull($overall['final'], 'an overall without the flagged subject would be wrong');
        $this->assertTrue($overall['mixed_versions']);
    }

    public function test_a_cleared_cell_of_another_version_does_not_flag_the_result(): void
    {
        $this->marks(['cl1' => 'not_entered'], scheme: 'A-Level');
        $this->marks(['endterm' => 80]);

        $this->assertSame(40, $this->read()['final']);
        $this->assertFalse($this->read()['mixed_versions']);
    }

    public function test_cleared_cells_under_two_versions_are_just_no_result(): void
    {
        $this->marks(['cl1' => 'not_entered'], scheme: 'A-Level');
        $this->marks(['endterm' => 'not_entered']);
        $this->marks(['endterm' => 80], subject: $this->subject('igcse', 'Science'));

        $this->assertSame([null, false], [$this->read()['final'], $this->read()['mixed_versions']]);

        $overall = app(CalculationService::class)->overalls($this->term->id, [$this->student->id])[$this->student->id];
        $this->assertSame([40, false], [$overall['final'], $overall['mixed_versions']]);
    }

    public function test_a_row_that_cannot_be_calculated_is_flagged_without_breaking_the_others(): void
    {
        $other = Student::factory()->create();
        $this->marks(['cl1' => 'absent']);
        $this->marks(['endterm' => 80], subject: $this->subject('igcse', 'Science'));
        $this->marks(['endterm' => 80], $other);

        $results = app(CalculationService::class)->results($this->term->id, [$this->student->id, $other->id]);
        $bad = $results[$this->student->id][$this->maths->id];
        $this->assertSame([null, true], [$bad['final'], $bad['not_calculable']]);
        $this->assertSame(40, $results[$other->id][$this->maths->id]['final']);

        $overalls = app(CalculationService::class)->overalls($this->term->id, [$this->student->id, $other->id]);
        $this->assertNull($overalls[$this->student->id]['final'], 'an overall without the flagged subject would be wrong');
        $this->assertTrue($overalls[$this->student->id]['not_calculable']);
        $this->assertSame(40, $overalls[$other->id]['final']);
    }

    public function test_a_flagged_subject_that_does_not_count_keeps_the_primary_overall(): void
    {
        $this->marks(['monthly' => 70], subject: $this->subject('primary', 'Mathematics'), scheme: 'Primary Numeric');
        $clubs = $this->subject('primary', 'Clubs', 'Activity');
        $this->marks(['monthly' => 10], subject: $clubs, scheme: 'Primary Numeric');
        $this->marks(['cl1' => 50], subject: $clubs);

        $overall = app(CalculationService::class)->overalls($this->term->id, [$this->student->id])[$this->student->id];

        $this->assertSame([70, false], [$overall['final'], $overall['mixed_versions']]);
    }

    public function test_the_latest_snapshot_wins_over_the_scores(): void
    {
        $this->marks(['endterm' => 80]);
        $this->snapshot(['final' => 55, 'grade' => 'D']);
        $this->assertSame([55, 'snapshot'], [$this->read()['final'], $this->read()['source']]);

        $this->snapshot(['final' => 57, 'grade' => 'D'], version: 2);
        NumericScore::query()->first()->update(['value' => 100]);

        $this->assertSame([57, 'snapshot', false], [$this->read()['final'], $this->read()['source'], $this->read()['mixed_versions']]);
    }

    public function test_a_snapshot_is_read_even_without_scores(): void
    {
        $this->snapshot(['final' => 55, 'grade' => 'D']);

        $this->assertSame(55, $this->read()['final']);
    }

    public function test_snapshots_cannot_be_changed_or_deleted_and_keys_are_unique(): void
    {
        $snapshot = $this->snapshot(['final' => 55]);
        foreach ([fn () => $snapshot->update(['payload' => ['final' => 99]]), fn () => $snapshot->delete()] as $change) {
            try {
                $change();
                $this->fail('changed');
            } catch (LogicException $e) {
                $this->assertStringContainsString('immutable', $e->getMessage());
            }
        }

        $this->marks(['endterm' => 80]);
        foreach ([fn () => $this->snapshot(['final' => 1]), fn () => $this->marks(['endterm' => 90])] as $duplicate) {
            try {
                $duplicate();
                $this->fail('duplicated');
            } catch (UniqueConstraintViolationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_secondary_overall_skips_subjects_without_a_result(): void
    {
        $this->marks(['cl1' => 82, 'cl2' => 83, 'midterm' => 74, 'endterm' => 75]);
        $this->marks(['cl1' => 70, 'cl2' => 80, 'cl3' => 90, 'midterm' => 60, 'endterm' => 80], subject: $this->subject('igcse', 'Science'));
        $this->marks(['cl1' => 'not_entered'], subject: $this->subject('igcse', 'History'));

        $overall = app(CalculationService::class)->overalls($this->term->id, [$this->student->id])[$this->student->id];

        // Finals 78 and 75.
        $this->assertSame([76.5, 'B'], [$overall['final'], $overall['grade']]);
    }

    public function test_primary_overall_counts_academic_subjects_only(): void
    {
        foreach (['Mathematics' => 70, 'English' => 80] as $name => $mark) {
            $this->marks(['monthly' => $mark], subject: $this->subject('primary', $name), scheme: 'Primary Numeric');
        }
        $this->marks(['monthly' => 10], subject: $this->subject('primary', 'Clubs', 'Activity'), scheme: 'Primary Numeric');

        $overall = app(CalculationService::class)->overalls($this->term->id, [$this->student->id])[$this->student->id];

        $this->assertSame([75, 'B'], [$overall['final'], $overall['grade']]);
    }

    public function test_the_snapshot_read_gives_a_parent_only_frozen_results(): void
    {
        $siblings = Student::factory()->count(3)->create();
        $this->snapshot(['final' => 55], student: $siblings[0]);
        $this->snapshot(['final' => 60], student: $siblings[1]);
        $this->marks(['endterm' => 80], $siblings[2]);
        $this->snapshot(['final' => 1]);

        $results = app(CalculationService::class)->snapshotResults($siblings->pluck('id')->all());

        $this->assertSame([$siblings[0]->id, $siblings[1]->id], array_keys($results), 'nothing for the third child, and no one else\'s child');
        $this->assertSame(55, $results[$siblings[0]->id][$this->term->id][$this->maths->id]['final']);
    }

    public function test_query_counts_do_not_grow_with_the_number_of_students(): void
    {
        $students = Student::factory()->count(30)->create();
        foreach ($students as $student) {
            $this->marks(['cl1' => 50, 'endterm' => 60], $student);
        }
        foreach ($students->take(10) as $student) {
            $this->snapshot(['final' => 50], student: $student);
        }

        $count = function (callable $call): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $call();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $service = app(CalculationService::class);

        foreach (['results', 'overalls'] as $method) {
            $few = $count(fn () => $service->$method($this->term->id, $students->take(1)->pluck('id')->all()));
            $many = $count(fn () => $service->$method($this->term->id, $students->pluck('id')->all()));
            $this->assertSame($few, $many, $method);
        }

        $this->assertSame(1, $count(fn () => $service->snapshotResults($students->take(10)->pluck('id')->all())));
    }

    public function test_a_locked_term_link_cannot_be_changed_or_deleted(): void
    {
        $link = LevelTermScheme::factory()->create(['level_term_id' => $this->term->id, 'year_group_id' => YearGroup::query()->value('id'), 'scheme_version_id' => $this->version('IGCSE')->id]);
        $link->forceFill(['locked_at' => now()])->save();

        foreach ([
            fn () => $link->forceFill(['scheme_version_id' => $this->version('A-Level')->id])->save(),
            fn () => $link->forceFill(['locked_at' => null])->save(),
            fn () => $link->delete(),
        ] as $change) {
            try {
                $change();
                $this->fail('changed');
            } catch (LogicException $e) {
                $this->assertStringContainsString('locked', $e->getMessage());
            }
            $link->refresh();
        }
    }

    public function test_scores_are_admin_level_only_and_snapshots_are_viewed_by_leaders_of_the_section(): void
    {
        $user = function (string $role, string ...$sections): User {
            $user = User::factory()->withConfirmedTwoFactor()->create();
            $user->assignRole($role);
            $user->sections()->sync(Section::whereIn('code', $sections)->pluck('id'));

            return $user;
        };
        $this->marks(['endterm' => 80]);
        $score = NumericScore::query()->first();
        $snapshot = $this->snapshot(['final' => 55]);

        foreach ([$user('super_admin'), $user('admin')] as $actor) {
            $this->assertTrue(Gate::forUser($actor)->allows('update', $score));
            $this->assertTrue(Gate::forUser($actor)->allows('view', $snapshot));
        }
        $head = $user('head_of_secondary', 'igcse');
        $this->assertTrue(Gate::forUser($head)->allows('view', $snapshot));
        $this->assertFalse(Gate::forUser($head)->allows('update', $score));

        foreach ([$user('head_of_primary', 'primary'), $user('subject_teacher', 'igcse'), $user('homeroom_teacher', 'igcse'), $user('parent'), $user('accountant', 'igcse')] as $actor) {
            foreach (['viewAny', 'create'] as $ability) {
                $this->assertFalse(Gate::forUser($actor)->allows($ability, NumericScore::class));
            }
            $this->assertFalse(Gate::forUser($actor)->allows('view', $snapshot));
        }

        $gone = $user('admin');
        $gone->update(['is_active' => false]);
        $this->assertFalse(Gate::forUser($gone)->allows('view', $snapshot));
    }

    public function test_the_screens_refuse_a_group_named_like_a_component(): void
    {
        $this->actingAs(tap(User::factory()->withConfirmedTwoFactor()->create())->assignRole('admin'));
        $version = $this->version('IGCSE');
        $row = fn (string $key, ?string $group) => ['key' => $key, 'label' => $key, 'group_key' => $group, 'weight' => 50, 'opens_window' => null];

        $this->post("/assessment/schemes/{$version->assessment_scheme_id}/versions", [
            'grade_scale_id' => $version->grade_scale_id, 'missing_policy' => 'zero', 'components' => [$row('cl1', 'endterm'), $row('endterm', null)],
        ])->assertSessionHasErrors('components');
        $this->assertSame(1, $this->version('IGCSE')->version);
    }

    public function test_the_screens_refuse_a_missing_score_setting_the_result_type_does_not_have(): void
    {
        $this->actingAs(tap(User::factory()->withConfirmedTwoFactor()->create())->assignRole('admin'));

        foreach (['IGCSE' => 'skip', 'Primary Numeric' => 'zero'] as $name => $policy) {
            $version = $this->version($name);
            $components = $version->components()->orderBy('sort')->get(['key', 'label', 'group_key', 'weight', 'opens_window'])->toArray();
            $this->post("/assessment/schemes/{$version->assessment_scheme_id}/versions", [
                'grade_scale_id' => $version->grade_scale_id, 'missing_policy' => $policy, 'components' => $components,
            ])->assertSessionHasErrors('missing_policy');
            $this->assertSame(1, $this->version($name)->version);
        }

        try {
            app(StoreSchemeVersionAction::class)->execute($this->version('IGCSE')->scheme, ['grade_scale_id' => $this->version('IGCSE')->grade_scale_id, 'missing_policy' => 'skip', 'components' => []], User::role('admin')->first());
            $this->fail('accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('missing_policy', $e->errors());
        }
    }
}
