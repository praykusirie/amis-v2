<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** The class (homeroom) and subject comment pages and their save routes. */
class CommentScreensTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $year3;

    private SchoolClass $year10;

    private Subject $physics;

    private User $homeroom;

    private User $subjectTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->primaryTerm();
        $this->year3 = $this->classOf('Year 3');
        $this->year10 = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->homeroom, $this->year10);
        $this->subjectTeacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->subjectTeacher, $this->year10, $this->physics);
    }

    /** @return array<string, mixed> */
    private function props(TestResponse $response): array
    {
        return $response->assertOk()->viewData('page')['props'];
    }

    /** @param  list<array<string, mixed>>  $cells */
    private function postClass(User $user, SchoolClass $class, array $cells, $term = null): TestResponse
    {
        return $this->actingAs($user)->postJson('/assessment/comments/class', ['level_term_id' => ($term ?? $this->term)->id, 'class_id' => $class->id, 'cells' => $cells]);
    }

    /** @param  list<array<string, mixed>>  $cells */
    private function postSubject(User $user, SchoolClass $class, Subject $subject, array $cells): TestResponse
    {
        return $this->actingAs($user)->postJson('/assessment/comments/subject', ['level_term_id' => $this->term->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'cells' => $cells]);
    }

    public function test_a_homeroom_teacher_sees_only_their_class_with_stored_comments_and_secondary_limits(): void
    {
        $student = $this->enrolStudent($this->year10);
        $this->enrolStudent($this->year10, 'left');
        $this->postClass($this->homeroom, $this->year10, [$this->note($student, 'Good term.', 0, ['strengths' => 'Reads widely.'])])->assertOk();

        $props = $this->props($this->actingAs($this->homeroom)->get("/assessment/comments/class?class_id={$this->year10->id}"));

        $this->assertSame(['Year 10 A'], array_column($props['classes'], 'name'));
        $this->assertSame($this->term->id, $props['term']['id']);
        $this->assertSame(['ready', true, 'secondary', 1, 1000], [$props['grid']['state'], $props['grid']['editable'], $props['grid']['level'], $props['grid']['limits']['notes_min'], $props['grid']['limits']['notes_max']]);
        $this->assertCount(1, $props['grid']['students']);
        $cell = $props['grid']['students'][0]['cell'];
        $this->assertSame(['Good term.', 'Reads widely.', 1], [$cell['class_teacher_notes'], $cell['strengths'], $cell['version']]);
    }

    public function test_primary_limits_are_ten_to_five_hundred(): void
    {
        $this->enrolStudent($this->year3);
        $head = $this->makeUser('head_of_primary', 'primary');

        $props = $this->props($this->actingAs($head)->get("/assessment/comments/class?class_id={$this->year3->id}"));

        $this->assertSame(['primary', 10, 500], [$props['grid']['level'], $props['grid']['limits']['notes_min'], $props['grid']['limits']['notes_max']]);
        $this->assertNotContains('Year 10 A', array_column($props['classes'], 'name'), 'a primary head is offered no secondary class');
    }

    public function test_a_subject_teacher_with_no_homeroom_has_no_class_to_comment_on(): void
    {
        $props = $this->props($this->actingAs($this->subjectTeacher)->get('/assessment/comments/class'));

        $this->assertSame([], $props['classes']);
        $this->assertNotNull($props['note']);
    }

    public function test_a_class_the_user_may_not_write_for_opens_as_an_empty_choice_not_as_data(): void
    {
        $student = $this->enrolStudent($this->year10);
        $this->postClass($this->homeroom, $this->year10, [$this->note($student)])->assertOk();

        $props = $this->props($this->actingAs($this->subjectTeacher)->get("/assessment/comments/class?class_id={$this->year10->id}"));

        $this->assertSame(['no_selection', []], [$props['grid']['state'], $props['grid']['students']]);
    }

    public function test_a_released_section_shows_the_comments_read_only(): void
    {
        $this->enrolStudent($this->year10);
        ResultRelease::factory()->create(['level_term_id' => $this->term->id, 'section_id' => Section::where('code', 'igcse')->value('id'), 'status' => 'released']);

        $grid = $this->props($this->actingAs($this->homeroom)->get("/assessment/comments/class?class_id={$this->year10->id}"))['grid'];

        $this->assertFalse($grid['editable']);
        $this->assertStringContainsString('released', $grid['message']);
    }

    public function test_a_closed_term_shows_the_comments_read_only(): void
    {
        $this->enrolStudent($this->year10);
        $this->term->update(['status' => 'closed']);

        $this->assertFalse($this->props($this->actingAs($this->homeroom)->get("/assessment/comments/class?class_id={$this->year10->id}"))['grid']['editable']);
    }

    public function test_r3_a_stale_version_is_a_conflict_and_the_first_save_stands(): void
    {
        $student = $this->enrolStudent($this->year10);
        $this->postClass($this->homeroom, $this->year10, [$this->note($student, 'First text.', 0)])->assertOk();

        $out = $this->postClass($this->homeroom, $this->year10, [$this->note($student, 'Second text.', 0)])->assertOk()->json('cells.0');

        $this->assertSame(['conflict', 1, 'First text.'], [$out['status'], $out['version'], $out['class_teacher_notes']]);
        $this->assertSame('First text.', ReportComment::firstOrFail()->class_teacher_notes);
    }

    public function test_the_save_is_all_or_nothing_when_one_text_is_out_of_limits(): void
    {
        $a = $this->enrolStudent($this->year3);
        $b = $this->enrolStudent($this->year3);
        $head = $this->makeUser('head_of_primary', 'primary');

        $this->postClass($head, $this->year3, [$this->note($a, 'Long enough text.'), $this->note($b, 'Too short')], $this->primaryTerm())->assertUnprocessable();

        $this->assertSame(0, ReportComment::count());
    }

    public function test_limits_are_enforced_on_both_sides(): void
    {
        $primary = $this->enrolStudent($this->year3);
        $secondary = $this->enrolStudent($this->year10);
        $head = $this->makeUser('head_of_primary', 'primary');

        $this->postClass($head, $this->year3, [$this->note($primary, str_repeat('a', 9))], $this->primaryTerm())->assertUnprocessable();
        $this->postClass($head, $this->year3, [$this->note($primary, str_repeat('a', 501))], $this->primaryTerm())->assertUnprocessable();
        $this->postClass($head, $this->year3, [$this->note($primary, str_repeat('a', 500))], $this->primaryTerm())->assertOk();
        $this->postClass($this->homeroom, $this->year10, [$this->note($secondary, str_repeat('a', 1001))])->assertUnprocessable();
        $this->postClass($this->homeroom, $this->year10, [$this->note($secondary, str_repeat('a', 1000))])->assertOk();
    }

    public function test_text_with_angle_brackets_is_stored_and_returned_as_typed(): void
    {
        $student = $this->enrolStudent($this->year10);
        $text = 'Scores <70 & >50: "keep going" <b>bold</b>';

        $this->postClass($this->homeroom, $this->year10, [$this->note($student, $text)])->assertOk();
        $cell = $this->props($this->actingAs($this->homeroom)->get("/assessment/comments/class?class_id={$this->year10->id}"))['grid']['students'][0]['cell'];

        $this->assertSame($text, $cell['class_teacher_notes'], 'the page gets the raw text; React escapes it');
    }

    public function test_someone_who_may_not_write_for_the_class_is_refused_and_nothing_is_saved(): void
    {
        $student = $this->enrolStudent($this->year10);

        $this->postClass($this->subjectTeacher, $this->year10, [$this->note($student)])->assertForbidden();

        $this->assertSame(0, ReportComment::count());
    }

    public function test_the_audit_row_of_a_save_holds_no_comment_text(): void
    {
        $student = $this->enrolStudent($this->year10);
        $this->postClass($this->homeroom, $this->year10, [$this->note($student, 'A very private remark about the child.')])->assertOk();

        $rows = AuditEvent::where('action', 'like', 'report_comment.%')->get();

        $this->assertNotEmpty($rows);
        $this->assertStringNotContainsString('private remark', json_encode($rows->pluck('after_json')->all()));
    }

    public function test_the_subject_page_lists_only_the_subjects_of_a_teacher_and_never_a_primary_class(): void
    {
        $this->enrolStudent($this->year10);

        $props = $this->props($this->actingAs($this->subjectTeacher)->get("/assessment/comments/subject?class_id={$this->year10->id}&subject_id={$this->physics->id}"));
        $this->assertSame([['id' => $this->physics->id, 'name' => 'Physics']], $props['classes'][0]['subjects']);
        $this->assertSame('ready', $props['grid']['state']);

        $head = $this->makeUser('head_of_primary', 'primary');
        $primary = $this->props($this->actingAs($head)->get("/assessment/comments/subject?class_id={$this->year3->id}"));
        $this->assertSame([], $primary['classes']);
        $this->assertSame('no_selection', $primary['grid']['state']);
    }

    public function test_r4_a_subject_comment_for_a_primary_class_is_refused(): void
    {
        $student = $this->enrolStudent($this->year3);
        $head = $this->makeUser('head_of_primary', 'primary');
        $maths = $this->makeSubject('Mathematics', 'primary');

        $this->actingAs($head)->postJson('/assessment/comments/subject', [
            'level_term_id' => $this->primaryTerm()->id, 'class_id' => $this->year3->id, 'subject_id' => $maths->id, 'cells' => [$this->subjectNote($student)],
        ])->assertUnprocessable();

        $this->assertSame(0, SubjectComment::count());
    }

    public function test_a_subject_teacher_saves_and_a_stale_cell_conflicts(): void
    {
        $student = $this->enrolStudent($this->year10);

        $first = $this->postSubject($this->subjectTeacher, $this->year10, $this->physics, [$this->subjectNote($student, 'Careful lab work.', 0, ['areas_for_improvement' => 'Check units <always>.'])])->assertOk()->json('cells.0');
        $stale = $this->postSubject($this->subjectTeacher, $this->year10, $this->physics, [$this->subjectNote($student, 'Other.', 0)])->assertOk()->json('cells.0');

        $this->assertSame(['saved', 1], [$first['status'], $first['version']]);
        $this->assertSame(['conflict', 1], [$stale['status'], $stale['version']]);
        $this->assertSame('Check units <always>.', SubjectComment::firstOrFail()->areas_for_improvement);
    }

    public function test_a_teacher_of_another_subject_cannot_save_this_subject(): void
    {
        $student = $this->enrolStudent($this->year10);
        $other = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($other, $this->year10, $this->makeSubject('Chemistry', 'igcse'));

        $this->postSubject($other, $this->year10, $this->physics, [$this->subjectNote($student)])->assertForbidden();
    }
}
