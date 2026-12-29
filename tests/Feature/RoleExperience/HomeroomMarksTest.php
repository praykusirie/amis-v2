<?php

namespace Tests\Feature\RoleExperience;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** Owner decision 2026-12-29: a secondary homeroom teacher enters marks only for the subjects assigned to them and sees every subject of their own class read-only. */
class HomeroomMarksTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private SchoolClass $y10b;

    private Subject $physics;

    private Subject $chemistry;

    private User $homeroom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->y10 = $this->classOf('Year 10');
        $this->y10b = $this->classOf('Year 10', 'B');
        $this->physics = $this->makeSubject('Physics');
        $this->chemistry = $this->makeSubject('Chemistry');
        $this->homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->homeroom, $this->y10);
    }

    /** @return array<string, mixed> */
    private function marksPage(User $user, SchoolClass $class, Subject $subject): array
    {
        return $this->actingAs($user)->get("/assessment/marks?class_id={$class->id}&subject_id={$subject->id}")->assertOk()->viewData('page')['props'];
    }

    public function test_a_homeroom_teacher_with_no_subject_of_their_own_sees_every_subject_read_only_and_cannot_save(): void
    {
        $student = $this->enrolStudent($this->y10);

        $props = $this->marksPage($this->homeroom, $this->y10, $this->physics);
        $this->assertSame([$this->y10->id], collect($props['classes'])->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$this->physics->id, $this->chemistry->id], collect($props['classes'][0]['subjects'])->pluck('id')->intersect([$this->physics->id, $this->chemistry->id])->all());
        $this->assertFalse($props['grid']['editable']);
        $this->assertSame('You can view these marks but not change them.', $props['grid']['message']);

        $this->postMarks($this->homeroom, $this->y10, $this->physics, [$this->cellFor($student, 'cl1', 70)])->assertForbidden();
        $this->assertSame(0, NumericScore::count());
    }

    public function test_the_overview_ends_at_their_own_class(): void
    {
        $this->actingAs($this->homeroom)->get("/assessment/marks?class_id={$this->y10b->id}&subject_id={$this->physics->id}")->assertForbidden();
    }

    public function test_an_assigned_subject_is_editable_and_the_others_stay_read_only(): void
    {
        $student = $this->enrolStudent($this->y10);
        $this->assignTeacher($this->homeroom, $this->y10, $this->physics);

        $this->assertTrue($this->marksPage($this->homeroom, $this->y10, $this->physics)['grid']['editable']);
        $this->assertFalse($this->marksPage($this->homeroom, $this->y10, $this->chemistry)['grid']['editable']);

        $this->postMarks($this->homeroom, $this->y10, $this->physics, [$this->cellFor($student, 'cl1', 70)])->assertOk();
        $this->postMarks($this->homeroom, $this->y10, $this->chemistry, [$this->cellFor($student, 'cl1', 70)])->assertForbidden();
        $this->assertSame(1, NumericScore::count());
    }

    public function test_the_marks_menu_stays_for_a_homeroom_teacher_with_no_subject_so_the_overview_can_be_opened(): void
    {
        $denied = $this->actingAs($this->homeroom)->get('/dashboard')->viewData('page')['props']['navigation']['denied'];

        $this->assertNotContains('assessment.marks.index', $denied);
        $this->assertContains('assessment.subject-comments.index', $denied);
        $this->assertNotContains('assessment.class-comments.index', $denied);
    }

    public function test_an_assistant_does_not_get_the_overview(): void
    {
        $assistant = $this->makeUser('assistant_teacher', 'igcse');
        $this->makeHomeroom($assistant, $this->y10, 'assistant');

        $this->actingAs($assistant)->get("/assessment/marks?class_id={$this->y10->id}&subject_id={$this->physics->id}")->assertForbidden();
    }
}
