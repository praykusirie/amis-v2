<?php

namespace Tests\Feature\Examinations;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Support\AllowedNavigation;
use App\Modules\Examinations\Events\ExamSubmitted;
use App\Modules\Examinations\Events\WorksheetSubmitted;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ExamWorld;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R8, R9: a worksheet goes straight to the print queue, with no window and no reviewer. */
class WorksheetTest extends TestCase
{
    use ExamWorld;
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private Subject $physics;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->y10 = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
    }

    private function send(array $over = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->teacher)->post(route('exams.worksheets.store'), $over + [
            'class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'title' => 'Sheet one', 'copies_required' => 30,
            'needed_by' => now()->addWeek()->toDateString(), 'file' => $this->pdf('sheet.pdf'),
        ]);
    }

    public function test_a_worksheet_waits_to_print_with_no_reviewer(): void
    {
        Event::fake([ExamSubmitted::class, WorksheetSubmitted::class]);

        $this->send(['status' => 'submitted', 'document_type' => 'exam'])->assertSessionHasNoErrors()->assertRedirect();

        $sheet = ExaminationSubmission::sole();
        $this->assertSame(['worksheet', 'approved', null, null, null, null], [$sheet->document_type, $sheet->status, $sheet->window_id, $sheet->reviewed_by, $sheet->reviewed_at, $sheet->approved_at]);
        $this->assertSame([$this->year->id, $this->term->term_id], [$sheet->academic_year_id, $sheet->term_id]);
        Storage::disk('private')->assertExists($sheet->file_path);
        Event::assertDispatched(WorksheetSubmitted::class);
        Event::assertNotDispatched(ExamSubmitted::class);
    }

    public function test_word_and_pictures_are_accepted_and_the_types_come_from_settings(): void
    {
        $this->send(['file' => $this->office('sheet.docx', 'word/')])->assertSessionHasNoErrors();
        $this->send(['file' => $this->png('sheet.png')])->assertSessionHasNoErrors();
        $this->send(['file' => $this->office('sheet.xlsx', 'xl/')])->assertSessionHasErrors('file');
        $this->send(['file' => UploadedFile::fake()->createWithContent('sheet.pdf', "MZ\x90\x00\x03\x00")])->assertSessionHasErrors('file');
        Setting::create(['key' => 'examinations.worksheet_types', 'value' => 'pdf']);
        $this->send(['file' => $this->png('sheet.png')])->assertSessionHasErrors('file');
        $this->assertSame(2, ExaminationSubmission::count());
    }

    public function test_it_needs_the_assignment_and_office_roles_are_403(): void
    {
        foreach (['subject_teacher', 'admission_officer', 'accountant', 'parent', 'print_coordinator'] as $role) {
            $this->send(as: $this->makeUser($role, 'igcse'))->assertForbidden();
        }
        $this->assertSame(0, ExaminationSubmission::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_worksheets_and_exam_papers_have_their_own_lists(): void
    {
        $this->send();
        $exam = $this->paperFor($this->y10, $this->physics->id, $this->teacher->id);

        $this->actingAs($this->teacher)->get(route('exams.index'))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('papers.data', 1)->where('papers.data.0.uuid', $exam->uuid)->where('counts.all', 1));
        $this->actingAs($this->teacher)->get(route('exams.worksheets.index'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('examinations/worksheets')->has('papers.data', 1)->where('papers.data.0.type', 'worksheet'));
        $this->actingAs($this->teacher)->get(route('exams.worksheets.create'))->assertInertia(fn (AssertableInertia $p) => $p->component('examinations/worksheet-form')->has('pairs', 1));
        $this->assertContains('exams.worksheets.index', (new AllowedNavigation)->deniedFor($this->makeUser('subject_teacher', 'igcse')));
    }

    public function test_an_oversized_post_returns_to_the_worksheet_form(): void
    {
        $this->actingAs($this->teacher)->call('POST', '/exams/worksheets', [], [], [], ['CONTENT_LENGTH' => (string) (1024 ** 3 * 2)])->assertRedirect('/exams/worksheets/create?too_large=1');
    }
}
