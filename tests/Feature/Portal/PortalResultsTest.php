<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\ReleaseHold;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Identity\Models\Guardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 7a-2: the results tab reads only through ParentResults, shows subject, mark and grade, and hides what the school has not released. */
class PortalResultsTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const KEYS = ['cl1', 'cl2', 'cl3', 'midterm', 'endterm'];

    private User $admin;

    private LevelTerm $closed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->closed = $this->pastTerm();
        $this->admin = $this->makeUser('admin');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        app(ResolveTermScheme::class)->createForTerm($this->closed, 'test');
    }

    private Subject $physics;

    private function pupil(): Student
    {
        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $this->classOf('Year 10')->id, 'academic_year_id' => $this->year->id, 'status' => 'active']);
        foreach (self::KEYS as $k => $key) {
            NumericScore::factory()->create(['student_id' => $student->id, 'subject_id' => $this->physics->id, 'level_term_id' => $this->closed->id,
                'scheme_component_id' => $this->componentId($key), 'value' => 50 + $k * 5, 'status' => 'entered']);
        }

        return $student;
    }

    private function parentOf(Student $child): User
    {
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);

        return $user;
    }

    private function release(): void
    {
        app(ReleaseSectionResultsAction::class)->execute($this->closed, Section::where('code', 'igcse')->firstOrFail(), $this->admin);
    }

    public function test_results_wait_for_the_release_and_then_show_subject_mark_and_grade_only(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf($child);

        $this->actingAs($parent)->get(route('portal.child.results', $child->id))->assertOk()->assertInertia(fn ($p) => $p->component('portal/results')->where('terms', []));

        $this->release();
        $terms = $this->actingAs($parent)->get(route('portal.child.results', $child->id))->assertOk()->viewData('page')['props']['terms'];

        $this->assertCount(1, $terms);
        $row = $terms[0]['rows'][0];
        $this->assertSame(['grade', 'mark', 'subject'], collect($row)->keys()->sort()->values()->all());
        $this->assertSame('Physics', $row['subject']);
        $this->assertSame(['id', 'label', 'rows'], array_keys($terms[0]));
    }

    public function test_another_familys_results_and_a_held_childs_results_are_not_shown(): void
    {
        [$mine, $other] = [$this->pupil(), $this->pupil()];
        $parent = $this->parentOf($mine);
        $this->release();

        $this->actingAs($parent)->get(route('portal.child.results', $other->id))->assertNotFound();

        $heldId = $mine->id;
        $this->app->bind(ReleaseHold::class, fn () => new class($heldId) extends ReleaseHold
        {
            public function __construct(private int $heldId) {}

            public function heldStudentIds(int $levelTermId, array $studentIds): array
            {
                return array_values(array_intersect([$this->heldId], $studentIds));
            }
        });

        $this->actingAs($parent)->get(route('portal.child.results', $mine->id))->assertOk()->assertInertia(fn ($p) => $p->where('terms', []));
    }
}
