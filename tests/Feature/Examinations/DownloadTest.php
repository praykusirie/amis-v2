<?php

namespace Tests\Feature\Examinations;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ExamWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R12, R21, R22: who may open and download a paper, the response headers, the download log. */
class DownloadTest extends TestCase
{
    use ExamWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private Subject $physics;

    private User $teacher;

    private ExaminationSubmission $paper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->y10 = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
        $this->paper = $this->paperFor($this->y10, $this->physics->id, $this->teacher->id, ['original_filename' => 'Paper one.pdf']);
        Storage::disk('private')->put($this->paper->file_path, "%PDF-1.4\n%%EOF\n");
    }

    private function reviewer(string ...$sections): User
    {
        $user = $this->makeUser('deputy_upper_secondary', ...$sections);
        $user->assignRole('exam_reviewer');

        return $user;
    }

    private function mayOpen(User $user, int $status): void
    {
        $this->actingAs($user)->get(route('exams.show', $this->paper))->assertStatus($status);
        $this->actingAs($user)->get(route('exams.download', $this->paper))->assertStatus($status);
    }

    public function test_the_submitter_downloads_and_it_is_logged_with_ids_only(): void
    {
        $response = $this->actingAs($this->teacher)->get(route('exams.download', $this->paper))->assertOk();

        $response->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $row = DB::table('audit_events')->where('action', 'examinations.downloaded')->first();
        $this->assertSame([$this->teacher->id, (string) $this->paper->id], [(int) $row->actor_id, $row->entity_id]);
        $this->assertStringNotContainsString('Paper one', (string) json_encode($row));
    }

    public function test_a_submitter_who_no_longer_submits_papers_loses_them(): void
    {
        $this->teacher->syncRoles(['accountant']);

        $this->mayOpen($this->teacher->fresh(), 403);
    }

    public function test_reviewers_and_coordinators_see_only_their_sections(): void
    {
        $this->mayOpen($this->reviewer('igcse'), 200);
        $this->mayOpen($this->reviewer('a_level'), 404);
        $head = $this->makeUser('head_of_primary', 'primary', 'early_years');
        $this->mayOpen($head, 404);

        // Not approved yet: nothing for the printer. Once approved, the printer of that section may open it.
        $printer = $this->makeUser('print_coordinator', 'igcse');
        $this->mayOpen($printer, 404);
        $this->paper->update(['status' => 'approved']);
        $this->mayOpen($printer, 200);
        $this->mayOpen($this->makeUser('print_coordinator', 'primary'), 404);
        $this->paper->update(['status' => 'rejected']);
        $this->mayOpen($printer, 404);
    }

    public function test_the_head_of_primary_reviews_primary_papers_without_an_add_on_role(): void
    {
        $y3 = $this->classOf('Year 3');
        $paper = $this->paperFor($y3, $this->makeSubject('Maths', 'primary')->id, $this->teacher->id);
        Storage::disk('private')->put($paper->file_path, '%PDF-1.4');

        $this->actingAs($this->makeUser('head_of_primary', 'primary'))->get(route('exams.download', $paper))->assertOk();
        $this->actingAs($this->makeUser('head_of_secondary', 'igcse'))->get(route('exams.download', $paper))->assertForbidden();
    }

    public function test_admins_open_every_paper(): void
    {
        $this->mayOpen($this->makeUser('admin'), 200);
        $this->mayOpen($this->makeUser('super_admin'), 200);
    }

    public function test_others_are_403_and_a_guessed_uuid_is_404(): void
    {
        foreach (['subject_teacher', 'assistant_teacher', 'head_of_secondary', 'admission_officer', 'accountant', 'parent'] as $role) {
            $this->mayOpen($this->makeUser($role, 'igcse'), 403);
        }
        $this->actingAs($this->teacher)->get(route('exams.download', (string) Str::uuid()))->assertNotFound();
        $this->assertSame(0, DB::table('audit_events')->where('action', 'examinations.downloaded')->count());
    }

    public function test_no_file_path_reaches_the_page_and_only_an_admin_sees_the_download_log(): void
    {
        $this->actingAs($this->teacher)->get(route('exams.download', $this->paper))->assertOk();

        $this->actingAs($this->teacher)->get(route('exams.show', $this->paper))->assertInertia(function (AssertableInertia $p) {
            $p->component('examinations/show')->where('downloads', null);
            $this->assertStringNotContainsString($this->paper->file_path, (string) json_encode($p->toArray()['props']));
        });
        $this->actingAs($this->makeUser('admin'))->get(route('exams.show', $this->paper))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('downloads', 1)->where('downloads.0.name', $this->teacher->name));
    }

    public function test_the_list_shows_a_teacher_only_their_own_papers(): void
    {
        $this->paperFor($this->y10, $this->physics->id, $this->makeUser('subject_teacher')->id);

        $this->actingAs($this->teacher)->get(route('exams.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('examinations/index')->has('papers.data', 1)->where('papers.data.0.uuid', $this->paper->uuid));
        $this->actingAs($this->makeUser('admin'))->get(route('exams.index'))->assertInertia(fn (AssertableInertia $p) => $p->has('papers.data', 2));
    }
}
