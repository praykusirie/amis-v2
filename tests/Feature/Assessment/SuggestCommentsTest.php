<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\CommentRule;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\SubjectComment;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** The read-only suggestion: from the grade, never saved by itself. */
class SuggestCommentsTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $year10;

    private Subject $physics;

    private Subject $chemistry;

    private User $homeroom;

    private User $subjectTeacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->year10 = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->chemistry = $this->makeSubject('Chemistry', 'igcse');
        $this->homeroom = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->homeroom, $this->year10);
        $this->subjectTeacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->subjectTeacher, $this->year10, $this->physics);
        $this->student = $this->enrolStudent($this->year10);
        $this->student->update(['first_name' => 'Amina']);
    }

    /** Every IGCSE component of one subject at the same mark, so the subject grade is certain. */
    private function marks(Subject $subject, int $mark): void
    {
        $version = AssessmentScheme::where('name', 'IGCSE')->firstOrFail()->versions()->orderByDesc('version')->firstOrFail();
        foreach ($version->components as $component) {
            NumericScore::create(['student_id' => $this->student->id, 'subject_id' => $subject->id, 'level_term_id' => $this->term->id, 'scheme_component_id' => $component->id, 'value' => $mark, 'status' => 'entered']);
        }
    }

    private function gradeOf(Subject $subject): string
    {
        return (string) app(CalculationService::class)->results($this->term->id, [$this->student->id])[$this->student->id][$subject->id]['grade'];
    }

    private function rule(string $grade, string $text, bool $active = true): CommentRule
    {
        $scale = app(CalculationService::class)->results($this->term->id, [$this->student->id])[$this->student->id];
        $versionId = collect($scale)->pluck('scheme_version_id')->first();

        return CommentRule::factory()->create([
            'grade_scale_id' => SchemeVersion::findOrFail($versionId)->grade_scale_id,
            'grade_label' => $grade, 'template_text' => $text, 'is_active' => $active,
        ]);
    }

    private function ask(User $user, ?Subject $subject = null, ?array $ids = null): TestResponse
    {
        return $this->actingAs($user)->postJson($subject === null ? '/assessment/comments/class/suggest' : '/assessment/comments/subject/suggest', [
            'level_term_id' => $this->term->id, 'class_id' => $this->year10->id, 'student_ids' => $ids ?? [$this->student->id],
        ] + ($subject === null ? [] : ['subject_id' => $subject->id]));
    }

    public function test_r5_the_class_suggestion_uses_the_overall_grade_and_writes_nothing(): void
    {
        $this->marks($this->physics, 80);
        $this->marks($this->chemistry, 80);
        $grade = $this->gradeOf($this->physics);
        $rule = $this->rule($grade, '[FAKE] {name} earned {grade} in {subject}.');
        $audits = AuditEvent::count();

        $out = $this->ask($this->homeroom)->assertOk()->json("suggestions.{$this->student->id}");

        $this->assertSame([$grade, $rule->id, "[FAKE] Amina earned {$grade} in all subjects."], [$out['grade'], $out['rule_id'], $out['text']]);
        $this->assertSame([0, 0, $audits], [ReportComment::count(), SubjectComment::count(), AuditEvent::count()], 'a suggestion saves and audits nothing');
    }

    public function test_the_subject_suggestion_uses_that_subjects_grade(): void
    {
        $this->marks($this->physics, 80);
        $this->marks($this->chemistry, 30);
        $this->rule($this->gradeOf($this->physics), '[FAKE] {name} in {subject}: {grade}.');

        $out = $this->ask($this->subjectTeacher, $this->physics)->assertOk()->json("suggestions.{$this->student->id}");

        $this->assertSame('[FAKE] Amina in Physics: '.$this->gradeOf($this->physics).'.', $out['text']);
        $this->assertNotSame($this->gradeOf($this->physics), $this->gradeOf($this->chemistry));
    }

    public function test_no_rule_or_a_switched_off_rule_or_no_marks_gives_no_text(): void
    {
        $this->marks($this->physics, 80);
        $this->rule($this->gradeOf($this->physics), '[FAKE] {name}.', false);
        $withoutMarks = $this->enrolStudent($this->year10);

        $out = $this->ask($this->subjectTeacher, $this->physics, [$this->student->id, $withoutMarks->id])->assertOk()->json('suggestions');

        $this->assertNull($out[$this->student->id]['text'], 'a switched off rule suggests nothing');
        $this->assertSame([null, null], [$out[$withoutMarks->id]['grade'], $out[$withoutMarks->id]['text']]);
    }

    public function test_the_suggestion_is_plain_text_even_when_a_name_has_angle_brackets(): void
    {
        $this->marks($this->physics, 80);
        $this->rule($this->gradeOf($this->physics), '[FAKE] {name} did well.');
        $this->student->update(['first_name' => '<i>Amina</i>']);

        $this->assertSame('[FAKE] <i>Amina</i> did well.', $this->ask($this->subjectTeacher, $this->physics)->json("suggestions.{$this->student->id}.text"), 'returned as data; the page shows it as text');
    }

    public function test_only_someone_who_may_write_the_same_comment_can_ask(): void
    {
        $this->marks($this->physics, 80);

        $this->ask($this->subjectTeacher)->assertForbidden();
        $this->ask($this->homeroom, $this->physics)->assertForbidden();
        $this->assignTeacher($this->homeroom, $this->year10, $this->physics);
        $this->ask($this->homeroom, $this->physics)->assertOk();
        $other = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($other, $this->year10, $this->chemistry);
        $this->ask($other, $this->physics)->assertForbidden();
    }

    public function test_a_student_who_is_not_on_the_class_list_is_refused(): void
    {
        $stranger = Student::factory()->create();

        $this->ask($this->homeroom, null, [$stranger->id])->assertUnprocessable();
    }

    public function test_a_primary_class_gets_no_subject_suggestion(): void
    {
        $year3 = $this->classOf('Year 3');
        $head = $this->makeUser('head_of_primary', 'primary');
        $maths = $this->makeSubject('Mathematics', 'primary');
        $student = $this->enrolStudent($year3);

        $this->actingAs($head)->postJson('/assessment/comments/subject/suggest', [
            'level_term_id' => $this->primaryTerm()->id, 'class_id' => $year3->id, 'subject_id' => $maths->id, 'student_ids' => [$student->id],
        ])->assertUnprocessable();
    }
}
