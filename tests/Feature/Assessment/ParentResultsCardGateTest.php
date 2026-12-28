<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\ResultRelease;
use App\Modules\Assessment\Services\ParentResults;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportCardTerm;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReportsWorld;
use Tests\TestCase;

/**
 * 4d-R9: where cards are open for a section and term, a guardian sees the numbers only once the pupil's card is published; a term whose cards are
 * not open (Term 1, the frozen archive) behaves exactly as before. ParentResultsTest stays the proof of everything else.
 */
class ParentResultsCardGateTest extends TestCase
{
    use RefreshDatabase;
    use ReportsWorld;

    private LevelTerm $term2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->seed(ReportingSeeder::class);
        $this->term2 = $this->pastTerm();
    }

    /** A Year 10 pupil with a frozen result in Term 1 ($this->term) and in Term 2, both released. */
    private function pupil(): Student
    {
        $student = $this->enrolStudent($this->classOf('Year 10'));
        $physics = $this->makeSubject('Physics');
        $payload = ['final' => 71, 'card_value' => 71, 'grade' => 'B', 'descriptor' => null, 'absent' => [], 'groups' => [], 'scores' => ['cl1' => 71], 'parts' => []];
        foreach ([$this->term, $this->term2] as $term) {
            $this->freeze($student, $physics, $payload, $term);
            if (! ResultRelease::where(['level_term_id' => $term->id, 'section_id' => $physics->section_id])->exists()) {
                ResultRelease::factory()->create(['level_term_id' => $term->id, 'section_id' => $physics->section_id]);
            }
        }

        return $student;
    }

    private function parentOf(Student $child): User
    {
        $user = $this->makeUser('parent');
        DB::table('guardian_student')->insert(['guardian_id' => Guardian::factory()->create(['user_id' => $user->id])->id, 'student_id' => $child->id]);

        return $user;
    }

    private function openTerm2(): void
    {
        ReportCardTerm::create(['level_term_id' => $this->term2->id, 'section_id' => Section::where('code', 'igcse')->value('id'), 'mode' => 'open']);
    }

    private function card(Student $child, string $state, int $version = 1): void
    {
        ReportCard::factory()->{$state}()->create([
            'template_id' => ReportTemplate::where('key', 'secondary')->value('id'),
            'student_id' => $child->id, 'level_term_id' => $this->term2->id, 'version' => $version,
        ]);
    }

    /** @return list<int> */
    private function visible(User $parent, Student $child): array
    {
        return app(ParentResults::class)->visibleTermIds($parent)[$child->id] ?? [];
    }

    public function test_r9_with_no_open_card_term_every_released_term_shows_as_before(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf($child);

        $this->assertEqualsCanonicalizing([$this->term->id, $this->term2->id], $this->visible($parent, $child));
    }

    public function test_r9_an_open_term_hides_the_numbers_until_the_card_is_published_and_term_1_is_untouched(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf($child);
        $this->openTerm2();

        $this->assertSame([$this->term->id], $this->visible($parent, $child), 'Term 1 stays, Term 2 waits');
        $this->card($child, 'draft', 1);
        $this->card($child, 'approved', 2);
        $this->assertSame([$this->term->id], $this->visible($parent, $child), 'draft and approved cards are not enough');

        ReportCard::where('student_id', $child->id)->where('status', 'approved')->update(['status' => 'published']);
        $this->assertEqualsCanonicalizing([$this->term->id, $this->term2->id], $this->visible($parent, $child));
    }

    public function test_r9_an_unpublish_hides_the_term_again(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf($child);
        $this->openTerm2();
        $this->card($child, 'published');
        $this->assertContains($this->term2->id, $this->visible($parent, $child));

        ReportCard::where('student_id', $child->id)->update(['status' => 'approved']);

        $this->assertNotContains($this->term2->id, $this->visible($parent, $child));
    }

    public function test_r9_another_childs_published_card_does_not_open_this_childs_term(): void
    {
        $mine = $this->pupil();
        $theirs = $this->pupil();
        $parent = $this->parentOf($mine);
        $this->openTerm2();
        $this->card($theirs, 'published');

        $this->assertSame([$this->term->id], $this->visible($parent, $mine));
    }

    public function test_r9_a_closed_card_row_is_not_a_gate(): void
    {
        $child = $this->pupil();
        $parent = $this->parentOf($child);
        ReportCardTerm::create(['level_term_id' => $this->term2->id, 'section_id' => Section::where('code', 'igcse')->value('id'), 'mode' => 'closed']);

        $this->assertContains($this->term2->id, $this->visible($parent, $child));
    }
}
