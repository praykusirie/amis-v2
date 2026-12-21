<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Actions\ClearReportCommentsAction;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

class ReportCommentsTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private SchoolClass $senior;

    private User $teacher;

    private User $seniorTeacher;

    private Student $student;

    private Student $pupil;

    private LevelTerm $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primary = $this->primaryTerm();
        $this->class = $this->classOf('Year 3');
        $this->senior = $this->classOf('Year 10');
        $this->teacher = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($this->teacher, $this->class);
        $this->seniorTeacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->seniorTeacher, $this->senior);
        $this->student = $this->enrolStudent($this->class);
        $this->pupil = $this->enrolStudent($this->senior);
    }

    private function stored(Student $student, ?LevelTerm $term = null): ?ReportComment
    {
        return ReportComment::where(['student_id' => $student->id, 'level_term_id' => ($term ?? $this->primary)->id])->first();
    }

    public function test_the_homeroom_teacher_saves_the_class_comment_and_it_is_stored_with_version_one(): void
    {
        $out = $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);

        $this->assertSame('saved', $out['cells'][0]['status']);
        $row = $this->stored($this->student);
        $this->assertSame(self::NOTE, $row->class_teacher_notes);
        $this->assertSame(1, $row->version);
        $this->assertSame($this->teacher->id, $row->entered_by);
    }

    public function test_a_blank_class_comment_is_refused(): void
    {
        foreach (['', '   '] as $blank) {
            try {
                $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, $blank)]);
                $this->fail('A blank comment was accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('cells.0.class_teacher_notes', $e->errors());
            }
        }
        $this->assertNull($this->stored($this->student));
    }

    public function test_primary_needs_at_least_ten_and_at_most_five_hundred_characters(): void
    {
        $this->expectException(ValidationException::class);
        try {
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, 'Too short')]);
        } finally {
            $this->assertNull($this->stored($this->student));
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, str_repeat('a', 10))]);
            $this->assertNotNull($this->stored($this->student));
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, str_repeat('b', 500), 1)]);
            $this->assertSame(500, mb_strlen($this->stored($this->student)->class_teacher_notes));
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, str_repeat('c', 501), 2)]);
        }
    }

    public function test_secondary_only_needs_text_and_allows_up_to_one_thousand_characters(): void
    {
        $this->saveOverall($this->seniorTeacher, $this->senior, $this->term, [$this->note($this->pupil, 'Good')]);
        $this->assertSame('Good', $this->stored($this->pupil, $this->term)->class_teacher_notes);

        $this->saveOverall($this->seniorTeacher, $this->senior, $this->term, [$this->note($this->pupil, str_repeat('d', 1000), 1)]);
        $this->assertSame(1000, mb_strlen($this->stored($this->pupil, $this->term)->class_teacher_notes));

        $this->expectException(ValidationException::class);
        $this->saveOverall($this->seniorTeacher, $this->senior, $this->term, [$this->note($this->pupil, str_repeat('e', 1001), 2)]);
    }

    public function test_one_bad_cell_saves_nothing(): void
    {
        $other = $this->enrolStudent($this->class);

        try {
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student), $this->note($other, 'short')]);
            $this->fail('A short comment was accepted.');
        } catch (ValidationException) {
            $this->assertSame(0, ReportComment::count());
        }
    }

    public function test_the_same_student_twice_in_one_save_is_refused_and_a_student_has_one_row_per_term(): void
    {
        try {
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student), $this->note($this->student, 'Another longer comment here.')]);
            $this->fail('A duplicate cell was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cells', $e->errors());
        }
        $this->assertSame(0, ReportComment::count());
    }

    public function test_a_stale_version_is_a_conflict_and_the_stored_comment_is_returned_unchanged(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, 'The second version of the text.', 1)]);

        // A page that still holds version 1 sends different text.
        $out = $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, 'A late edit from a stale page.', 1)]);

        $this->assertSame('conflict', $out['cells'][0]['status']);
        $this->assertSame('The second version of the text.', $out['cells'][0]['class_teacher_notes']);
        $this->assertSame('The second version of the text.', $this->stored($this->student)->class_teacher_notes);
        $this->assertSame(2, $this->stored($this->student)->version);
    }

    public function test_the_same_text_again_is_a_resend_and_changes_neither_version_nor_audit(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);
        $audits = AuditEvent::count();

        $out = $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, self::NOTE, 0)]);

        $this->assertSame('saved', $out['cells'][0]['status']);
        $this->assertSame(1, $this->stored($this->student)->version);
        $this->assertSame($audits, AuditEvent::count());
    }

    public function test_a_save_that_changes_the_text_adds_one_to_the_version(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student, 'Rewritten by the same teacher.', 1)]);

        $this->assertSame(2, $this->stored($this->student)->version);
        $this->assertSame('Rewritten by the same teacher.', $this->stored($this->student)->class_teacher_notes);
    }

    public function test_a_student_not_on_the_class_list_is_refused(): void
    {
        $stranger = $this->enrolStudent($this->classOf('Year 4'));

        try {
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($stranger)]);
            $this->fail('A student of another class was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cells', $e->errors());
        }
        $this->assertSame(0, ReportComment::count());
    }

    public function test_after_a_move_the_current_homeroom_teacher_writes_and_the_former_one_is_refused(): void
    {
        $newClass = $this->classOf('Year 3', 'B');
        $newTeacher = $this->makeUser('homeroom_teacher', 'primary');
        $this->makeHomeroom($newTeacher, $newClass);
        Enrollment::where('student_id', $this->student->id)->update(['status' => 'transferred']);
        Enrollment::factory()->create(['student_id' => $this->student->id, 'class_id' => $newClass->id, 'academic_year_id' => $this->year->id, 'status' => 'active']);

        try {
            $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);
            $this->fail('The former homeroom teacher was allowed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cells', $e->errors());
        }
        $this->assertNull($this->stored($this->student));

        $out = $this->saveOverall($newTeacher, $newClass, $this->primary, [$this->note($this->student)]);
        $this->assertSame('saved', $out['cells'][0]['status']);
    }

    public function test_clearing_needs_the_current_version_and_removes_the_comment(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);
        $clear = fn (int $version) => app(ClearReportCommentsAction::class)->execute([
            'level_term_id' => $this->primary->id, 'class_id' => $this->class->id, 'cells' => [['student_id' => $this->student->id, 'version' => $version]],
        ], $this->teacher);

        $this->assertSame('conflict', $clear(0)['cells'][0]['status']);
        $this->assertNotNull($this->stored($this->student));

        $this->assertSame('cleared', $clear(1)['cells'][0]['status']);
        $this->assertNull($this->stored($this->student));
    }

    public function test_a_clear_by_someone_without_access_is_refused(): void
    {
        $this->saveOverall($this->teacher, $this->class, $this->primary, [$this->note($this->student)]);

        $this->expectException(AuthorizationException::class);
        app(ClearReportCommentsAction::class)->execute([
            'level_term_id' => $this->primary->id, 'class_id' => $this->class->id, 'cells' => [['student_id' => $this->student->id, 'version' => 1]],
        ], $this->seniorTeacher);
    }
}
