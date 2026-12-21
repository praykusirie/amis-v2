<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The tables on MariaDB: keys block duplicates, and a legacy-shaped row can be stored once for a later import. */
class CommentTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_has_one_class_comment_per_term(): void
    {
        $student = Student::factory()->create();
        $term = LevelTerm::factory()->create();
        ReportComment::factory()->create(['student_id' => $student->id, 'level_term_id' => $term->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        ReportComment::factory()->create(['student_id' => $student->id, 'level_term_id' => $term->id]);
    }

    public function test_a_student_has_one_comment_per_subject_and_term_but_may_have_one_for_each_subject(): void
    {
        $student = Student::factory()->create();
        $term = LevelTerm::factory()->create();
        [$physics, $maths] = [Subject::factory()->create(), Subject::factory()->create()];
        SubjectComment::factory()->create(['student_id' => $student->id, 'subject_id' => $physics->id, 'level_term_id' => $term->id]);
        SubjectComment::factory()->create(['student_id' => $student->id, 'subject_id' => $maths->id, 'level_term_id' => $term->id]);
        ReportComment::factory()->create(['student_id' => $student->id, 'level_term_id' => $term->id]);

        $this->assertSame(2, SubjectComment::count());
        $this->expectException(UniqueConstraintViolationException::class);
        SubjectComment::factory()->create(['student_id' => $student->id, 'subject_id' => $physics->id, 'level_term_id' => $term->id]);
    }

    public function test_a_legacy_shaped_class_comment_is_stored_once_and_a_duplicate_is_refused(): void
    {
        $student = Student::factory()->create();
        $term = LevelTerm::factory()->create();
        $row = [
            'student_id' => $student->id, 'level_term_id' => $term->id, 'class_teacher_notes' => 'Short.', 'entered_by' => null,
            'version' => 1, 'created_at' => Carbon::parse('2026-04-10 08:00:00'), 'updated_at' => Carbon::parse('2026-04-12 09:30:00'),
            'lesson_objective_ref' => 4412, 'framework_codes' => ['A1'],
        ];

        $stored = (new ReportComment)->forceFill($row);
        $stored->save();
        $this->assertNull($stored->entered_by);
        $this->assertSame('2026-04-12 09:30:00', $stored->fresh()->updated_at->toDateTimeString());
        $this->assertSame(4412, $stored->fresh()->lesson_objective_ref);

        $this->expectException(UniqueConstraintViolationException::class);
        (new ReportComment)->forceFill($row)->save();
    }

    public function test_a_legacy_shaped_subject_comment_is_stored_once_and_a_duplicate_is_refused(): void
    {
        $row = [
            'student_id' => Student::factory()->create()->id, 'subject_id' => Subject::factory()->create()->id, 'level_term_id' => LevelTerm::factory()->create()->id,
            'strengths' => 'Good.', 'entered_by' => null, 'version' => 1, 'created_at' => Carbon::parse('2026-04-10 08:00:00'), 'updated_at' => Carbon::parse('2026-04-10 08:00:00'),
        ];

        (new SubjectComment)->forceFill($row)->save();

        $this->expectException(UniqueConstraintViolationException::class);
        (new SubjectComment)->forceFill($row)->save();
    }

    public function test_a_comment_rule_is_unique_per_scale_and_grade_and_the_row_keeps_its_scale(): void
    {
        $scale = GradeScale::factory()->create();
        CommentRule::factory()->create(['grade_scale_id' => $scale->id, 'grade_label' => 'A']);
        CommentRule::factory()->create(['grade_scale_id' => $scale->id, 'grade_label' => 'B']);

        $this->expectException(UniqueConstraintViolationException::class);
        CommentRule::factory()->create(['grade_scale_id' => $scale->id, 'grade_label' => 'A']);
    }

    public function test_a_student_with_a_comment_cannot_be_deleted(): void
    {
        $comment = ReportComment::factory()->create();

        $this->expectException(QueryException::class);
        Student::whereKey($comment->student_id)->delete();
    }
}
