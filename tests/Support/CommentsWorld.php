<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assessment\Actions\SaveReportCommentsAction;
use App\Modules\Assessment\Actions\SaveSubjectCommentsAction;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;

/** Shared set-up for the comment tests: the marks world plus calls to the comment Actions. */
trait CommentsWorld
{
    use MarksWorld;

    protected const NOTE = 'A steady term with good effort.';

    /** @param  list<array<string, mixed>>  $cells @return array{cells: list<array<string, mixed>>} */
    protected function saveOverall(User $actor, SchoolClass $class, LevelTerm $term, array $cells): array
    {
        return app(SaveReportCommentsAction::class)->execute(['level_term_id' => $term->id, 'class_id' => $class->id, 'cells' => $cells], $actor);
    }

    /** @param  list<array<string, mixed>>  $cells @return array{cells: list<array<string, mixed>>} */
    protected function saveSubject(User $actor, SchoolClass $class, Subject $subject, LevelTerm $term, array $cells): array
    {
        return app(SaveSubjectCommentsAction::class)->execute(['level_term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'cells' => $cells], $actor);
    }

    /** @param  array<string, mixed>  $extra @return array<string, mixed> */
    protected function note(Student $student, string $text = self::NOTE, int $version = 0, array $extra = []): array
    {
        return ['student_id' => $student->id, 'class_teacher_notes' => $text, 'version' => $version] + $extra;
    }

    /** @param  array<string, mixed>  $extra @return array<string, mixed> */
    protected function subjectNote(Student $student, string $strengths = 'Works carefully.', int $version = 0, array $extra = []): array
    {
        return ['student_id' => $student->id, 'strengths' => $strengths, 'version' => $version] + $extra;
    }

    /** A closed term of a level, optionally with an edit window ending at $until (UTC) and released results. */
    protected function closedTerm(string $level, ?string $until = null, bool $released = false): LevelTerm
    {
        $term = Term::factory()->create(['academic_year_id' => $this->year->id, 'sort_order' => 3, 'name' => 'Term 3']);

        return LevelTerm::factory()->create([
            'term_id' => $term->id, 'level' => $level, 'status' => 'closed', 'results_released' => $released,
            'allow_edit' => $until !== null, 'unlock_until' => $until,
        ]);
    }
}
