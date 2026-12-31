<?php

namespace Tests\Feature\Examinations;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Examinations\Actions\ChangePaperStatusAction;
use App\Modules\Examinations\Events\ExamApproved;
use App\Modules\Examinations\Events\ExamRejected;
use App\Modules\Examinations\Exceptions\ExamException;
use App\Modules\Examinations\Models\ExaminationSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ExamWorld;
use Tests\Support\MarksWorld;
use Tests\TestCase;

/** R10-R13: approve and reject, who may, and only once. */
class ReviewTest extends TestCase
{
    use ExamWorld;
    use MarksWorld;
    use RefreshDatabase;

    private SchoolClass $y10;

    private Subject $physics;

    private User $teacher;

    private User $reviewer;

    private ExaminationSubmission $paper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->y10 = $this->classOf('Year 10');
        $this->physics = $this->makeSubject('Physics', 'igcse');
        $this->teacher = $this->makeUser('subject_teacher', 'igcse');
        $this->assignTeacher($this->teacher, $this->y10, $this->physics);
        $this->reviewer = $this->makeUser('exam_reviewer', 'igcse');
        $this->paper = $this->paperFor($this->y10, $this->physics->id, $this->teacher->id);
    }

    private function decide(User $as, string $decision, ?string $comment = null, ?ExaminationSubmission $paper = null)
    {
        return $this->actingAs($as)->post(route('exams.review.decide', $paper ?? $this->paper), ['decision' => $decision, 'comment' => $comment]);
    }

    public function test_a_reviewer_of_the_section_approves(): void
    {
        Event::fake([ExamApproved::class]);

        $this->decide($this->reviewer, 'approved', 'Secret note')->assertSessionHasNoErrors()->assertRedirect(route('exams.review'));

        $paper = $this->paper->fresh();
        $this->assertSame(['approved', $this->reviewer->id, 'Secret note'], [$paper->status, $paper->reviewed_by, $paper->reviewer_comment]);
        $this->assertNotNull($paper->reviewed_at);
        $this->assertNotNull($paper->approved_at);
        $row = DB::table('audit_events')->where('action', 'examinations.approved')->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('Secret', (string) json_encode($row));
        Event::assertDispatched(ExamApproved::class);
    }

    public function test_rejecting_needs_a_comment(): void
    {
        Event::fake([ExamRejected::class]);

        $this->decide($this->reviewer, 'rejected', '  ')->assertSessionHasErrors('comment');
        $this->assertSame('submitted', $this->paper->fresh()->status);

        $this->decide($this->reviewer, 'rejected', 'Question 3 has no marks')->assertSessionHasNoErrors();
        $this->assertSame(['rejected', null], [$this->paper->fresh()->status, $this->paper->fresh()->approved_at]);
        Event::assertDispatched(ExamRejected::class);
    }

    public function test_only_the_two_decisions_can_be_posted(): void
    {
        $this->decide($this->reviewer, 'printed')->assertSessionHasErrors('decision');
        $this->assertSame('submitted', $this->paper->fresh()->status);
    }

    public function test_the_second_decision_is_refused_even_from_a_stale_copy(): void
    {
        $stale = ExaminationSubmission::findOrFail($this->paper->id);
        $action = new ChangePaperStatusAction;
        $action->review($this->reviewer, $this->paper, 'approved', null);

        $this->expectException(ExamException::class);
        try {
            $action->review($this->makeUser('admin'), $stale, 'rejected', 'No');
        } finally {
            $this->assertSame(['approved', 1], [$this->paper->fresh()->status, DB::table('audit_events')->whereIn('action', ['examinations.approved', 'examinations.rejected'])->count()]);
        }
    }

    public function test_nobody_reviews_their_own_paper_not_even_super_admin(): void
    {
        foreach (['super_admin', 'admin', 'exam_reviewer'] as $role) {
            $own = $this->paperFor($this->y10, $this->physics->id, ($user = $this->makeUser($role, 'igcse'))->id);

            $response = $this->decide($user, 'approved', paper: $own);

            $role === 'super_admin' ? $response->assertSessionHasErrors('comment') : $response->assertForbidden();
            $this->assertSame('submitted', $own->fresh()->status);
        }
    }

    public function test_reviewers_outside_the_section_get_404_and_others_403(): void
    {
        $this->decide($this->makeUser('exam_reviewer', 'primary'), 'approved')->assertNotFound();
        foreach ([$this->teacher, $this->makeUser('print_coordinator', 'igcse'), $this->makeUser('admission_officer'), $this->makeUser('accountant'), $this->makeUser('parent'), $this->makeUser('head_of_secondary', 'igcse')] as $user) {
            $this->decide($user, 'approved')->assertForbidden();
            $this->actingAs($user)->get(route('exams.review'))->assertForbidden();
        }
        $this->assertSame('submitted', $this->paper->fresh()->status);
    }

    public function test_a_deactivated_reviewer_is_refused(): void
    {
        $this->reviewer->forceFill(['is_active' => false])->save();

        $this->decide($this->reviewer, 'approved');
        $this->assertSame('submitted', $this->paper->fresh()->status);
    }

    public function test_a_worksheet_is_never_reviewed(): void
    {
        $sheet = $this->paperFor($this->y10, $this->physics->id, $this->teacher->id, ['document_type' => 'worksheet', 'status' => 'approved']);

        $this->decide($this->reviewer, 'rejected', 'No', $sheet);
        $this->assertSame('approved', $sheet->fresh()->status);
    }

    public function test_the_queue_lists_waiting_papers_of_my_sections_but_not_my_own(): void
    {
        $this->paperFor($this->y10, $this->physics->id, $this->reviewer->id);
        $this->paperFor($this->y10, $this->physics->id, $this->teacher->id, ['status' => 'approved']);
        $this->paperFor($this->classOf('Year 5'), $this->makeSubject('Maths', 'primary')->id, $this->teacher->id);

        $this->actingAs($this->reviewer)->get(route('exams.review'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('examinations/review')->has('papers.data', 1)->where('papers.data.0.uuid', $this->paper->uuid));
    }

    public function test_the_paper_page_offers_the_decision_and_shows_the_comment(): void
    {
        $this->actingAs($this->reviewer)->get(route('exams.show', $this->paper))->assertInertia(fn (AssertableInertia $p) => $p->where('can_review', true));
        $this->decide($this->reviewer, 'rejected', 'Too long');

        $this->actingAs($this->teacher)->get(route('exams.show', $this->paper))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('can_review', false)->where('can_resubmit', true)->where('paper.comment', 'Too long')->where('paper.reviewed_by', $this->reviewer->name));
    }
}
