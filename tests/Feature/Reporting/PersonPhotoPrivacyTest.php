<?php

namespace Tests\Feature\Reporting;

use App\Modules\Core\Models\Student;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Reporting\Models\ReportCard;
use App\Modules\Reporting\Models\ReportTemplate;
use Database\Seeders\ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** A student's photo file path must never reach the report cards pupil list or the parent page. */
class PersonPhotoPrivacyTest extends TestCase
{
    use MarksWorld;
    use RefreshDatabase;

    private const SECRET = 'secret-canary-photo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->seed(ReportingSeeder::class);
    }

    private function childWithPhoto(): Student
    {
        $student = $this->enrolStudent($this->classOf('Year 10'));
        $student->update(['photo_path' => 'students/'.self::SECRET.'.jpg']);

        return $student;
    }

    public function test_the_parent_page_sends_no_photo_path(): void
    {
        $child = $this->childWithPhoto();
        $user = $this->makeUser('parent');
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian->id, 'student_id' => $child->id]);
        $card = ReportCard::factory()->published()->create([
            'template_id' => ReportTemplate::where('key', 'secondary')->value('id'), 'student_id' => $child->id, 'level_term_id' => $this->term->id, 'version' => 1,
        ]);
        $card->update(['pdf_path' => "report-cards/{$card->uuid}.pdf"]);

        $response = $this->actingAs($user)->get('/parent/report-cards');

        $response->assertOk();
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
        $response->assertInertia(fn ($page) => $page->where('children', fn ($children) => ! str_contains(strtolower((string) json_encode($children)), 'photo')));
    }

    public function test_the_report_cards_pupil_list_sends_no_photo_path(): void
    {
        $child = $this->childWithPhoto();

        $response = $this->actingAs($this->makeUser('admin'))->get('/reports/cards?class_id='.$child->activeEnrollment->class_id.'&term_id='.$this->term->term_id);

        $response->assertOk();
        $this->assertStringNotContainsString(self::SECRET, $response->getContent());
    }
}
