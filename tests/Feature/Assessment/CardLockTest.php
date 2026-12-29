<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Services\CardLock;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** 4d-R7: the report-card lock replaces the section-wide ReleaseGuard only where cards are open; marks never come here. ReleaseGuardTest stays the legacy proof. */
class CardLockTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private LevelTerm $secTerm;

    private SchoolClass $class;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        $this->secTerm = $this->closedTerm('secondary', now()->addDay()->toDateTimeString());
        $this->class = $this->classOf('Year 10');
        $this->teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->teacher, $this->class);
        ResultRelease::factory()->create(['level_term_id' => $this->secTerm->id, 'section_id' => Section::where('code', 'igcse')->value('id')]);
    }

    private function openCardsFor(LevelTerm $term, string $code): void
    {
        ReportCardTerm::updateOrCreate(['level_term_id' => $term->id, 'section_id' => Section::where('code', $code)->value('id')], ['mode' => 'open']);
    }

    private function card(Student $student, string $state, int $version = 1, ?LevelTerm $term = null): ReportCard
    {
        return ReportCard::factory()->{$state}()->create(['template_id' => ReportTemplate::where('key', 'secondary')->value('id'), 'student_id' => $student->id, 'level_term_id' => ($term ?? $this->secTerm)->id, 'version' => $version]);
    }

    private function saveNote(Student $student, string $text = 'A fresh remark for the term.', int $version = 0): array
    {
        return $this->saveOverall($this->teacher, $this->class, $this->secTerm, [$this->note($student, $text, $version)]);
    }

    public function test_r7_an_approved_card_refuses_that_pupils_comment_and_saves_nothing(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $this->card($s, 'approved');

        try {
            $this->saveNote($s);
            $this->fail('The comment of an approved pupil must be refused.');
        } catch (EntryLockedException $e) {
            $this->assertStringContainsString('approved', $e->getMessage());
        }
        $this->assertSame(0, ReportComment::count());
    }

    public function test_r7_a_published_card_refuses_too(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $this->card($s, 'published');

        $this->expectException(EntryLockedException::class);
        $this->saveNote($s);
    }

    public function test_r7_other_pupils_stay_editable_but_a_mixed_save_is_refused_whole(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $locked = $this->enrolStudent($this->class);
        $free = $this->enrolStudent($this->class);
        $this->card($locked, 'approved');

        $this->assertSame('saved', $this->saveNote($free)['cells'][0]['status']);

        try {
            $this->saveOverall($this->teacher, $this->class, $this->secTerm, [$this->note($free, 'Another remark for the term.', 1), $this->note($locked)]);
            $this->fail('A save that holds a locked pupil must be refused whole.');
        } catch (EntryLockedException) {
            $this->assertSame('A fresh remark for the term.', ReportComment::where('student_id', $free->id)->value('class_teacher_notes'));
        }
    }

    public function test_r7_in_an_open_card_term_a_released_section_stays_editable_for_pupils_without_an_approved_card(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $this->card($s, 'draft');

        $this->assertSame('saved', $this->saveNote($s)['cells'][0]['status']);
    }

    public function test_r7_withdrawing_the_approval_lifts_the_lock(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $card = $this->card($s, 'approved');
        $card->update(['status' => 'draft']);

        $this->assertSame('saved', $this->saveNote($s)['cells'][0]['status']);
    }

    public function test_r7_a_published_version_still_locks_when_a_newer_draft_exists(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $this->card($s, 'published', 1);
        $this->card($s, 'draft', 2);

        $this->assertSame([$s->id], app(CardLock::class)->lockedStudentIds($this->secTerm->id, [$s->id]));
        $this->expectException(EntryLockedException::class);
        $this->saveNote($s);
    }

    public function test_r7_a_superseded_version_does_not_lock(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $this->card($s, 'published', 1)->update(['status' => 'superseded']);
        $this->card($s, 'draft', 2);

        $this->assertSame('saved', $this->saveNote($s)['cells'][0]['status']);
    }

    public function test_r7_the_skill_save_is_locked_by_an_approved_card(): void
    {
        $term = $this->primaryTerm();
        $this->openCardsFor($term, 'early_years');
        $class = $this->classOf('Nursery', null);
        $teacher = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($teacher, $class);
        $student = $this->enrolStudent($class);
        $this->card($student, 'approved', 1, $term);
        $cell = $this->skillCell($student, $this->skillCompetencyIds('Skill-3')[0], $this->skillOption('Secure', 'Skill-3'));

        $this->postSkills($teacher, $class, [$cell], $term)->assertStatus(423);
        $this->assertSame(0, SkillRating::count());
    }

    public function test_r7_a_closed_card_term_keeps_the_section_wide_release_guard(): void
    {
        $s = $this->enrolStudent($this->class);

        $this->expectException(EntryLockedException::class);
        $this->expectExceptionMessage('released');
        $this->saveNote($s);
    }

    public function test_r7_an_approved_card_of_another_term_does_not_lock(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        $s = $this->enrolStudent($this->class);
        $other = LevelTerm::factory()->create(['level' => 'secondary', 'status' => 'open']);
        $this->card($s, 'approved', 1, $other);

        $this->assertSame('saved', $this->saveNote($s)['cells'][0]['status']);
    }

    public function test_r7_the_cpa_save_is_locked_by_an_approved_primary_card(): void
    {
        $term = $this->primaryTerm();
        $this->openCardsFor($term, 'primary');
        $class = $this->classOf('Year 3');
        $music = Subject::where('name', 'Music')->firstOrFail();
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $class, $music);
        $student = $this->enrolStudent($class);
        $this->card($student, 'approved', 1, $term);
        $cell = $this->ratingCell($student, $this->criteriaOf('Music')[0], $this->cpaOption('Proficient'));

        $this->postRatings($teacher, $class, $music, [$cell], $term)->assertStatus(423);
        $this->assertSame(0, CpaRating::count());
    }

    // ---- 4d-2: the grids tell the screen which pupil rows are locked ------------------------------------------------------------------------

    /** @return array<int, bool> pupil id => locked, as the screen receives it */
    private function lockedMap(TestResponse $response): array
    {
        $students = $response->assertOk()->viewData('page')['props']['grid']['students'];

        $map = array_column($students, 'locked', 'id');
        ksort($map);

        return $map;
    }

    public function test_ui_the_comment_grid_marks_only_the_pupil_with_an_approved_card_as_locked(): void
    {
        $this->openCardsFor($this->term, 'igcse');
        [$locked, $free] = [$this->enrolStudent($this->class), $this->enrolStudent($this->class)];
        $this->card($locked, 'approved', 1, $this->term);
        $this->card($free, 'draft', 1, $this->term);

        $response = $this->actingAs($this->teacher)->get("/assessment/comments/class?class_id={$this->class->id}");

        $this->assertSame([$locked->id => true, $free->id => false], $this->lockedMap($response));
        $this->assertTrue($response->viewData('page')['props']['grid']['editable'], 'the rest of the grid stays editable');
    }

    public function test_ui_a_closed_card_term_marks_no_row_the_whole_grid_is_read_only_instead(): void
    {
        ResultRelease::factory()->create(['level_term_id' => $this->term->id, 'section_id' => Section::where('code', 'igcse')->value('id')]);
        $s = $this->enrolStudent($this->class);
        $this->card($s, 'approved', 1, $this->term);

        $response = $this->actingAs($this->teacher)->get("/assessment/comments/class?class_id={$this->class->id}");

        $this->assertSame([$s->id => false], $this->lockedMap($response));
        $this->assertFalse($response->viewData('page')['props']['grid']['editable']);
    }

    public function test_ui_the_cpa_grid_marks_the_locked_pupil(): void
    {
        $term = $this->primaryTerm();
        $this->openCardsFor($term, 'primary');
        $class = $this->classOf('Year 3');
        $music = Subject::where('name', 'Music')->firstOrFail();
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $class, $music);
        [$locked, $free] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        $this->card($locked, 'approved', 1, $term);

        $response = $this->actingAs($teacher)->get('/assessment/cpa?'.http_build_query(['class_id' => $class->id, 'subject_id' => $music->id]));

        $this->assertSame([$locked->id => true, $free->id => false], $this->lockedMap($response));
    }

    public function test_ui_the_skill_grid_marks_the_locked_pupil(): void
    {
        $term = $this->primaryTerm();
        $this->openCardsFor($term, 'early_years');
        $class = $this->classOf('Nursery', null);
        $teacher = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($teacher, $class);
        [$locked, $free] = [$this->enrolStudent($class), $this->enrolStudent($class)];
        $this->card($locked, 'published', 1, $term);

        $response = $this->actingAs($teacher)->get('/assessment/skills?'.http_build_query(['class_id' => $class->id]));

        $this->assertSame([$locked->id => true, $free->id => false], $this->lockedMap($response));
    }

    public function test_r7_locked_student_ids_reports_only_the_pupils_with_a_live_card_and_nothing_for_no_pupils(): void
    {
        $this->openCardsFor($this->secTerm, 'igcse');
        [$a, $b] = [$this->enrolStudent($this->class), $this->enrolStudent($this->class)];
        $this->card($a, 'approved');

        $this->assertSame([$a->id], app(CardLock::class)->lockedStudentIds($this->secTerm->id, [$a->id, $b->id]));
        $this->assertSame([], app(CardLock::class)->lockedStudentIds($this->secTerm->id, []));
    }
}
