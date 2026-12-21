<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Support\HomeroomCommentCheck;
use App\Modules\Core\Models\SchoolClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

class HomeroomCommentCheckTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 3');
    }

    public function test_it_lists_the_students_of_the_class_without_a_comment(): void
    {
        $term = $this->primaryTerm();
        $with = $this->enrolStudent($this->class);
        $without = $this->enrolStudent($this->class);
        ReportComment::factory()->create(['student_id' => $with->id, 'level_term_id' => $term->id]);

        $this->assertSame([$without->id], HomeroomCommentCheck::missingForClass($this->class, $term));
        $this->assertTrue(HomeroomCommentCheck::exists($with->id, $term->id));
        $this->assertFalse(HomeroomCommentCheck::exists($without->id, $term->id));
    }

    public function test_a_blank_comment_counts_as_missing_but_a_short_imported_one_counts_as_present(): void
    {
        $term = $this->primaryTerm();
        $blank = $this->enrolStudent($this->class);
        $short = $this->enrolStudent($this->class);
        $empty = $this->enrolStudent($this->class);
        ReportComment::factory()->create(['student_id' => $blank->id, 'level_term_id' => $term->id, 'class_teacher_notes' => "  \n "]);
        ReportComment::factory()->create(['student_id' => $short->id, 'level_term_id' => $term->id, 'class_teacher_notes' => 'Good']);
        ReportComment::factory()->create(['student_id' => $empty->id, 'level_term_id' => $term->id, 'class_teacher_notes' => null]);

        $this->assertEqualsCanonicalizing([$blank->id, $empty->id], HomeroomCommentCheck::missingForClass($this->class, $term));
        $this->assertTrue(HomeroomCommentCheck::exists($short->id, $term->id));
    }

    public function test_a_comment_of_another_term_does_not_count_and_left_students_are_not_listed(): void
    {
        $term = $this->primaryTerm();
        $other = $this->closedTerm('primary');
        $student = $this->enrolStudent($this->class);
        $left = $this->enrolStudent($this->class, 'left');
        ReportComment::factory()->create(['student_id' => $student->id, 'level_term_id' => $other->id]);

        $this->assertSame([$student->id], HomeroomCommentCheck::missingForClass($this->class, $term));
        $this->assertNotContains($left->id, HomeroomCommentCheck::missingForClass($this->class, $term));
    }
}
