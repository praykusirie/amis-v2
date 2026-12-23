<?php

namespace Tests\Feature\Assessment;

use App\Models\User;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Services\CommentFreeze;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\Support\CommentsWorld;
use Tests\TestCase;

class CommentFreezeTest extends TestCase
{
    use CommentsWorld;
    use RefreshDatabase;

    private SchoolClass $class;

    private User $teacher;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worldSetUp();
        $this->class = $this->classOf('Year 10');
        $this->teacher = $this->makeUser('homeroom_teacher', 'igcse');
        $this->makeHomeroom($this->teacher, $this->class);
        $this->student = $this->enrolStudent($this->class);
    }

    private function write(LevelTerm $term): array
    {
        return $this->saveOverall($this->teacher, $this->class, $term, [$this->note($this->student)]);
    }

    public function test_a_closed_term_without_an_edit_window_refuses_the_write(): void
    {
        $closed = $this->closedTerm('secondary');

        $this->expectException(EntryLockedException::class);
        $this->write($closed);
    }

    public function test_a_closed_term_with_an_open_edit_window_allows_the_write(): void
    {
        $closed = $this->closedTerm('secondary', now()->addDay()->toDateTimeString());

        $this->assertSame('saved', $this->write($closed)['cells'][0]['status']);
    }

    public function test_an_expired_edit_window_refuses_the_write(): void
    {
        $closed = $this->closedTerm('secondary', now()->subHour()->toDateTimeString());

        $this->expectException(EntryLockedException::class);
        $this->write($closed);
    }

    public function test_a_released_term_with_an_open_edit_window_still_allows_the_write(): void
    {
        $released = $this->closedTerm('secondary', now()->addDay()->toDateTimeString(), true);

        $this->assertSame('saved', $this->write($released)['cells'][0]['status']);
        $this->assertSame(1, ReportComment::where('level_term_id', $released->id)->count());
    }

    public function test_a_released_term_with_no_window_refuses_the_write_because_it_is_closed(): void
    {
        $released = $this->closedTerm('secondary', null, true);

        try {
            $this->write($released);
            $this->fail('A write to a released, closed term was accepted.');
        } catch (EntryLockedException $e) {
            $this->assertStringContainsString('closed', $e->getMessage());
        }
        $this->assertSame(0, ReportComment::count());
    }

    public function test_releasing_an_open_term_does_not_lock_its_comments(): void
    {
        $this->term->update(['results_released' => true]);

        $this->assertSame('saved', $this->write($this->term)['cells'][0]['status']);
    }

    public function test_the_term_must_belong_to_the_level_of_the_class(): void
    {
        $this->expectException(ValidationException::class);
        $this->write($this->primaryTerm());
    }

    public function test_nothing_is_locked_by_a_report_card_yet_and_the_phase_four_hook_can_lock(): void
    {
        $this->assertSame('saved', $this->write($this->term)['cells'][0]['status']);

        app()->bind(CommentFreeze::class, fn () => new class(app(EntryWindow::class)) extends CommentFreeze
        {
            protected function lockedByReportCard(int $studentId, int $levelTermId): bool
            {
                return true;
            }
        });

        try {
            $this->saveOverall($this->teacher, $this->class, $this->term, [$this->note($this->student, 'Edited after generation.', 1)]);
            $this->fail('A write after the report card was generated was accepted.');
        } catch (EntryLockedException $e) {
            $this->assertStringContainsString('generated', $e->getMessage());
        }
        $this->assertSame(self::NOTE, ReportComment::first()->class_teacher_notes);
    }

    /** Task 3.6 asserted there was no comment route at all; 4a adds the screens, so this now pins exactly those (no clear or delete route yet). */
    public function test_the_only_comment_routes_are_the_4a_screens(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'comment'))
            ->map(fn ($r) => $r->getName())->sort()->values()->all();

        $this->assertSame([
            'assessment.class-comments.index', 'assessment.class-comments.store', 'assessment.class-comments.suggest',
            'assessment.comment-rules.index', 'assessment.comment-rules.store', 'assessment.comment-rules.update',
            'assessment.subject-comments.index', 'assessment.subject-comments.store', 'assessment.subject-comments.suggest',
        ], $routes);
    }
}
