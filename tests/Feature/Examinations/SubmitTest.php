<?php

namespace Tests\Feature\Examinations;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Subject;
use App\Modules\Examinations\Actions\SubmitPaperAction;
use App\Modules\Examinations\Events\ExamSubmitted;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use App\Modules\Examinations\Support\ExamSettings;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ExamWorld;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R3-R7, R9: who may submit an exam paper, the window, the upload checks and what is stored. */
class SubmitTest extends TestCase
{
    use ExamWorld;
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private Subject $physics;

    private User $teacher;

    private ExaminationWindow $window;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->y10 = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
        $this->window = $this->windowFor('igcse');
    }

    private function body(array $over = []): array
    {
        return $over + [
            'window_id' => $this->window->id, 'class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'title' => 'Paper one',
            'copies_required' => 30, 'printing_instructions' => 'Double sided', 'needed_by' => now()->addWeek()->toDateString(), 'file' => $this->pdf('Paper one.pdf'),
        ];
    }

    private function send(array $over = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->teacher)->post(route('exams.store'), $this->body($over));
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, ExaminationSubmission::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_an_assigned_teacher_submits_a_pdf_and_it_waits_for_review(): void
    {
        Event::fake([ExamSubmitted::class]);

        $this->send(['title' => 'Secret title'])->assertSessionHasNoErrors()->assertRedirect();

        $paper = ExaminationSubmission::firstOrFail();
        $this->assertSame(['exam', 'submitted', 30, 0, $this->teacher->id], [$paper->document_type, $paper->status, $paper->copies_required, $paper->print_count, $paper->submitted_by]);
        $this->assertSame([$this->window->id, $this->window->term_id, $this->year->id], [$paper->window_id, $paper->term_id, $paper->academic_year_id]);
        $this->assertSame(['Paper one.pdf', 'application/pdf'], [$paper->original_filename, $paper->file_mime]);
        $this->assertGreaterThan(0, $paper->file_size);
        $this->assertMatchesRegularExpression('#^exams/\d+/[0-9a-f-]{36}/[0-9a-f-]{36}\.pdf$#', $paper->file_path);
        Storage::disk('private')->assertExists($paper->file_path);
        $this->assertArrayNotHasKey('file_path', $paper->toArray());
        $row = DB::table('audit_events')->where('action', 'examinations.submitted')->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('Secret', (string) json_encode($row));
        Event::assertDispatched(ExamSubmitted::class);
    }

    public function test_status_and_document_type_cannot_be_posted(): void
    {
        $this->send(['status' => 'approved', 'document_type' => 'worksheet'])->assertSessionHasNoErrors();

        $this->assertSame(['exam', 'submitted'], [ExaminationSubmission::value('document_type'), ExaminationSubmission::value('status')]);
    }

    public function test_the_permission_without_an_assignment_is_403(): void
    {
        $other = $this->makeUser('subject_teacher', 'igcse');
        $this->assertTrue($other->can('examinations.submit'));

        $this->send(as: $other)->assertForbidden();
        $this->assertNothingStored();
    }

    public function test_an_assistant_with_an_assignment_may_submit(): void
    {
        $assistant = $this->makeUser('assistant_teacher', 'igcse');
        $this->send(as: $assistant)->assertForbidden();
        $this->assignTeacher($assistant, $this->y10, $this->physics);

        $this->send(as: $assistant)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($assistant->id, ExaminationSubmission::value('submitted_by'));
    }

    public function test_heads_without_an_assignment_office_roles_and_parents_are_403(): void
    {
        foreach (['head_of_secondary', 'exam_reviewer', 'print_coordinator', 'admission_officer', 'accountant', 'parent'] as $role) {
            $user = $this->makeUser($role, 'igcse');
            $this->send(as: $user)->assertForbidden();
            $this->actingAs($user)->get(route('exams.create'))->assertForbidden();
            $this->actingAs($user)->get(route('exams.index'))->assertForbidden();
        }
        $this->assertNothingStored();
    }

    public function test_a_closed_or_not_yet_open_window_refuses(): void
    {
        foreach ([['status' => 'closed'], ['closes_at' => now()->subMinute()], ['opens_at' => now()->addHour()]] as $change) {
            $this->window->update(['status' => 'open', 'opens_at' => now()->subDay(), 'closes_at' => now()->addDay()]);
            $this->window->update($change);
            $this->send()->assertSessionHasErrors('window_id');
        }
        $this->assertNothingStored();
    }

    public function test_the_action_re_reads_the_window_when_it_saves(): void
    {
        $data = $this->body();
        unset($data['file']);
        // The window closes after the form was checked and before the row is written.
        ExaminationWindow::whereKey($this->window->id)->update(['closes_at' => now()->subSecond()]);

        try {
            app(SubmitPaperAction::class)->execute($this->teacher, $data, $this->pdf());
            $this->fail('accepted after the window closed');
        } catch (ExamException) {
            $this->assertNothingStored();
        }
    }

    public function test_the_window_must_belong_to_the_class_section_and_the_subject_to_the_class(): void
    {
        $this->send(['window_id' => $this->windowFor('lower_secondary')->id])->assertSessionHasErrors('window_id');
        $maths = $this->makeSubject('Maths', 'lower_secondary');
        $this->assignTeacher($this->teacher, $this->y10, $maths);
        $this->send(['subject_id' => $maths->id])->assertSessionHasErrors();
        $this->assertNothingStored();
    }

    public function test_only_a_real_pdf_is_accepted(): void
    {
        $bad = [
            UploadedFile::fake()->createWithContent('paper.pdf', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00"),
            $this->office('paper.docx', 'word/'),
            $this->png('paper.png'),
            UploadedFile::fake()->createWithContent('paper.exe', "%PDF-1.4\n%%EOF\n"),
        ];
        foreach ($bad as $file) {
            $this->send(['file' => $file])->assertSessionHasErrors('file');
        }
        $this->assertNothingStored();
    }

    public function test_the_size_limit_comes_from_settings_and_defaults_to_ten_megabytes(): void
    {
        $big = fn (int $kb) => UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('a', $kb * 1024)."\n%%EOF\n");
        // Only meaningful where PHP itself allows more than the school limit.
        $this->assertSame(10 * 1024 * 1024, ExamSettings::DEFAULT_MAX_BYTES);
        Setting::create(['key' => 'examinations.max_file_bytes', 'value' => '20480']);

        $this->send(['file' => $big(40)])->assertSessionHasErrors('file');
        $this->send(['file' => $big(5)])->assertSessionHasNoErrors();
    }

    public function test_a_request_bigger_than_php_allows_comes_back_to_the_form(): void
    {
        $this->call('POST', '/exams', [], [], [], ['CONTENT_LENGTH' => (string) (1024 ** 3 * 2)])->assertRedirect('/exams/create?too_large=1');
    }

    public function test_the_stored_name_is_random_and_the_display_name_is_cleaned(): void
    {
        $this->send(['file' => $this->pdf('..\\..\\évil/../naïve <paper>.pdf')])->assertSessionHasNoErrors();

        $paper = ExaminationSubmission::firstOrFail();
        $this->assertStringNotContainsString('..', $paper->file_path.$paper->original_filename);
        $this->assertStringNotContainsString('/', $paper->original_filename);
        $this->assertStringNotContainsString('<', $paper->original_filename);
        $this->assertStringEndsWith('.pdf', $paper->original_filename);
    }

    public function test_copies_and_needed_by_are_required_and_copies_stay_between_one_and_the_setting(): void
    {
        $this->send(['copies_required' => 0])->assertSessionHasErrors('copies_required');
        $this->send(['copies_required' => 401])->assertSessionHasErrors('copies_required');
        $this->send(['needed_by' => ''])->assertSessionHasErrors('needed_by');
        Setting::create(['key' => 'examinations.max_copies', 'value' => '50']);
        $this->send(['copies_required' => 51])->assertSessionHasErrors('copies_required');
        $this->send(['copies_required' => 50, 'needed_by' => now()->subDay()->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_a_deactivated_teacher_is_refused(): void
    {
        $this->teacher->forceFill(['is_active' => false])->save();

        $this->send();
        $this->assertNothingStored();
    }

    public function test_the_teacher_changes_copies_only_until_a_reviewer_decides(): void
    {
        $this->send()->assertSessionHasNoErrors();
        $paper = ExaminationSubmission::firstOrFail();

        $this->actingAs($this->teacher)->put(route('exams.copies', $paper), ['copies_required' => 45])->assertSessionHasNoErrors();
        $this->assertSame(45, $paper->refresh()->copies_required);
        $this->actingAs($this->teacher)->put(route('exams.copies', $paper), ['copies_required' => 401])->assertSessionHasErrors('copies_required');

        $paper->update(['status' => 'approved']);
        $this->actingAs($this->teacher)->put(route('exams.copies', $paper), ['copies_required' => 2])->assertSessionHasErrors('copies_required');
        $this->assertSame(45, $paper->refresh()->copies_required);
        $this->actingAs($this->makeUser('assistant_teacher', 'igcse'))->put(route('exams.copies', $paper), ['copies_required' => 2])->assertForbidden();
    }

    public function test_a_failed_write_or_a_failed_save_leaves_neither_a_row_nor_a_file(): void
    {
        ExaminationSubmission::creating(fn () => throw new \RuntimeException('database down'));
        $this->send()->assertStatus(500);
        $this->assertNothingStored();
        ExaminationSubmission::flushEventListeners();

        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('put')->once()->andReturnFalse();
        $disk->shouldReceive('delete');
        Storage::set('private', $disk);
        $this->send()->assertSessionHasErrors('file');
        $this->assertSame(0, ExaminationSubmission::count());
    }

    public function test_a_failing_listener_does_not_delete_the_file_of_a_saved_paper(): void
    {
        Event::listen(ExamSubmitted::class, fn () => throw new \RuntimeException('mail down'));

        $this->send()->assertStatus(500);

        Storage::disk('private')->assertExists(ExaminationSubmission::firstOrFail()->file_path);
    }

    public function test_an_inactive_class_is_refused_and_not_offered(): void
    {
        $this->y10->update(['is_active' => false]);

        $this->send()->assertSessionHasErrors('subject_id');
        $this->actingAs($this->teacher)->get(route('exams.create'))->assertInertia(fn (AssertableInertia $p) => $p->where('pairs', []));
        $this->assertNothingStored();
    }

    public function test_a_teacher_sees_the_countdown_of_open_windows_of_their_own_sections_only(): void
    {
        $this->windowFor('primary');

        $this->actingAs($this->teacher)->get(route('exams.index'))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('windows', 1)->where('windows.0.id', $this->window->id)->where('windows.0.countdown', fn (string $c) => str_starts_with($c, 'Closes in ')));
    }

    public function test_a_head_needs_a_teaching_role_as_well_as_the_assignment(): void
    {
        $head = $this->makeUser('head_of_secondary', 'igcse');
        $this->assignTeacher($head, $this->y10, $this->physics);
        $this->send(as: $head)->assertForbidden();

        $head->assignRole('subject_teacher');
        $this->send(as: $head->fresh())->assertSessionHasNoErrors();
    }
}
