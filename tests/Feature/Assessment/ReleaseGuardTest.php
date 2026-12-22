<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

/** 3.8 does not snapshot ratings or comments, so a released section refuses them, edit window or not. Phase 4 freezes them with the report card. */
class ReleaseGuardTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
    }

    private function released(LevelTerm $term, string $code, bool $withdrawn = false): ResultRelease
    {
        $release = ResultRelease::factory()->create(['level_term_id' => $term->id, 'section_id' => Section::where('code', $code)->value('id')]);

        return $withdrawn ? tap($release)->update(['withdrawn_at' => now(), 'withdraw_reason' => 'Checking a grade']) : $release;
    }

    /** @return array{0: User, 1: SchoolClass, 2: Subject, 3: int, 4: Student} */
    private function cpa(): array
    {
        $class = $this->classOf('Year 3');
        $music = Subject::where('name', 'Music')->firstOrFail();
        $teacher = $this->makeUser('subject_teacher', 'primary');
        $this->assignTeacher($teacher, $class, $music);

        return [$teacher, $class, $music, $this->criteriaOf('Music')[0], $this->enrolStudent($class)];
    }

    private function postCpa(?string $option = 'Proficient'): TestResponse
    {
        [$teacher, $class, $music, $criterion, $student] = $this->cpa();

        return $this->postRatings($teacher, $class, $music, [$this->ratingCell($student, $criterion, $option === null ? null : $this->cpaOption($option))], $this->primaryTerm());
    }

    public function test_a_released_section_refuses_cpa_ratings_and_says_why(): void
    {
        $this->released($this->primaryTerm(), 'primary');

        $this->postCpa()->assertStatus(423)->assertJsonPath('code', 'locked');
        $this->assertSame(0, CpaRating::count());
    }

    public function test_it_refuses_inside_an_edit_window_of_a_closed_term_too(): void
    {
        $term = $this->primaryTerm();
        $term->update(['status' => 'closed', 'allow_edit' => true, 'unlock_until' => now()->addDay()]);
        $this->released($term, 'primary');

        $this->postCpa()->assertStatus(423);
        $this->assertSame(0, CpaRating::count());
    }

    public function test_clearing_a_rating_is_refused_too(): void
    {
        [$teacher, $class, $music, $criterion, $student] = $this->cpa();
        $this->postRatings($teacher, $class, $music, [$this->ratingCell($student, $criterion, $this->cpaOption('Proficient'))], $this->primaryTerm())->assertOk();
        $this->released($this->primaryTerm(), 'primary');

        $this->postRatings($teacher, $class, $music, [$this->ratingCell($student, $criterion, null, 1)], $this->primaryTerm(), 'cpa/clear')->assertStatus(423);
        $this->assertSame(1, CpaRating::count());
    }

    public function test_a_withdrawn_release_lifts_the_refusal(): void
    {
        $this->released($this->primaryTerm(), 'primary', withdrawn: true);

        $this->postCpa()->assertOk();
    }

    public function test_another_sections_release_does_not_block_it(): void
    {
        $this->released($this->primaryTerm(), 'early_years');

        $this->postCpa()->assertOk();
    }

    public function test_a_failed_freeze_does_not_block_it(): void
    {
        ResultRelease::factory()->create(['level_term_id' => $this->primaryTerm()->id, 'section_id' => Section::where('code', 'primary')->value('id'), 'status' => 'failed']);

        $this->postCpa()->assertOk();
    }

    public function test_the_cpa_grid_shows_read_only_with_the_reason(): void
    {
        [$teacher, $class, $music] = $this->cpa();
        $this->released($this->primaryTerm(), 'primary');

        $grid = $this->actingAs($teacher)->get('/assessment/cpa?'.http_build_query(['class_id' => $class->id, 'subject_id' => $music->id]))
            ->assertOk()->viewData('page')['props']['grid'];

        $this->assertFalse($grid['editable']);
        $this->assertStringContainsString('released', $grid['message']);
    }

    public function test_a_released_section_refuses_skill_ratings(): void
    {
        $class = $this->classOf('Nursery', null);
        $teacher = $this->makeUser('homeroom_teacher', 'early_years');
        $this->makeHomeroom($teacher, $class);
        $student = $this->enrolStudent($class);
        $skill = $this->skillCompetencyIds('Skill-3')[0];
        $cell = $this->skillCell($student, $skill, $this->skillOption('Secure', 'Skill-3'));
        $this->released($this->primaryTerm(), 'early_years');

        $this->postSkills($teacher, $class, [$cell], $this->primaryTerm())->assertStatus(423);
        $this->assertSame(0, SkillRating::count());
    }

    public function test_a_released_section_refuses_comments_inside_an_edit_window_but_another_section_may_write(): void
    {
        $term = $this->closedTerm('secondary', now()->addDay()->toDateTimeString());
        $class = $this->classOf('Year 10');
        $teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($teacher, $class);
        $student = $this->enrolStudent($class);
        $this->released($term, 'a_level');
        $this->assertSame('saved', $this->saveOverall($teacher, $class, $term, [$this->note($student)])['cells'][0]['status']);

        $this->released($term, 'igcse');
        $this->expectException(EntryLockedException::class);
        $this->saveOverall($teacher, $class, $term, [$this->note($student, 'A different remark entirely.', 1)]);
    }
}
