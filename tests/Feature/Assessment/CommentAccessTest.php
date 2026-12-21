<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** The access matrix for comments: who may write the class comment and a subject comment, per role. */
class CommentAccessTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $year3;

    private SchoolClass $year4;

    private SchoolClass $year8;

    private SchoolClass $year10;

    private SchoolClass $year10b;

    private Subject $physics;

    private LevelTerm $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primary = $this->primaryTerm();
        [$this->year3, $this->year4, $this->year8, $this->year10, $this->year10b] = [
            $this->classOf('Year 3'), $this->classOf('Year 4'), $this->classOf('Year 8'), $this->classOf('Year 10'), $this->classOf('Year 10', 'B'),
        ];
        $this->physics = $this->makeSubject('Physics', 'igcse');
    }

    private function overall(User $user, SchoolClass $class): bool
    {
        $term = in_array($class->id, [$this->year3->id, $this->year4->id], true) ? $this->primary : $this->term;
        try {
            $this->saveOverall($user, $class, $term, [$this->note($this->enrolStudent($class))]);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    private function subject(User $user): bool
    {
        try {
            $this->saveSubject($user, $this->year10, $this->physics, $this->term, [$this->subjectNote($this->enrolStudent($this->year10))]);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** @return array<string, User> */
    private function staff(): array
    {
        $users = [
            'super_admin' => $this->makeUser('super_admin'), 'admin' => $this->makeUser('admin'),
            'head_of_primary' => $this->makeUser('head_of_primary', 'primary'),
            'head_of_secondary' => $this->makeUser('head_of_secondary', 'lower_secondary', 'igcse', 'a_level'),
            'deputy_lower' => $this->makeUser('deputy_lower_secondary', 'lower_secondary'),
            'deputy_upper' => $this->makeUser('deputy_upper_secondary', 'igcse', 'a_level'),
            'homeroom_primary' => $this->makeUser('homeroom_teacher', 'primary'),
            'assistant_primary' => $this->makeUser('assistant_teacher', 'primary'),
            'homeroom_secondary' => $this->makeUser('homeroom_teacher', 'igcse'),
            'assistant_secondary' => $this->makeUser('assistant_teacher', 'igcse'),
            'teacher_physics' => $this->makeUser('subject_teacher', 'igcse'),
            'teacher_other' => $this->makeUser('subject_teacher', 'igcse'),
            'parent' => $this->makeUser('parent'), 'receptionist' => $this->makeUser('admission_officer'),
            'accountant' => $this->makeUser('accountant'), 'exam_reviewer' => $this->makeUser('exam_reviewer'),
            'print_coordinator' => $this->makeUser('print_coordinator'),
        ];
        $this->makeHomeroom($users['homeroom_primary'], $this->year3);
        $this->makeHomeroom($users['assistant_primary'], $this->year3, 'assistant');
        $this->makeHomeroom($users['homeroom_secondary'], $this->year10);
        $this->makeHomeroom($users['assistant_secondary'], $this->year10, 'assistant');
        $this->assignTeacher($users['teacher_physics'], $this->year10, $this->physics);

        return $users;
    }

    public function test_class_comment_in_a_primary_class(): void
    {
        $u = $this->staff();
        $allowed = ['super_admin', 'admin', 'head_of_primary', 'homeroom_primary', 'assistant_primary'];

        foreach ($u as $name => $user) {
            $this->assertSame(in_array($name, $allowed, true), $this->overall($user, $this->year3), "$name in Year 3");
        }
        // The homeroom of Year 3 is not the homeroom of Year 4.
        $this->assertFalse($this->overall($u['homeroom_primary'], $this->year4));
        $this->assertFalse($this->overall($u['assistant_primary'], $this->year4));
    }

    public function test_class_comment_in_a_secondary_class(): void
    {
        $u = $this->staff();
        $allowed = ['super_admin', 'admin', 'head_of_secondary', 'deputy_upper', 'homeroom_secondary', 'assistant_secondary'];

        foreach ($u as $name => $user) {
            $this->assertSame(in_array($name, $allowed, true), $this->overall($user, $this->year10), "$name in Year 10");
        }
        $this->assertFalse($this->overall($u['homeroom_secondary'], $this->year10b), 'the homeroom of another class');
    }

    public function test_a_deputy_writes_the_class_comment_only_in_their_year_band(): void
    {
        $u = $this->staff();

        $this->assertTrue($this->overall($u['deputy_lower'], $this->year8));
        $this->assertFalse($this->overall($u['deputy_lower'], $this->year10));
        $this->assertTrue($this->overall($u['deputy_upper'], $this->year10));
        $this->assertFalse($this->overall($u['deputy_upper'], $this->year8));
    }

    public function test_subject_comment_follows_who_may_enter_that_subjects_marks(): void
    {
        $u = $this->staff();
        $allowed = ['super_admin', 'admin', 'head_of_secondary', 'deputy_upper', 'homeroom_secondary', 'teacher_physics'];

        foreach ($u as $name => $user) {
            $this->assertSame(in_array($name, $allowed, true), $this->subject($user), "$name, Physics in Year 10");
        }
    }

    public function test_a_deactivated_user_is_refused(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($teacher, $this->year3);
        $teacher->forceFill(['is_active' => false])->save();

        $this->assertFalse($this->overall($teacher, $this->year3));
        $this->assertSame(0, ReportComment::count());
    }

    public function test_a_user_deactivated_after_the_request_began_is_refused_inside_the_transaction(): void
    {
        $teacher = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($teacher, $this->year3);
        $held = User::findOrFail($teacher->id); // the copy the policy will read: still active
        User::whereKey($teacher->id)->update(['is_active' => false]);

        $this->assertFalse($this->overall($held, $this->year3));
        $this->assertSame(0, ReportComment::count());
    }
}
