<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Support\MarksWorld;
use Tests\TestCase;

class MarkAccessTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y8;

    private SchoolClass $y10;

    private SchoolClass $y10b;

    private SchoolClass $y12;

    private Subject $maths8;

    private Subject $physics;

    private Subject $chemistry;

    private Subject $chem12;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        [$this->y8, $this->y10, $this->y10b, $this->y12] = [$this->classOf('Year 8'), $this->classOf('Year 10'), $this->classOf('Year 10', 'B'), $this->classOf('Year 12', null)];
        $this->maths8 = $this->makeSubject('Maths 8', 'lower_secondary');
        $this->physics = $this->makeSubject('Physics');
        $this->chemistry = $this->makeSubject('Chemistry');
        $this->chem12 = $this->makeSubject('Chemistry A', 'a_level');
    }

    /** @return array{enter: array<string, bool>, view: array<string, bool>} */
    private function access(User $user): array
    {
        $pairs = ['y8' => [$this->y8, $this->maths8], 'y10' => [$this->y10, $this->physics], 'y12' => [$this->y12, $this->chem12]];
        $out = ['enter' => [], 'view' => []];
        foreach ($pairs as $name => [$class, $subject]) {
            foreach (['enter' => 'enterMarks', 'view' => 'viewMarks'] as $kind => $ability) {
                $out[$kind][$name] = Gate::forUser($user)->allows($ability, [NumericScore::class, $class, $subject, $this->year->id]);
            }
        }

        return $out;
    }

    private function assertAccess(User $user, array $enter, array $view = []): void
    {
        $got = $this->access($user);
        $this->assertSame($enter, $got['enter'], 'enter');
        $this->assertSame($view ?: $enter, $got['view'], 'view');
    }

    private const NONE = ['y8' => false, 'y10' => false, 'y12' => false];

    private const ALL = ['y8' => true, 'y10' => true, 'y12' => true];

    public function test_admins_and_the_secondary_head_work_in_every_secondary_class(): void
    {
        foreach (['super_admin', 'admin', 'head_of_secondary'] as $role) {
            $this->assertAccess($this->makeUser($role), self::ALL);
        }
    }

    public function test_the_primary_head_has_no_secondary_access(): void
    {
        $this->assertAccess($this->makeUser('head_of_primary', 'primary'), self::NONE);
    }

    public function test_a_deputy_enters_only_in_their_own_year_band_but_views_all_of_secondary(): void
    {
        $this->assertAccess($this->makeUser('deputy_lower_secondary', 'lower_secondary'), ['y8' => true, 'y10' => false, 'y12' => false], self::ALL);
        $this->assertAccess($this->makeUser('deputy_upper_secondary', 'igcse', 'a_level'), ['y8' => false, 'y10' => true, 'y12' => true], self::ALL);
    }

    public function test_a_deputy_enters_everywhere_only_when_all_classes_was_granted(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $this->assertFalse($deputy->can('deputy.all_classes'));

        $deputy->givePermissionTo('deputy.all_classes');

        $this->assertAccess($deputy->fresh(), self::ALL);
    }

    public function test_a_deputy_also_enters_where_they_are_assigned_to_teach(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $this->assignTeacher($deputy, $this->y10, $this->physics);

        $this->assertAccess($deputy, ['y8' => true, 'y10' => true, 'y12' => false], self::ALL);
        $this->assertFalse(Gate::forUser($deputy)->allows('enterMarks', [NumericScore::class, $this->y10, $this->chemistry, $this->year->id]));
    }

    public function test_a_homeroom_teacher_views_every_subject_of_their_own_class_but_enters_only_the_assigned_ones(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $this->y10);

        // Owner decision 2026-12-29: no subject of their own means a read-only overview of the class.
        $this->assertAccess($teacher, self::NONE, ['y8' => false, 'y10' => true, 'y12' => false]);
        foreach ([$this->physics, $this->chemistry] as $subject) {
            $this->assertFalse(Gate::forUser($teacher)->allows('enterMarks', [NumericScore::class, $this->y10, $subject, $this->year->id]));
            $this->assertTrue(Gate::forUser($teacher)->allows('viewMarks', [NumericScore::class, $this->y10, $subject, $this->year->id]));
        }

        $this->assignTeacher($teacher, $this->y10, $this->physics);
        $this->assertTrue(Gate::forUser($teacher)->allows('enterMarks', [NumericScore::class, $this->y10, $this->physics, $this->year->id]));
        $this->assertFalse(Gate::forUser($teacher)->allows('enterMarks', [NumericScore::class, $this->y10, $this->chemistry, $this->year->id]));
        $this->assertTrue(Gate::forUser($teacher)->allows('viewMarks', [NumericScore::class, $this->y10, $this->chemistry, $this->year->id]));
        $this->assertFalse(Gate::forUser($teacher)->allows('viewMarks', [NumericScore::class, $this->y10b, $this->physics, $this->year->id]));
    }

    public function test_an_assistant_has_only_the_pairs_they_are_assigned(): void
    {
        $assistant = $this->makeUser('assistant_teacher', 'igcse');
        $this->makeHomeroom($assistant, $this->y10, 'assistant');
        $this->assertAccess($assistant, self::NONE);

        $this->assignTeacher($assistant, $this->y10, $this->physics);
        $this->assertAccess($assistant, ['y8' => false, 'y10' => true, 'y12' => false]);
        $this->assertFalse(Gate::forUser($assistant)->allows('enterMarks', [NumericScore::class, $this->y10, $this->chemistry, $this->year->id]));
    }

    public function test_a_subject_teacher_has_only_the_assigned_class_and_subject(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics);

        $this->assertAccess($teacher, ['y8' => false, 'y10' => true, 'y12' => false]);
        $other = fn (SchoolClass $c, Subject $s) => Gate::forUser($teacher)->allows('enterMarks', [NumericScore::class, $c, $s, $this->year->id]);
        $this->assertFalse($other($this->y10b, $this->physics));
        $this->assertFalse($other($this->y10, $this->chemistry));
    }

    public function test_an_assignment_from_another_year_gives_nothing(): void
    {
        $last = AcademicYear::factory()->create(['is_current' => false]);
        $teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($teacher, $this->y10, $this->physics, $last);

        $this->assertAccess($teacher, self::NONE);
    }

    public function test_the_save_permission_is_needed_whatever_the_assignment(): void
    {
        $nobody = User::factory()->create();
        $this->assignTeacher($nobody, $this->y10, $this->physics);

        $this->assertAccess($nobody, self::NONE);
    }

    public function test_a_deactivated_account_is_refused_everywhere(): void
    {
        $admin = $this->makeUser('admin');
        $admin->update(['is_active' => false]);

        $this->assertAccess($admin->fresh(), self::NONE);
    }
}
