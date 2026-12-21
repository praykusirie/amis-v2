<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\ClearSubjectCommentsAction;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

class SubjectCommentsTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private Subject $physics;

    private User $teacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->class, $this->physics);
        $this->student = $this->enrolStudent($this->class);
    }

    private function stored(?Student $student = null): ?SubjectComment
    {
        return SubjectComment::where(['student_id' => ($student ?? $this->student)->id, 'subject_id' => $this->physics->id, 'level_term_id' => $this->term->id])->first();
    }

    public function test_the_assigned_teacher_saves_a_subject_comment(): void
    {
        $out = $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student, 'Careful lab work.', 0, ['areas_for_improvement' => 'Check units.', 'framework_codes' => ['PH1', 'PH2']])]);

        $this->assertSame('saved', $out['cells'][0]['status']);
        $row = $this->stored();
        $this->assertSame('Careful lab work.', $row->strengths);
        $this->assertSame('Check units.', $row->areas_for_improvement);
        $this->assertSame(['PH1', 'PH2'], $row->framework_codes);
        $this->assertSame(1, $row->version);
    }

    public function test_a_comment_with_no_text_is_rejected_not_saved(): void
    {
        $out = $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [['student_id' => $this->student->id, 'version' => 0]]);

        $this->assertSame('rejected', $out['cells'][0]['status']);
        $this->assertNull($this->stored());
    }

    public function test_an_unassigned_teacher_is_refused(): void
    {
        $other = $this->makeUser('subject_teacher', 'igcse');

        $this->expectException(AuthorizationException::class);
        $this->saveSubject($other, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student)]);
    }

    public function test_primary_classes_are_refused_with_a_clear_message(): void
    {
        $primary = $this->classOf('Year 3');
        $music = $this->makeSubject('Music', 'primary');
        $leader = $this->makeUser('head_of_primary', 'primary');
        $pupil = $this->enrolStudent($primary);

        try {
            $this->saveSubject($leader, $primary, $music, $this->primaryTerm(), [$this->subjectNote($pupil)]);
            $this->fail('A primary subject comment was accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('not used in primary', $e->errors()['class_id'][0]);
        }
        $this->assertSame(0, SubjectComment::count());
    }

    public function test_a_subject_of_another_section_is_refused(): void
    {
        $maths = $this->makeSubject('Mathematics', 'primary');
        $admin = $this->makeUser('admin');

        $this->expectException(ValidationException::class);
        $this->saveSubject($admin, $this->class, $maths, $this->term, [$this->subjectNote($this->student)]);
    }

    public function test_an_optional_subject_only_takes_students_who_study_it(): void
    {
        $optional = $this->makeSubject('Art', 'igcse', true);
        $this->assignTeacher($this->teacher, $this->class, $optional);

        $this->expectException(ValidationException::class);
        $this->saveSubject($this->teacher, $this->class, $optional, $this->term, [$this->subjectNote($this->student)]);
    }

    public function test_a_stale_version_is_a_conflict_and_the_stored_comment_survives(): void
    {
        $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student)]);
        $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student, 'Second version.', 1)]);

        $out = $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student, 'Late edit.', 1)]);

        $this->assertSame('conflict', $out['cells'][0]['status']);
        $this->assertSame('Second version.', $this->stored()->strengths);
    }

    public function test_text_over_the_field_limit_and_too_many_codes_are_refused(): void
    {
        foreach ([['areas_for_improvement' => str_repeat('a', 501)], ['framework_codes' => array_fill(0, 21, 'X')], ['framework_codes' => [str_repeat('c', 31)]]] as $bad) {
            try {
                $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student, 'Fine.', 0, $bad)]);
                $this->fail('An over-limit field was accepted.');
            } catch (ValidationException) {
                $this->assertNull($this->stored());
            }
        }
    }

    public function test_clearing_needs_the_current_version(): void
    {
        $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student)]);
        $clear = fn (int $v) => app(ClearSubjectCommentsAction::class)->execute([
            'level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'subject_id' => $this->physics->id,
            'cells' => [['student_id' => $this->student->id, 'version' => $v]],
        ], $this->teacher);

        $this->assertSame('conflict', $clear(5)['cells'][0]['status']);
        $this->assertNotNull($this->stored());
        $this->assertSame('cleared', $clear(1)['cells'][0]['status']);
        $this->assertNull($this->stored());
    }

    public function test_a_clear_by_an_unassigned_teacher_is_refused(): void
    {
        $this->saveSubject($this->teacher, $this->class, $this->physics, $this->term, [$this->subjectNote($this->student)]);

        $this->expectException(AuthorizationException::class);
        app(ClearSubjectCommentsAction::class)->execute([
            'level_term_id' => $this->term->id, 'class_id' => $this->class->id, 'subject_id' => $this->physics->id,
            'cells' => [['student_id' => $this->student->id, 'version' => 1]],
        ], $this->makeUser('subject_teacher', 'igcse'));
    }
}
