<?php

namespace Tests\Feature\Examinations;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Support\AllowedNavigation;
use App\Modules\Examinations\Events\PaperPrinted;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Imports\Jobs\CommitStaffImportJob;
use App\Modules\Imports\Jobs\ValidateStaffImportJob;
use App\Modules\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ExamWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R17-R20: the print queue, who sees which jobs, mark printed once, reprint and copies. */
class PrintQueueTest extends TestCase
{
    use ExamWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private SchoolClass $y5;

    private Subject $physics;

    private Subject $maths;

    private User $teacher;

    /** Has the secondary sections and was also given the primary ones: sees everything. */
    private User $secondary;

    private User $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        Storage::fake('private');
        $this->y10 = $this->classOf('Year 10');
        $this->y5 = $this->classOf('Year 5');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->maths = $this->makeSubject('Maths', 'primary');
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->secondary = $this->makeUser('print_coordinator', 'igcse');
        $this->secondary->sections()->attach($this->y5->yearGroup->section_id);
        $this->primary = $this->makeUser('print_coordinator', 'primary');
    }

    private function job(array $over = [], bool $inPrimary = false): ExaminationSubmission
    {
        $paper = $this->paperFor($inPrimary ? $this->y5 : $this->y10, $inPrimary ? $this->maths->id : $this->physics->id, $this->teacher->id, $over + ['status' => 'approved']);
        Storage::disk('private')->put($paper->file_path, 'x');

        return $paper;
    }

    /** @param  list<ExaminationSubmission>  $papers */
    private function mark(array $papers, ?User $as = null, ?int $copies = null): TestResponse
    {
        return $this->actingAs($as ?? $this->secondary)->post(route('exams.print.mark'), [
            'items' => array_map(fn (ExaminationSubmission $p) => ['uuid' => $p->uuid, 'copies_printed' => $copies ?? $p->copies_required], $papers),
        ]);
    }

    public function test_the_queue_is_sorted_by_needed_by_and_each_coordinator_sees_their_sections(): void
    {
        $late = $this->job(['needed_by' => now()->addDays(9)->toDateString()]);
        $soon = $this->job(['needed_by' => now()->addDay()->toDateString()], inPrimary: true);
        $this->job(['status' => 'submitted']);
        $this->job(['status' => 'rejected']);

        $this->actingAs($this->secondary)->get(route('exams.print'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('examinations/print')->has('papers.data', 2)->where('papers.data.0.uuid', $soon->uuid)->where('papers.data.1.uuid', $late->uuid)
            ->has('sections', 2)->where('counts.waiting', 2));
        $this->actingAs($this->secondary)->get(route('exams.print', ['section' => $this->y10->yearGroup->section_id]))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('papers.data', 1)->where('papers.data.0.uuid', $late->uuid));
        $this->actingAs($this->primary)->get(route('exams.print'))->assertInertia(fn (AssertableInertia $p) => $p->has('papers.data', 1)->where('papers.data.0.uuid', $soon->uuid));
        $this->actingAs($this->primary)->get(route('exams.print', ['section' => $this->y10->yearGroup->section_id]))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('papers.data', 0));
    }

    public function test_the_primary_coordinator_gets_404_for_a_secondary_job_everywhere(): void
    {
        $paper = $this->job();
        $done = $this->job(['status' => 'printed', 'print_count' => 1]);

        $this->actingAs($this->primary)->get(route('exams.show', $paper))->assertNotFound();
        $this->actingAs($this->primary)->get(route('exams.download', $paper))->assertNotFound();
        $this->mark([$paper], $this->primary)->assertNotFound();
        $this->actingAs($this->primary)->post(route('exams.print.reprint', $done))->assertNotFound();
        $this->actingAs($this->primary)->put(route('exams.print.copies', $paper), ['copies_required' => 5])->assertNotFound();
        $this->assertSame(['approved', 10, 1], [$paper->fresh()->status, $paper->fresh()->copies_required, $done->fresh()->print_count]);
    }

    public function test_the_secondary_coordinator_prints_a_primary_job_once(): void
    {
        Event::fake([PaperPrinted::class]);
        $paper = $this->job(inPrimary: true);

        $this->mark([$paper], copies: 7)->assertSessionHasNoErrors();
        $this->mark([$paper], $this->primary)->assertSessionHasErrors(['print' => "\"{$paper->title}\" was already printed by {$this->secondary->name}."]);

        $paper->refresh();
        $this->assertSame(['printed', 1, 7, 10, $this->secondary->id], [$paper->status, $paper->print_count, $paper->copies_printed, $paper->copies_required, $paper->printed_by]);
        $this->assertNotNull($paper->printed_at);
        $this->assertNotNull($paper->print_batch);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'examinations.printed')->count());
        Event::assertDispatchedTimes(PaperPrinted::class, 1);
    }

    public function test_a_batch_of_five_is_printed_together_and_counts_once_each(): void
    {
        $jobs = [$this->job(), $this->job(), $this->job(), $this->job(inPrimary: true), $this->job(inPrimary: true)];

        $this->mark($jobs)->assertSessionHasNoErrors();
        $this->mark($jobs)->assertSessionHasErrors('print');

        $rows = ExaminationSubmission::whereKey(array_column($jobs, 'id'))->get();
        $this->assertSame([1, 1, 1, 1, 1], $rows->pluck('print_count')->all());
        $this->assertCount(1, $rows->pluck('print_batch')->unique());
    }

    public function test_a_batch_with_one_job_that_may_not_be_printed_changes_nothing(): void
    {
        $mine = $this->job(inPrimary: true);
        $foreign = $this->job();
        $this->mark([$mine, $foreign], $this->primary)->assertNotFound();

        $waiting = $this->job(['status' => 'submitted']);
        $rejected = $this->job(['status' => 'rejected']);
        $this->mark([$mine, $waiting])->assertSessionHasErrors('print');
        $this->mark([$rejected])->assertSessionHasErrors('print');

        $this->assertSame(['approved', 0], [$mine->fresh()->status, $mine->fresh()->print_count]);
        $this->assertSame('submitted', $waiting->fresh()->status);
    }

    public function test_reprint_adds_one_and_keeps_the_first_printer(): void
    {
        $paper = $this->job();
        $this->actingAs($this->secondary)->post(route('exams.print.reprint', $paper))->assertSessionHasErrors('print');
        $this->mark([$paper])->assertSessionHasNoErrors();
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('exams.print.reprint', $paper))->assertSessionHasNoErrors();

        $paper->refresh();
        $this->assertSame(['printed', 2, $this->secondary->id], [$paper->status, $paper->print_count, $paper->printed_by]);
        $this->assertSame($admin->id, (int) DB::table('audit_events')->where('action', 'examinations.reprinted')->value('actor_id'));
    }

    public function test_only_the_coordinator_side_changes_copies_and_only_before_printing(): void
    {
        $paper = $this->job();

        $this->actingAs($this->secondary)->put(route('exams.print.copies', $paper), ['copies_required' => 401])->assertSessionHasErrors('copies_required');
        $this->actingAs($this->secondary)->put(route('exams.print.copies', $paper), ['copies_required' => 25])->assertSessionHasNoErrors();
        $this->assertSame(25, $paper->fresh()->copies_required);
        $this->assertNotNull(DB::table('audit_events')->where('action', 'examinations.copies_changed')->first());

        $this->actingAs($this->teacher)->put(route('exams.print.copies', $paper), ['copies_required' => 1])->assertForbidden();
        $this->actingAs($this->teacher)->put(route('exams.copies', $paper), ['copies_required' => 1])->assertSessionHasErrors('copies_required');
        $this->mark([$paper]);
        $this->actingAs($this->secondary)->put(route('exams.print.copies', $paper), ['copies_required' => 3])->assertSessionHasErrors('copies_required');
        $this->assertSame(25, $paper->fresh()->copies_required);
    }

    public function test_teachers_reviewers_office_roles_and_parents_cannot_print(): void
    {
        $paper = $this->job();
        foreach (['subject_teacher', 'exam_reviewer', 'head_of_secondary', 'admission_officer', 'accountant', 'parent'] as $role) {
            $user = $this->makeUser($role, 'igcse');
            $this->actingAs($user)->get(route('exams.print'))->assertForbidden();
            $this->mark([$paper], $user)->assertForbidden();
        }
        $this->secondary->forceFill(['is_active' => false])->save();
        $this->mark([$paper]);

        $this->assertSame('approved', $paper->fresh()->status);
    }

    public function test_the_coordinator_sees_who_collects_but_not_the_review_email_or_file_name(): void
    {
        $reviewer = $this->makeUser('exam_reviewer', 'igcse');
        $first = $this->job(['status' => 'rejected']);
        $paper = $this->job(['reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'reviewer_comment' => 'Zebra remark', 'printing_instructions' => 'Stapled', 'revision_of' => $first->id]);

        $response = $this->actingAs($this->secondary)->get(route('exams.show', $paper));
        $response->assertInertia(fn (AssertableInertia $p) => $p->where('paper.instructions', 'Stapled')->where('paper.copies', 10)
            ->where('paper.comment', null)->where('paper.reviewed_by', null)->where('paper.submitted_by', $this->teacher->name)->where('paper.file_name', null)->where('paper.replaces', null));
        $this->assertStringNotContainsString('Zebra', (string) $response->getContent());

        $queue = $this->actingAs($this->secondary)->get(route('exams.print'));
        $queue->assertInertia(fn (AssertableInertia $p) => $p->where('papers.data.0.teacher', $this->teacher->name));
        foreach (['Zebra', $reviewer->name, $this->teacher->email, $paper->original_filename] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $queue->getContent());
            $this->assertStringNotContainsString($secret, (string) $response->getContent());
        }
        $this->actingAs($reviewer)->get(route('exams.show', $paper))->assertInertia(fn (AssertableInertia $p) => $p->where('paper.comment', 'Zebra remark'));
    }

    public function test_a_former_teacher_now_coordinator_does_not_read_their_old_review(): void
    {
        $paper = $this->job(['submitted_by' => $this->secondary->id, 'reviewer_comment' => 'Zebra remark']);

        $this->actingAs($this->secondary)->get(route('exams.show', $paper))->assertInertia(fn (AssertableInertia $p) => $p->where('paper.comment', null));
    }

    public function test_the_downloaded_name_does_not_tell_a_coordinator_who_sent_it(): void
    {
        $paper = $this->job(['original_filename' => 'Zebra Teacher final.pdf']);

        $coordinator = $this->actingAs($this->secondary)->get(route('exams.download', $paper))->assertOk()->headers->get('content-disposition');
        $this->assertStringNotContainsString('Zebra', (string) $coordinator);
        $own = $this->actingAs($this->teacher)->get(route('exams.download', $paper))->assertOk()->headers->get('content-disposition');
        $this->assertStringContainsString('Zebra', (string) $own);
    }

    public function test_an_upper_case_job_id_is_marked_not_crashed(): void
    {
        $paper = $this->job();

        $this->actingAs($this->secondary)->post(route('exams.print.mark'), ['items' => [['uuid' => strtoupper($paper->uuid), 'copies_printed' => 4]]])->assertSessionHasNoErrors();
        $this->assertSame(['printed', 4], [$paper->fresh()->status, $paper->fresh()->copies_printed]);
    }

    public function test_a_page_past_the_end_goes_back_to_the_last_one(): void
    {
        $this->job();

        $this->actingAs($this->secondary)->get(route('exams.print', ['page' => 2]))->assertRedirect(route('exams.print', ['page' => 1]));
    }

    public function test_the_message_survives_the_step_back_to_the_last_page(): void
    {
        $paper = $this->job();
        $page = route('exams.print', ['page' => 2]);
        $send = fn () => $this->actingAs($this->secondary)->from($page)->followingRedirects()->post(route('exams.print.mark'), [
            'items' => [['uuid' => $paper->uuid, 'copies_printed' => 10]],
        ]);

        $send()->assertInertia(fn (AssertableInertia $p) => $p->where('flash.message', 'Marked as printed.'));
        $send()->assertInertia(fn (AssertableInertia $p) => $p->where('errors.print', "\"{$paper->title}\" was already printed by {$this->secondary->name}."));
    }

    /** The owner's way to give the secondary coordinator the primary sections: a staff import that lists every section. */
    public function test_a_staff_import_listing_every_section_gives_a_coordinator_both(): void
    {
        Storage::disk('private')->put('imports/staff.csv', "email,sections\n{$this->primary->email},\"primary;igcse\"\n");
        $admin = $this->makeUser('admin');
        $import = Import::factory()->create([
            'type' => 'staff', 'user_id' => $admin->id, 'stored_path' => 'imports/staff.csv',
            'options' => ['send_now' => false, 'update_roles' => true, 'reason' => 'Coordinator covers both'],
        ]);

        (new ValidateStaffImportJob($import->id, $admin->id))->handle();
        (new CommitStaffImportJob($import->id, $admin->id))->handle();

        $this->assertEqualsCanonicalizing(['primary', 'igcse'], $this->primary->sections()->pluck('code')->all());
        $this->assertTrue($this->primary->fresh()->hasRole('print_coordinator'));
        $this->assertSame([$this->primary->name, true], [$this->primary->fresh()->name, $this->primary->fresh()->is_active]);
        $this->actingAs($this->primary->fresh())->get(route('exams.show', $this->job()))->assertOk();
    }

    public function test_back_leads_to_the_queue_only_for_jobs_that_can_be_in_it_and_both_copy_numbers_show(): void
    {
        $admin = $this->makeUser('admin');
        $rejected = $this->job(['status' => 'rejected']);
        $printed = $this->job(['status' => 'printed', 'copies_printed' => 8]);

        $this->actingAs($admin)->get(route('exams.show', $rejected))->assertInertia(fn (AssertableInertia $p) => $p->where('back.href', '/exams/review'));
        $this->actingAs($admin)->get(route('exams.show', $printed))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('back.href', '/exams/print')->where('paper.copies', 10)->where('paper.copies_printed', 8));
    }

    public function test_a_coordinator_who_also_teaches_still_gets_the_print_cards(): void
    {
        $this->job();
        $this->secondary->assignRole('subject_teacher');

        $this->actingAs($this->secondary)->get('/dashboard')->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'teacher')
            ->loadDeferredProps('printing', fn (AssertableInertia $d) => $d->where('print_cards.0.value', '1')));
    }

    public function test_the_home_page_and_menu_show_the_coordinator_their_queue(): void
    {
        $this->job(['needed_by' => now()->subDays(2)->toDateString()]);
        $this->job(inPrimary: true);

        $cards = fn (User $user) => $this->actingAs($user)->get('/dashboard')->assertInertia(fn (AssertableInertia $p) => $p->where('kind', 'plain')
            ->loadDeferredProps(fn (AssertableInertia $d) => $d->where('print_cards.0.value', $user->is($this->primary) ? '1' : '2')->where('print_cards.1.value', $user->is($this->primary) ? '0' : '1')));
        $cards($this->secondary);
        $cards($this->primary);
        $this->assertNotContains('exams.print', (new AllowedNavigation)->deniedFor($this->secondary));
    }
}
