<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\CorrectResultAction;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Actions\WithdrawReleaseAction;
use App\Modules\Assessment\Actions\WriteSnapshotsAction;
use App\Modules\Assessment\Jobs\FreezeSectionResultsJob;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Assessment\Policies\ResultSnapshotPolicy;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\ParentResults;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\UserPermissionRevoke;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** What a guardian may read: linked children, released and not withdrawn sections, not held, latest version, numbers only. */
class ParentResultsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const KEYS = ['cl1', 'cl2', 'cl3', 'midterm', 'endterm'];

    private User $admin;

    private LevelTerm $closed;

    private Subject $physics;

    private Subject $maths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->closed = $this->pastTerm();
        $this->admin = $this->makeUser('admin');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->maths = $this->makeSubject('Maths', 'lower_secondary');
        app(ResolveTermScheme::class)->createForTerm($this->closed, 'test');
    }

    /** A pupil with marks in their section's subject, enrolled in a class of that section. */
    private function pupil(string $section = 'igcse', array $attributes = []): Student
    {
        $student = Student::factory()->create($attributes);
        $class = $this->classOf($section === 'igcse' ? 'Year 10' : 'Year 7');
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id, 'status' => 'active']);
        $subject = $section === 'igcse' ? $this->physics : $this->maths;
        foreach (self::KEYS as $k => $key) {
            NumericScore::factory()->create(['student_id' => $student->id, 'subject_id' => $subject->id, 'level_term_id' => $this->closed->id,
                'scheme_component_id' => $this->componentId($key), 'value' => 50 + $k * 5 + $student->id % 7, 'status' => 'entered']);
        }

        return $student;
    }

    /** @param  list<Student>  $children */
    private function parentOf(array $children): User
    {
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        foreach ($children as $child) {
            DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        }

        return $user;
    }

    private function release(string $code = 'igcse'): ResultRelease
    {
        return app(ReleaseSectionResultsAction::class)->execute($this->closed, Section::where('code', $code)->firstOrFail(), $this->admin);
    }

    private function seen(User $parent, Student $child): array
    {
        return app(ParentResults::class)->forGuardian($parent)[$child->id]['results'] ?? [];
    }

    public function test_d1_a_parent_sees_only_linked_children_and_never_a_guessed_id(): void
    {
        [$mine, $other] = [$this->pupil(), $this->pupil()];
        $parent = $this->parentOf([$mine]);
        $stranger = $this->parentOf([$other]);
        $this->release();

        $all = app(ParentResults::class)->forGuardian($parent);
        $this->assertSame([$mine->id], array_keys($all));
        $this->assertSame([], app(ParentResults::class)->forGuardian($parent, [$other->id]), 'a foreign id in the filter is ignored');
        $this->assertSame([$other->id], array_keys(app(ParentResults::class)->forGuardian($stranger)));
        $this->assertNotNull(app(ParentResults::class)->forChild($parent, $mine->id));
        $this->expectException(AuthorizationException::class);
        app(ParentResults::class)->forChild($parent, $other->id);
    }

    public function test_d2_results_show_only_after_the_final_flip_and_not_after_a_withdrawal(): void
    {
        Queue::fake();
        $child = $this->pupil();
        $parent = $this->parentOf([$child]);

        $this->assertSame([], $this->seen($parent, $child), 'nothing released');
        $release = $this->release(); // job held: the row is freezing
        $this->assertSame('freezing', $release->status);
        $this->assertSame([], $this->seen($parent, $child), 'freezing shows nothing, not even a half-written snapshot');
        $this->assertSame([], app(ParentResults::class)->forGuardian($parent)[$child->id]['results']);

        app()->call([new FreezeSectionResultsJob($release->id), 'handle']);
        $this->assertSame([$this->physics->id], array_keys($this->seen($parent, $child)[$this->closed->id]));

        app(WithdrawReleaseAction::class)->execute($release->fresh(), 'Marks were under review.', $this->admin);
        $this->assertSame([], $this->seen($parent, $child), 'withdrawn hides again');
        $this->assertSame(1, ResultSnapshot::where('student_id', $child->id)->count(), 'the snapshot stays');
        $this->release();
        $this->assertNotSame([], $this->seen($parent, $child));
    }

    public function test_d2b_a_half_frozen_section_is_invisible_even_with_snapshots_in_place(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf([$child]);
        app(WriteSnapshotsAction::class)->write($this->closed->id, app(CalculationService::class)->results($this->closed->id, [$child->id]), null);
        $row = ResultRelease::factory()->freezing()->create(['level_term_id' => $this->closed->id, 'section_id' => Section::where('code', 'igcse')->firstOrFail()->id]);

        $this->assertSame([], $this->seen($parent, $child));
        $row->update(['status' => 'failed']);
        $this->assertSame([], $this->seen($parent, $child), 'a failed freeze shows nothing either');
        $row->update(['status' => 'released', 'released_at' => now()]);
        $this->assertNotSame([], $this->seen($parent, $child));
    }

    public function test_d3_each_child_is_evaluated_alone_only_the_released_section_shows(): void
    {
        $igcse = $this->pupil('igcse');
        $lower = $this->pupil('lower_secondary');
        $parent = $this->parentOf([$igcse, $lower]);
        $this->release('igcse');
        // The lower secondary pupil is frozen but its section is not released.
        app(WriteSnapshotsAction::class)->write($this->closed->id, app(CalculationService::class)->results($this->closed->id, [$lower->id]), null);

        $all = app(ParentResults::class)->forGuardian($parent);

        $this->assertCount(2, $all, 'both children are listed');
        $this->assertSame([$this->physics->id], array_keys($all[$igcse->id]['results'][$this->closed->id]));
        $this->assertSame([], $all[$lower->id]['results']);
    }

    public function test_d4_a_corrected_result_shows_its_latest_version_and_no_history(): void
    {
        $child = $this->pupil(attributes: ['first_name' => 'Zebulon']);
        $parent = $this->parentOf([$child]);
        $this->release();
        app(CorrectResultAction::class)->execute([
            'level_term_id' => $this->closed->id, 'student_id' => $child->id, 'subject_id' => $this->physics->id,
            'reason' => 'The endterm paper was marked twice by mistake.',
            'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 99, 'version' => 1]],
        ], $this->admin);

        $result = $this->seen($parent, $child)[$this->closed->id][$this->physics->id];

        $latest = ResultSnapshot::where('student_id', $child->id)->orderByDesc('snapshot_version')->firstOrFail();
        $this->assertSame(2, $latest->snapshot_version);
        $this->assertSame($latest->payload['final'], $result['final']);
        $this->assertEquals(99, $result['scores']['endterm']);
        foreach (['reason', 'changes', 'version', 'snapshot_version', 'created_by', 'corrected_by', 'history'] as $key) {
            $this->assertArrayNotHasKey($key, $result);
        }
        $this->assertStringNotContainsString('marked twice', json_encode(app(ParentResults::class)->forGuardian($parent)));
    }

    public function test_d5_a_pupil_who_left_is_hidden_and_a_missing_link_returns_nothing(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf([$child]);
        $this->release();
        $this->assertNotSame([], $this->seen($parent, $child));

        $child->update(['status' => 'left', 'left_at' => now()]);

        $this->assertSame([], app(ParentResults::class)->forGuardian($parent));
        $this->assertNull(app(ParentResults::class)->forChild($parent, $child->id));
        // A removed link (the table has no ended links: removal is deletion).
        $child->update(['status' => 'active', 'left_at' => null]);
        DB::table('guardian_student')->where('student_id', $child->id)->delete();
        $this->assertSame([], app(ParentResults::class)->forGuardian($parent));
    }

    public function test_d6_the_fee_hold_hides_a_child_from_parents_only(): void
    {
        [$held, $free] = [$this->pupil(), $this->pupil()];
        $parent = $this->parentOf([$held, $free]);
        $this->release();
        $this->app->bind(ReleaseHold::class, fn () => new class extends ReleaseHold
        {
            public static int $id = 0;

            public function heldStudentIds(int $levelTermId, array $studentIds): array
            {
                return array_values(array_intersect([self::$id], $studentIds));
            }
        });
        $hold = app(ReleaseHold::class);
        $hold::$id = $held->id;

        $this->assertSame([], $this->seen($parent, $held));
        $this->assertNotSame([], $this->seen($parent, $free));
        $this->assertNotSame([], app(CalculationService::class)->frozenResults($this->closed->id, [$held->id]), 'staff still read the held child');
        $this->assertSame(1, ResultSnapshot::where('student_id', $held->id)->count());
    }

    public function test_d7_term_1_imported_snapshots_read_through_the_same_path(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf([$child]);
        // What the importer leaves: a version 1 snapshot with no creator, and a released row with no releaser.
        app(WriteSnapshotsAction::class)->write($this->closed->id, app(CalculationService::class)->results($this->closed->id, [$child->id]), null);
        ResultRelease::factory()->create(['level_term_id' => $this->closed->id, 'section_id' => Section::where('code', 'igcse')->firstOrFail()->id]);

        $result = $this->seen($parent, $child)[$this->closed->id][$this->physics->id];

        $this->assertNull(ResultSnapshot::firstOrFail()->created_by);
        $this->assertSame(ResultSnapshot::firstOrFail()->payload['final'], $result['final']);
    }

    public function test_d8_an_inactive_guardian_user_reads_nothing(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf([$child]);
        $this->release();
        $parent->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        app(ParentResults::class)->forGuardian($parent->fresh());
    }

    public function test_d9_the_numbers_a_parent_sees_equal_the_calculator_when_nothing_was_corrected(): void
    {
        $children = [$this->pupil(), $this->pupil()];
        $parent = $this->parentOf($children);
        $live = app(CalculationService::class)->results($this->closed->id, array_map(fn ($c) => $c->id, $children));
        $this->release();

        foreach ($children as $child) {
            $seen = $this->seen($parent, $child)[$this->closed->id][$this->physics->id];
            $expected = $live[$child->id][$this->physics->id];
            foreach (['final', 'card_value', 'grade', 'descriptor', 'parts'] as $key) {
                $this->assertEquals($expected[$key], $seen[$key], $key);
            }
        }
    }

    public function test_d10_a_parent_with_twelve_children_is_evaluated_per_child_in_a_fixed_number_of_queries(): void
    {
        $one = $this->pupil();
        $parentOne = $this->parentOf([$one]);
        $kids = [];
        foreach (range(1, 12) as $i) {
            $kids[] = $this->pupil($i % 3 === 0 ? 'lower_secondary' : 'igcse'); // a third sit in a section that is never released
        }
        $parentMany = $this->parentOf($kids);
        $this->release('igcse');

        $count = function (User $parent): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(ParentResults::class)->forGuardian($parent);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $queriesOne = $count($parentOne);
        $queriesMany = $count($parentMany);

        $this->assertLessThanOrEqual(4, $queriesOne, 'two for the gate (roles, revokes), two for the data');
        $this->assertSame($queriesOne, $queriesMany, 'twelve children cost the same as one');
        $all = app(ParentResults::class)->forGuardian($parentMany);
        $this->assertCount(12, $all);
        foreach ($kids as $i => $kid) {
            $released = ($i + 1) % 3 !== 0;
            $this->assertSame($released, $all[$kid->id]['results'] !== [], 'child '.($i + 1));
        }
    }

    public function test_d11_reading_writes_no_audit_row_and_the_output_holds_only_numbers_and_the_subject(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf([$child]);
        $this->release();
        $audits = AuditEvent::count();

        $result = $this->seen($parent, $child)[$this->closed->id][$this->physics->id];

        $this->assertSame($audits, AuditEvent::count());
        $this->assertSame(['absent', 'card_value', 'descriptor', 'final', 'grade', 'groups', 'parts', 'result_type', 'scores', 'section_id', 'subject'], collect($result)->keys()->sort()->values()->all());
    }

    public function test_d12_the_staff_policy_asks_once_for_a_list_of_snapshots(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $policy = app(ResultSnapshotPolicy::class);
        $snapshots = collect(range(1, 30))->map(fn () => new ResultSnapshot(['subject_id' => $this->physics->id]));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $sections = $policy->staffSectionIds($head->fresh());
        $visible = $snapshots->filter(fn (ResultSnapshot $s) => in_array($this->physics->section_id, $sections, true))->count();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(30, $visible);
        $this->assertLessThanOrEqual(8, $queries, 'a fixed cost (permission, roles, sections) however long the list is');
        $noMarks = $this->makeUser('head_of_secondary', 'igcse');
        UserPermissionRevoke::create(['user_id' => $noMarks->id, 'permission_id' => Permission::findByName('results.save')->id]);
        $this->assertSame([], $policy->staffSectionIds($noMarks->fresh()), 'the marks permission is needed on top of the role');
        $this->assertTrue($policy->staffSectionIds($this->admin));
        $this->assertSame([], $policy->staffSectionIds($this->parentOf([])));
    }
}
