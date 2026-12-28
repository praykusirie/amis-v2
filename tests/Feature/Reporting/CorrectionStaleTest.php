<?php

namespace Tests\Feature\Reporting;

use App\Modules\Assessment\Actions\CorrectResultAction;
use App\Modules\Assessment\Actions\ReleaseSectionResultsAction;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 4d-R4: a 3.8 mark correction flags the pupil's approved or published card for re-approval; guardians keep the published version. */
class CorrectionStaleTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    public function test_r4_a_correction_flags_the_published_card_of_that_pupil_only(): void
    {
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        $term = $this->pastTerm();
        $admin = $this->makeUser('admin');
        $physics = $this->makeSubject('Physics', 'igcse');
        app(ResolveTermScheme::class)->createForTerm($term, 'test');
        $class = $this->classOf('Year 10');
        [$a, $b] = [Student::factory()->create(), Student::factory()->create()];
        foreach ([$a, $b] as $s) {
            Enrollment::factory()->create(['student_id' => $s->id, 'class_id' => $class->id, 'academic_year_id' => $this->year->id, 'status' => 'active']);
            foreach (['cl1', 'cl2', 'cl3', 'midterm', 'endterm'] as $key) {
                NumericScore::factory()->create(['student_id' => $s->id, 'subject_id' => $physics->id, 'level_term_id' => $term->id, 'scheme_component_id' => $this->componentId($key), 'value' => 60, 'status' => 'entered']);
            }
        }
        app(ReleaseSectionResultsAction::class)->execute($term, Section::where('code', 'igcse')->firstOrFail(), $admin);
        $templateId = ReportTemplate::where('key', 'secondary')->value('id');
        $cards = collect([$a, $b])->map(fn ($s) => ReportCard::factory()->published()->create(['student_id' => $s->id, 'level_term_id' => $term->id, 'template_id' => $templateId]));
        $stored = NumericScore::where(['student_id' => $a->id, 'scheme_component_id' => $this->componentId('endterm')])->firstOrFail();

        app(CorrectResultAction::class)->execute([
            'level_term_id' => $term->id, 'student_id' => $a->id, 'subject_id' => $physics->id, 'reason' => 'The endterm paper was marked twice.',
            'cells' => [['component_id' => $this->componentId('endterm'), 'value' => 90, 'version' => (int) $stored->version]],
        ], $admin);

        $this->assertNotNull($cards[0]->fresh()->stale_at);
        $this->assertSame('published', $cards[0]->fresh()->status);
        $this->assertNull($cards[1]->fresh()->stale_at, 'another pupil is untouched');
    }
}
