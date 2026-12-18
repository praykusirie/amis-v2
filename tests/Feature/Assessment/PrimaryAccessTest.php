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

class PrimaryAccessTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y3;

    private SchoolClass $y3b;

    private SchoolClass $y10;

    private Subject $maths;

    private Subject $science;

    private Subject $physics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        [$this->y3, $this->y3b, $this->y10] = [$this->classOf('Year 3'), $this->classOf('Year 3', 'B'), $this->classOf('Year 10')];
        $this->maths = $this->makeSubject('Mathematics', 'primary');
        $this->science = $this->makeSubject('Science', 'primary');
        $this->physics = $this->makeSubject('Physics');
    }

    private function can(User $user, string $ability, SchoolClass $class, ?Subject $subject = null): bool
    {
        $args = $ability === 'markAbsence'
            ? [NumericScore::class, $class, $this->year->id]
            : [NumericScore::class, $class, $subject ?? $this->maths, $this->year->id];

        return Gate::forUser($user)->allows($ability, $args);
    }

    public function test_the_leaders_work_in_every_primary_class_and_subject_but_not_in_secondary(): void
    {
        foreach (['super_admin', 'admin'] as $role) {
            $user = $this->makeUser($role);
            $this->assertTrue($this->can($user, 'enterMarks', $this->y3b, $this->science), $role);
            $this->assertTrue($this->can($user, 'markAbsence', $this->y3), $role);
        }
        $head = $this->makeUser('head_of_primary', 'primary');
        foreach (['enterMarks', 'viewMarks'] as $ability) {
            $this->assertTrue($this->can($head, $ability, $this->y3b, $this->science));
            $this->assertFalse($this->can($head, $ability, $this->y10, $this->physics));
        }
        $this->assertTrue($this->can($head, 'markAbsence', $this->y3));
    }

    public function test_secondary_leaders_have_no_primary_access(): void
    {
        foreach ([$this->makeUser('head_of_secondary', 'igcse'), $this->makeUser('deputy_lower_secondary', 'lower_secondary'), $this->makeUser('deputy_upper_secondary', 'igcse')] as $user) {
            foreach (['enterMarks', 'viewMarks'] as $ability) {
                $this->assertFalse($this->can($user, $ability, $this->y3), $ability);
            }
            $this->assertFalse($this->can($user, 'markAbsence', $this->y3));
        }
    }

    public function test_a_deputy_with_the_all_classes_grant_still_has_no_primary_access(): void
    {
        $deputy = $this->makeUser('deputy_lower_secondary', 'lower_secondary');
        $deputy->givePermissionTo('deputy.all_classes');

        $this->assertFalse($this->can($deputy->fresh(), 'enterMarks', $this->y3));
    }

    public function test_a_teacher_has_only_the_assigned_class_and_subject_and_the_same_to_view(): void
    {
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $this->y3, $this->maths);

        foreach (['enterMarks', 'viewMarks'] as $ability) {
            $this->assertTrue($this->can($teacher, $ability, $this->y3, $this->maths));
            $this->assertFalse($this->can($teacher, $ability, $this->y3, $this->science));
            $this->assertFalse($this->can($teacher, $ability, $this->y3b, $this->maths));
        }
        $this->assertFalse($this->can($teacher, 'markAbsence', $this->y3));
    }

    public function test_a_homeroom_teacher_gets_no_extra_subjects_but_may_mark_absence_for_their_class_only(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($teacher, $this->y3);

        $this->assertFalse($this->can($teacher, 'enterMarks', $this->y3, $this->maths));
        $this->assertFalse($this->can($teacher, 'viewMarks', $this->y3, $this->maths));
        $this->assertTrue($this->can($teacher, 'markAbsence', $this->y3));
        $this->assertFalse($this->can($teacher, 'markAbsence', $this->y3b));
    }

    public function test_an_assistant_may_mark_absence_for_their_class(): void
    {
        $assistant = $this->makeUser('assistant_teacher', 'primary');
        $this->makeHomeroom($assistant, $this->y3, 'assistant');

        $this->assertTrue($this->can($assistant, 'markAbsence', $this->y3));
        $this->assertFalse($this->can($assistant, 'enterMarks', $this->y3, $this->maths));
    }

    public function test_an_assignment_from_another_year_and_a_missing_permission_give_nothing(): void
    {
        $last = AcademicYear::factory()->create(['is_current' => false]);
        $former = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($former, $this->y3, $this->maths, $last);
        $nobody = User::factory()->create();
        $this->assignTeacher($nobody, $this->y3, $this->maths);
        $this->makeHomeroom($nobody, $this->y3);

        $this->assertFalse($this->can($former, 'enterMarks', $this->y3));
        $this->assertFalse($this->can($nobody, 'enterMarks', $this->y3));
        $this->assertFalse($this->can($nobody, 'markAbsence', $this->y3));
    }

    public function test_a_deactivated_leader_is_refused(): void
    {
        $head = $this->makeUser('head_of_primary', 'primary');
        $head->update(['is_active' => false]);

        $this->assertFalse($this->can($head->fresh(), 'enterMarks', $this->y3));
        $this->assertFalse($this->can($head->fresh(), 'markAbsence', $this->y3));
    }
}
