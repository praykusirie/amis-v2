<?php

namespace Tests\Feature\Homework;

use App\Models\User;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Homework\Actions\CreateHomeworkAction;
use App\Modules\Homework\Exceptions\HomeworkException;
use App\Modules\Homework\Models\HomeworkAttachment;
use App\Modules\Homework\Models\HomeworkPost;
use App\Modules\Homework\Support\HomeworkLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** 8b: posting, the upload checks (extension, content type, size, count, macros, names), editing with a file, the too-big-request message. */
class HomeworkUploadTest extends TestCase
{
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
        $this->teacher = $this->makeUser('subject_teacher');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
    }

    private function body(array $over = []): array
    {
        return $over + ['class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'kind' => 'homework', 'title' => 'Forces worksheet', 'instructions' => '- page 4', 'due_date' => now()->addDays(3)->toDateString()];
    }

    private function send(array $over = []): TestResponse
    {
        return $this->actingAs($this->teacher)->post(route('homework.store'), $this->body($over));
    }

    public function test_a_teacher_posts_with_a_file_and_the_term_comes_from_the_level(): void
    {
        $this->send(['files' => [$this->pdf('Forces notes.pdf')]])->assertSessionHasNoErrors()->assertRedirect();

        $post = HomeworkPost::firstOrFail();
        $att = HomeworkAttachment::firstOrFail();
        $this->assertSame([$this->term->term_id, 'active'], [$post->term_id, $post->status]);
        $this->assertSame(['Forces notes.pdf', 'application/pdf', 'pdf'], [$att->display_name, $att->mime, $att->ext]);
        $this->assertMatchesRegularExpression('#^homework/\d+/[0-9a-f-]{36}/[0-9a-f-]{36}\.pdf$#', $att->stored_path);
        $this->assertStringNotContainsString('Forces', $att->stored_path);
        Storage::disk('private')->assertExists($att->stored_path);
    }

    public function test_the_audit_holds_ids_and_counts_never_titles_or_file_names(): void
    {
        $this->send(['files' => [$this->pdf('Secret name.pdf')], 'title' => 'Secret title'])->assertSessionHasNoErrors();

        $row = DB::table('audit_events')->where('action', 'homework.posted')->first();
        $this->assertStringNotContainsString('Secret', json_encode($row));
        $this->assertSame(1, json_decode($row->after_json, true)['attachments']);
    }

    public function test_homework_needs_a_due_date_but_a_worksheet_does_not_and_a_past_date_is_allowed(): void
    {
        $this->send(['due_date' => null])->assertSessionHasErrors('due_date');
        $this->send(['kind' => 'worksheet', 'due_date' => null])->assertSessionHasNoErrors();
        $this->send(['due_date' => now()->subDays(5)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(2, HomeworkPost::count());
    }

    public function test_the_action_also_refuses_homework_without_a_due_date(): void
    {
        $this->expectException(HomeworkException::class);
        app(CreateHomeworkAction::class)->execute($this->teacher, ['class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'kind' => 'homework', 'title' => 'x'], []);
    }

    public function test_a_right_extension_with_the_wrong_content_is_refused(): void
    {
        $this->send(['files' => [UploadedFile::fake()->createWithContent('fake.pdf', 'just some text, not a pdf')]])->assertSessionHasErrors('files.0');
        $this->assertSame([0, 0], [HomeworkPost::count(), HomeworkAttachment::count()]);
    }

    public function test_a_right_content_with_a_wrong_extension_is_refused(): void
    {
        foreach (['real.txt', 'real.exe', 'real.svg', 'real.zip'] as $name) {
            $this->send(['files' => [UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF\n")]])->assertSessionHasErrors('files.0');
        }
        $this->assertSame(0, HomeworkPost::count());
    }

    public function test_an_svg_renamed_pdf_is_refused_in_the_request_and_again_in_the_action(): void
    {
        $svg = fn () => UploadedFile::fake()->createWithContent('logo.pdf', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->send(['files' => [$svg()]])->assertSessionHasErrors('files.0');

        try {
            app(CreateHomeworkAction::class)->execute($this->teacher, $this->body(), [$svg()]);
            $this->fail('the action accepted an SVG named .pdf');
        } catch (HomeworkException) {
            $this->assertSame(0, HomeworkPost::count());
            $this->assertSame([], Storage::disk('private')->allFiles());
        }
    }

    public function test_a_macro_enabled_workbook_renamed_xlsx_is_refused_and_a_clean_one_is_kept(): void
    {
        $this->send(['files' => [$this->office('budget.xlsx', 'xl/', ['xl/vbaProject.bin'])]])->assertSessionHasErrors('files.0');
        $this->send(['files' => [$this->office('budget.xlsx', 'xl/')]])->assertSessionHasNoErrors();
        $this->assertSame(1, HomeworkAttachment::count());
    }

    public function test_every_allowed_type_is_accepted(): void
    {
        $files = [$this->pdf(), $this->png(), $this->jpg(), $this->office('a.docx', 'word/'), $this->office('b.pptx', 'ppt/')];
        $this->send(['files' => $files])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['pdf', 'png', 'jpg', 'docx', 'pptx'], HomeworkAttachment::pluck('ext')->all());
    }

    public function test_an_oversize_file_and_a_sixth_file_are_refused(): void
    {
        $this->send(['files' => [UploadedFile::fake()->create('big.pdf', 6000)]])->assertSessionHasErrors('files.0');
        $this->send(['files' => array_map(fn ($i) => $this->pdf("f{$i}.pdf"), range(1, 6))])->assertSessionHasErrors('files');
        $this->assertSame(0, HomeworkPost::count());
    }

    public function test_a_filename_with_path_parts_is_cleaned_and_never_used_on_disk(): void
    {
        $this->send(['files' => [$this->pdf('..\\..\\evil name.pdf')]])->assertSessionHasNoErrors();

        $att = HomeworkAttachment::firstOrFail();
        $this->assertSame('evil name.pdf', $att->display_name);
        $this->assertStringStartsWith('homework/', $att->stored_path);
        $this->assertStringNotContainsString('evil', $att->stored_path);
    }

    public function test_the_same_file_twice_makes_two_independent_files_with_random_names(): void
    {
        $this->send(['files' => [$this->pdf('same.pdf'), $this->pdf('same.pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(2, HomeworkAttachment::pluck('stored_path')->unique()->count());
    }

    public function test_with_no_open_term_for_the_level_the_post_is_refused_with_a_clear_message(): void
    {
        CurrentLevelTerm::where('level', 'secondary')->delete();

        $this->send()->assertSessionHasErrors('form');
        $this->assertStringContainsString('No term is open', session('errors')->first('form'));
        $this->assertSame(0, HomeworkPost::count());
    }

    public function test_an_update_that_adds_a_file_goes_through_post_with_method_put(): void
    {
        $this->send(['files' => [$this->pdf('one.pdf')]]);
        $post = HomeworkPost::firstOrFail();

        $this->actingAs($this->teacher)->post(route('homework.update', $post), ['_method' => 'PUT', 'version' => 1, 'kind' => 'homework', 'title' => 'New title', 'due_date' => now()->addDay()->toDateString(), 'files' => [$this->png('two.png')]])
            ->assertSessionHasNoErrors();

        $post->refresh();
        $this->assertSame(['New title', 2], [$post->title, $post->version]);
        $this->assertSame(2, $post->attachments()->count());
        $this->assertStringNotContainsString('New title', json_encode(DB::table('audit_events')->where('action', 'homework.updated')->first()));
    }

    public function test_detaching_keeps_the_file_on_disk_and_hides_it(): void
    {
        $this->send(['files' => [$this->pdf('one.pdf')]]);
        $post = HomeworkPost::firstOrFail();
        $att = HomeworkAttachment::firstOrFail();

        $this->actingAs($this->teacher)->post(route('homework.update', $post), ['_method' => 'PUT', 'version' => 1, 'kind' => 'homework', 'title' => $post->title, 'due_date' => now()->addDay()->toDateString(), 'detach' => [$att->uuid]])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $post->attachments()->count());
        Storage::disk('private')->assertExists($att->stored_path);
    }

    public function test_a_stale_version_and_a_withdrawn_post_cannot_be_edited(): void
    {
        $this->send();
        $post = HomeworkPost::firstOrFail();
        $edit = fn (int $v) => $this->actingAs($this->teacher)->post(route('homework.update', $post), ['_method' => 'PUT', 'version' => $v, 'kind' => 'homework', 'title' => 'T2', 'due_date' => now()->addDay()->toDateString()]);

        $edit(1)->assertSessionHasNoErrors();
        $edit(1)->assertSessionHasErrors('form');
        $post->refresh()->forceFill(['status' => 'withdrawn'])->save();
        $edit($post->version)->assertSessionHasErrors('form');
    }

    public function test_a_failed_upload_leaves_no_post_and_no_files(): void
    {
        $this->send(['files' => [$this->pdf('ok.pdf'), UploadedFile::fake()->createWithContent('bad.pdf', 'text')]])->assertSessionHasErrors('files.1');
        $this->assertSame([0, []], [HomeworkPost::count(), Storage::disk('private')->allFiles()]);
    }

    public function test_the_limits_line_reports_the_real_server_values(): void
    {
        $d = HomeworkLimits::describe();
        $this->assertLessThanOrEqual(5.0, (float) $d['per_file_mb']);
        $this->assertLessThanOrEqual(15.0, (float) $d['per_post_mb']);
        $this->assertStringContainsString("up to {$d['per_file_mb']} MB per file and {$d['per_post_mb']} MB per post", $d['text']);
        ini_set('memory_limit', '1024M');
        $this->assertSame(1024 * 1048576, HomeworkLimits::ini('memory_limit'));
    }

    public function test_a_whole_request_over_post_max_size_redirects_to_the_form_with_a_flag_not_a_validation_error(): void
    {
        $this->actingAs($this->teacher)->withServerVariables(['CONTENT_LENGTH' => (string) (1024 ** 4)])->post('/homework', [])->assertRedirect('/homework/create?too_large=1');
    }

    public function test_the_edit_form_gets_the_same_redirect(): void
    {
        $post = $this->postFor($this->y10, $this->physics, $this->teacher);
        $this->actingAs($this->teacher)->withServerVariables(['CONTENT_LENGTH' => (string) (1024 ** 4)])->post("/homework/{$post->uuid}", [])->assertRedirect("/homework/{$post->uuid}/edit?too_large=1");
    }

    public function test_the_form_shows_the_too_large_message_with_the_real_server_limits(): void
    {
        $page = $this->actingAs($this->teacher)->get('/homework/create?too_large=1')->assertOk()->viewData('page')['props'];

        $this->assertTrue($page['too_large']);
        $this->assertStringContainsString('MB per file', $page['limits']['text']);
        $this->assertStringContainsString('too big', HomeworkLimits::tooLargeMessage());
    }
}
