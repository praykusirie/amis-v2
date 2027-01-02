<?php

namespace Tests\Feature\Examinations;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\TeacherAssignment;
use App\Modules\Examinations\Events\ExcuseDecided;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ExamWorld;
use Tests\Support\HomeworkWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R14-R16: sending a rejected paper again, excuses for late papers, and one excuse for one paper. */
class LateAndRevisionTest extends TestCase
{
    use ExamWorld;
    use HomeworkWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private Subject $physics;

    private User $teacher;

    private User $reviewer;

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
        $this->reviewer = $this->makeUser('exam_reviewer', 'igcse');
        $this->window = $this->windowFor('igcse');
    }

    private function fields(array $over = []): array
    {
        return $over + ['title' => 'Paper', 'copies_required' => 30, 'needed_by' => now()->addWeek()->toDateString(), 'file' => $this->pdf('paper.pdf')];
    }

    private function send(array $over = []): TestResponse
    {
        return $this->actingAs($this->teacher)->post(route('exams.store'), $this->fields($over + ['window_id' => $this->window->id, 'class_id' => $this->y10->id, 'subject_id' => $this->physics->id]));
    }

    private function resubmit(ExaminationSubmission $paper, ?User $as = null, array $over = []): TestResponse
    {
        return $this->actingAs($as ?? $this->teacher)->post(route('exams.resubmit.store', $paper), $this->fields($over));
    }

    private function rejected(array $over = []): ExaminationSubmission
    {
        return $this->paperFor($this->y10, $this->physics->id, $this->teacher->id, $over + ['status' => 'rejected', 'window_id' => $this->window->id]);
    }

    private function closeWindow(): void
    {
        $this->window->update(['status' => 'closed']);
    }

    private function latest(): ExaminationSubmission
    {
        return ExaminationSubmission::latest('id')->firstOrFail();
    }

    public function test_the_chain_a_a2_a3_leaves_only_a3_to_print(): void
    {
        $this->send()->assertSessionHasNoErrors();
        $a = $this->latest();
        $this->actingAs($this->reviewer)->post(route('exams.review.decide', $a), ['decision' => 'rejected', 'comment' => 'One']);
        $this->resubmit($a)->assertSessionHasNoErrors()->assertRedirect();
        $a2 = $this->latest();
        $this->actingAs($this->reviewer)->post(route('exams.review.decide', $a2), ['decision' => 'rejected', 'comment' => 'Two']);
        $this->resubmit($a2)->assertSessionHasNoErrors();
        $a3 = $this->latest();
        $this->actingAs($this->reviewer)->post(route('exams.review.decide', $a3), ['decision' => 'approved']);

        $this->assertSame([null, $a->id, $a2->id], [$a->revision_of, $a2->revision_of, $a3->revision_of]);
        $this->assertSame([$this->window->id, $this->y10->id, $this->physics->id, 'exam'], [$a3->window_id, $a3->class_id, $a3->subject_id, $a3->document_type]);
        $this->assertSame([$a3->id], ExaminationSubmission::where('status', 'approved')->pluck('id')->all());
        $this->assertSame('rejected', $a->fresh()->status);
        $this->resubmit($a)->assertSessionHasErrors('file');
        $this->assertSame(3, ExaminationSubmission::count());
        $this->assertCount(3, Storage::disk('private')->allFiles());
    }

    public function test_only_a_rejected_paper_of_my_own_can_be_sent_again(): void
    {
        $waiting = $this->paperFor($this->y10, $this->physics->id, $this->teacher->id, ['window_id' => $this->window->id]);
        $this->resubmit($waiting)->assertSessionHasErrors('file');

        $rejected = $this->rejected();
        $other = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($other, $this->y10, $this->physics);
        $this->resubmit($rejected, $other)->assertForbidden();
        $this->resubmit($rejected, $this->makeUser('super_admin'))->assertSessionHasErrors('file');
        $this->assertSame(2, ExaminationSubmission::count());
    }

    public function test_the_class_and_window_of_a_resubmission_cannot_be_posted(): void
    {
        $elsewhere = $this->windowFor('igcse');

        $this->resubmit($this->rejected(), over: ['window_id' => $elsewhere->id, 'class_id' => $this->classOf('Year 5')->id])->assertSessionHasNoErrors();

        $this->assertSame([$this->window->id, $this->y10->id], [$this->latest()->window_id, $this->latest()->class_id]);
    }

    public function test_a_paper_first_sent_in_time_can_be_sent_again_after_closing(): void
    {
        $a = $this->rejected();
        $this->closeWindow();

        $this->resubmit($a)->assertSessionHasNoErrors();
        $this->assertNull($this->latest()->excuse_request_id);
    }

    public function test_a_chain_that_started_late_needs_a_new_excuse_after_closing(): void
    {
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved', 'used_at' => now()]);
        $a = $this->rejected(['excuse_request_id' => $excuse->id]);
        $a2 = $this->paperFor($this->y10, $this->physics->id, $this->teacher->id, ['status' => 'rejected', 'window_id' => $this->window->id, 'revision_of' => $a->id]);
        $this->closeWindow();

        $this->resubmit($a2)->assertSessionHasErrors('window_id');

        $new = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved']);
        $this->resubmit($a2)->assertSessionHasNoErrors();
        $this->assertSame($new->id, $this->latest()->excuse_request_id);
    }

    public function test_one_approved_excuse_admits_one_late_paper(): void
    {
        $this->closeWindow();
        $this->send()->assertSessionHasErrors('window_id');
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved']);

        $this->send()->assertSessionHasNoErrors();
        $this->assertSame($excuse->id, $this->latest()->excuse_request_id);
        $this->assertNotNull($excuse->fresh()->used_at);

        $this->send()->assertSessionHasErrors('window_id');
        $this->assertSame(1, ExaminationSubmission::count());
    }

    public function test_an_excuse_counts_only_for_its_own_teacher_class_subject_and_window_once_approved(): void
    {
        $this->closeWindow();
        $other = $this->makeUser('subject_teacher', 'igcse');
        $chemistry = $this->makeSubject('Chemistry', 'igcse');
        $this->excuseFor($this->window, $this->y10, $this->physics->id, $other->id, ['status' => 'approved']);
        $this->excuseFor($this->window, $this->y10, $chemistry->id, $this->teacher->id, ['status' => 'approved']);
        $this->excuseFor($this->windowFor('igcse', ['status' => 'closed']), $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved']);
        $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id);
        $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'rejected']);

        $this->send()->assertSessionHasErrors('window_id');
        $this->assertSame(0, ExaminationSubmission::count());
    }

    public function test_an_excuse_is_not_used_up_by_a_failed_upload_or_an_open_window(): void
    {
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved']);
        $this->send()->assertSessionHasNoErrors();
        $this->assertNull($excuse->fresh()->used_at);

        $this->closeWindow();
        ExaminationSubmission::creating(fn () => throw new \RuntimeException('database down'));
        $this->send()->assertStatus(500);
        ExaminationSubmission::flushEventListeners();
        $this->assertNull($excuse->fresh()->used_at);
    }

    private function ask(?User $as = null, array $over = []): TestResponse
    {
        return $this->actingAs($as ?? $this->teacher)->post(route('exams.excuses.store'), $over + [
            'window_id' => $this->window->id, 'class_id' => $this->y10->id, 'subject_id' => $this->physics->id, 'reason' => 'Secret illness',
        ]);
    }

    public function test_an_excuse_can_be_asked_only_after_closing_and_once_at_a_time(): void
    {
        $this->ask()->assertSessionHasErrors('window_id');
        $this->closeWindow();
        $this->ask(over: ['reason' => ' '])->assertSessionHasErrors('reason');
        $this->ask()->assertSessionHasNoErrors();
        $this->ask()->assertSessionHasErrors('window_id');
        $this->ask($this->makeUser('subject_teacher', 'igcse'))->assertForbidden();

        $excuse = ExaminationExcuseRequest::sole();
        $this->assertSame(['pending', $this->teacher->id, $this->window->term_id], [$excuse->status, $excuse->teacher_id, $excuse->term_id]);
        $row = DB::table('audit_events')->where('action', 'examinations.excuse_requested')->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('Secret', (string) json_encode($row));
    }

    private function answer(ExaminationExcuseRequest $excuse, User $as, string $decision, ?string $note = null): TestResponse
    {
        return $this->actingAs($as)->post(route('exams.excuses.decide', $excuse->id), ['decision' => $decision, 'note' => $note]);
    }

    public function test_a_reviewer_of_the_section_decides_once_and_a_refusal_needs_a_note(): void
    {
        Event::fake([ExcuseDecided::class]);
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id);

        $this->answer($excuse, $this->makeUser('exam_reviewer', 'primary'), 'approved')->assertNotFound();
        $this->answer($excuse, $this->teacher, 'approved')->assertForbidden();
        $this->answer($excuse, $this->reviewer, 'rejected')->assertSessionHasErrors('note');
        $this->answer($excuse, $this->reviewer, 'approved')->assertSessionHasNoErrors();
        $this->answer($excuse, $this->makeUser('admin'), 'rejected', 'No')->assertSessionHasErrors('note');

        $excuse->refresh();
        $this->assertSame(['approved', $this->reviewer->id], [$excuse->status, $excuse->reviewed_by]);
        $this->assertNotNull($excuse->reviewed_at);
        Event::assertDispatchedTimes(ExcuseDecided::class, 1);
        $rows = DB::table('audit_events')->whereIn('action', ['examinations.excuse_approved', 'examinations.excuse_rejected'])->get();
        $this->assertSame(['examinations.excuse_approved'], $rows->pluck('action')->all());
    }

    public function test_nobody_decides_their_own_excuse_not_even_super_admin(): void
    {
        foreach (['super_admin', 'exam_reviewer'] as $role) {
            $user = $this->makeUser($role, 'igcse');
            $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $user->id);

            $response = $this->answer($excuse, $user, 'approved');

            $role === 'super_admin' ? $response->assertSessionHasErrors('note') : $response->assertForbidden();
            $this->assertSame('pending', $excuse->fresh()->status);
        }
    }

    public function test_the_review_page_lists_pending_excuses_and_the_form_offers_an_excused_window(): void
    {
        $this->closeWindow();
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id);
        $this->actingAs($this->reviewer)->get(route('exams.review'))->assertInertia(fn (AssertableInertia $p) => $p->has('excuses', 1)->where('excuses.0.id', $excuse->id));
        $this->actingAs($this->teacher)->get(route('exams.create'))->assertInertia(fn (AssertableInertia $p) => $p->has('windows', 0));

        $this->answer($excuse, $this->reviewer, 'approved');

        $this->actingAs($this->teacher)->get(route('exams.create'))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('windows', 1)->where('windows.0.only', ["{$this->y10->id}:{$this->physics->id}"]));
        $this->actingAs($this->teacher)->get(route('exams.excuses.index'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('examinations/excuses')->has('excuses', 1)->has('windows', 1));
    }

    public function test_the_resubmit_form_is_for_the_submitter_and_an_oversized_post_returns_to_it(): void
    {
        $a = $this->rejected();

        $this->actingAs($this->teacher)->get(route('exams.resubmit', $a))->assertInertia(fn (AssertableInertia $p) => $p->component('examinations/form')->where('resubmit.uuid', $a->uuid));
        $this->actingAs($this->reviewer)->get(route('exams.resubmit', $a))->assertForbidden();
        $this->actingAs($this->teacher)->call('POST', "/exams/{$a->uuid}/resubmit", [], [], [], ['CONTENT_LENGTH' => (string) (1024 ** 3 * 2)])->assertRedirect("/exams/{$a->uuid}/resubmit?too_large=1");
    }

    public function test_a_past_years_window_takes_no_late_request_and_no_resubmission(): void
    {
        $old = $this->windowFor('igcse', ['status' => 'closed', 'academic_year_id' => AcademicYear::factory()->create(['is_current' => false])->id]);

        $this->ask(over: ['window_id' => $old->id])->assertSessionHasErrors('window_id');
        $this->resubmit($this->rejected(['window_id' => $old->id]))->assertSessionHasErrors('window_id');

        $this->assertSame([0, 1], [ExaminationExcuseRequest::count(), ExaminationSubmission::count()]);
    }

    public function test_office_roles_parents_and_a_teacher_who_lost_the_class_are_403(): void
    {
        $paper = $this->rejected();
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id);
        foreach (['admission_officer', 'accountant', 'parent', 'print_coordinator'] as $role) {
            $user = $this->makeUser($role, 'igcse');
            $this->resubmit($paper, $user)->assertForbidden();
            $this->answer($excuse, $user, 'approved')->assertForbidden();
            $this->ask($user)->assertForbidden();
            $this->actingAs($user)->get(route('exams.excuses.index'))->assertForbidden();
        }
        TeacherAssignment::where('user_id', $this->teacher->id)->delete();
        $this->resubmit($paper)->assertForbidden();

        $this->assertSame([1, 1, 'pending'], [ExaminationSubmission::count(), ExaminationExcuseRequest::count(), $excuse->fresh()->status]);
    }

    /** The school moves to a new year, in which the teacher has the same class and subject. */
    private function nextYear(): void
    {
        $year = AcademicYear::factory()->create(['is_current' => false]);
        AcademicYear::query()->update(['is_current' => false]);
        $year->update(['is_current' => true]);
        TeacherAssignment::where('user_id', $this->teacher->id)->update(['academic_year_id' => $year->id]);
    }

    public function test_an_unused_approval_expires_with_the_academic_year(): void
    {
        $this->closeWindow();
        $excuse = $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved']);
        $this->actingAs($this->teacher)->get(route('exams.excuses.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('excuses.0.expired', false));

        $this->nextYear();

        $this->send()->assertSessionHasErrors('window_id');
        $this->assertSame([0, null], [ExaminationSubmission::count(), $excuse->fresh()->used_at]);
        $this->actingAs($this->teacher)->get(route('exams.create'))->assertInertia(fn (AssertableInertia $p) => $p->has('windows', 0));
        $this->actingAs($this->teacher)->get(route('exams.excuses.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('excuses.0.expired', true));
    }

    public function test_a_pending_request_from_a_past_year_leaves_the_reviewers_queue(): void
    {
        $this->excuseFor($this->window, $this->y10, $this->physics->id, $this->teacher->id);
        $this->actingAs($this->reviewer)->get(route('exams.review'))->assertInertia(fn (AssertableInertia $p) => $p->has('excuses', 1));

        $this->nextYear();

        $this->actingAs($this->reviewer)->get(route('exams.review'))->assertInertia(fn (AssertableInertia $p) => $p->has('excuses', 0));
    }

    public function test_a_past_years_window_takes_nothing_even_if_left_open(): void
    {
        $this->nextYear();

        $this->send()->assertSessionHasErrors('window_id');
        $this->resubmit($this->rejected())->assertSessionHasErrors('window_id');
        $this->actingAs($this->teacher)->get(route('exams.create'))->assertInertia(fn (AssertableInertia $p) => $p->has('windows', 0));
        $this->assertSame(1, ExaminationSubmission::count());
    }

    public function test_send_again_is_not_offered_on_a_past_years_paper(): void
    {
        $paper = $this->rejected();
        $this->actingAs($this->teacher)->get(route('exams.show', $paper))->assertInertia(fn (AssertableInertia $p) => $p->where('can_resubmit', true));

        $this->nextYear();

        $this->actingAs($this->teacher)->get(route('exams.show', $paper))->assertInertia(fn (AssertableInertia $p) => $p->where('can_resubmit', false));
    }
}
