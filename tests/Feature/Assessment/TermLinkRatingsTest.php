<?php

namespace Tests\Feature\Assessment;

use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** The "has marks" check counts each kind's own table (3.5a follow-up). */
class TermLinkRatingsTest extends TestCase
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

    private function resolve(string $group, string $kind): string
    {
        return app(ResolveTermScheme::class)->resolve($this->past, YearGroup::where('name', $group)->firstOrFail(), $kind, 'test')->entry_kind;
    }

    private function rate(string $group, ?bool $enrolled = true): void
    {
        $student = Student::factory()->create();
        if ($enrolled) {
            Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $this->classOf($group)->id, 'academic_year_id' => $this->year->id]);
        }
        CpaRating::factory()->create([
            'student_id' => $student->id, 'criterion_id' => $this->criteriaOf('Art')[0], 'level_term_id' => $this->past->id,
            'rating_option_id' => $this->cpaOption('Developing'),
        ]);
    }

    public function test_cpa_ratings_without_a_link_stop_a_cpa_link_being_guessed_for_that_year_group_only(): void
    {
        $this->rate('Year 3');

        try {
            $this->resolve('Year 3', 'cpa');
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Year 3', $e->getMessage());
            $this->assertStringContainsString('ratings', $e->getMessage());
        }
        $this->assertSame('cpa', $this->resolve('Year 4', 'cpa'));
    }

    public function test_cpa_ratings_do_not_block_the_numeric_link_and_numeric_marks_do_not_block_the_cpa_link(): void
    {
        $this->rate('Year 3');
        $this->assertSame('numeric', $this->resolve('Year 3', 'numeric'));

        $student = Student::factory()->create();
        Enrollment::factory()->create(['student_id' => $student->id, 'class_id' => $this->classOf('Year 5')->id, 'academic_year_id' => $this->year->id]);
        NumericScore::factory()->create([
            'student_id' => $student->id, 'subject_id' => Subject::where('name', 'Mathematics')->value('id'), 'level_term_id' => $this->past->id,
            'scheme_component_id' => $this->componentId('monthly', 'Primary Numeric'),
        ]);

        $this->assertSame('cpa', $this->resolve('Year 5', 'cpa'));
    }

    public function test_ratings_of_a_student_with_no_enrolment_block_every_cpa_link_of_the_term(): void
    {
        $this->rate('Year 3', false);

        $this->expectException(ValidationException::class);
        $this->resolve('Year 6', 'cpa');
    }

    public function test_an_existing_link_is_returned_even_when_ratings_exist(): void
    {
        $link = app(ResolveTermScheme::class)->resolve($this->past, YearGroup::where('name', 'Year 3')->firstOrFail(), 'cpa', 'test');
        $this->rate('Year 3');

        $this->assertSame($link->id, app(ResolveTermScheme::class)->resolve($this->past, YearGroup::where('name', 'Year 3')->firstOrFail(), 'cpa', 'test')->id);
    }
}
