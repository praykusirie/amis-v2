<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The "has marks" check counts skill ratings too (3.5b follow-up). */
class SkillTermLinkTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private LevelTerm $past;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $term = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 2, 'name' => 'Term 2']);
        $this->past = LevelTerm::factory()->create(['term_id' => $term->id, 'level' => 'primary', 'status' => 'closed']);
    }

    private function resolve(string $group, string $kind = 'skill'): string
    {
        return app(ResolveTermScheme::class)->resolve($this->past, YearGroup::where('name', $group)->firstOrFail(), $kind, 'test')->entry_kind;
    }

    private function rate(string $group, string $track, ?bool $enrolled = true, ?int $option = null): void
    {
        $student = Student::factory()->create();
        if ($enrolled) {
            Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $this->classOf($group, $group === 'Senior' ? 'A' : null)->id, 'academic_year_id' => $this->year->id]);
        }
        SkillRating::factory()->create([
            'student_id' => $student->id, 'competency_id' => $this->skillCompetencyIds($track)[0], 'level_term_id' => $this->past->id,
            'rating_option_id' => $option ?? $this->skillOption('Developing', $track),
        ]);
    }

    public function test_skill_ratings_without_a_link_stop_a_skill_link_being_guessed_for_that_year_group_only(): void
    {
        $this->rate('Nursery', 'Skill-3');

        try {
            $this->resolve('Nursery');
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Nursery', $e->getMessage());
            $this->assertStringContainsString('ratings', $e->getMessage());
        }
        $this->assertSame('skill', $this->resolve('Junior'));
    }

    public function test_a_cleared_rating_still_counts_as_a_stored_cell(): void
    {
        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $this->classOf('Junior', null)->id, 'academic_year_id' => $this->year->id]);
        SkillRating::factory()->create(['student_id' => $student->id, 'competency_id' => $this->skillCompetencyIds('Skill-4')[0], 'level_term_id' => $this->past->id, 'rating_option_id' => null]);

        $this->expectException(ValidationException::class);
        $this->resolve('Junior');
    }

    public function test_ratings_of_a_student_with_no_enrolment_block_every_skill_link_of_the_term(): void
    {
        $this->rate('Nursery', 'Skill-3', false);

        $this->expectException(ValidationException::class);
        $this->resolve('Senior');
    }

    public function test_an_existing_link_is_returned_even_when_ratings_exist(): void
    {
        $link = app(ResolveTermScheme::class)->resolve($this->past, YearGroup::where('name', 'Nursery')->firstOrFail(), 'skill', 'test');
        $this->rate('Nursery', 'Skill-3');

        $this->assertSame($link->id, app(ResolveTermScheme::class)->resolve($this->past, YearGroup::where('name', 'Nursery')->firstOrFail(), 'skill', 'test')->id);
    }
}
