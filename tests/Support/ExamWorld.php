<?php

namespace Tests\Support;

use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Examinations\Models\ExaminationExcuseRequest;
use App\Modules\Examinations\Models\ExaminationSubmission;
use App\Modules\Examinations\Models\ExaminationWindow;

/** Builders for exam windows and papers. Use with MarksWorld. */
trait ExamWorld
{
    /** A window for the section that is open now unless $over says otherwise. */
    protected function windowFor(string $sectionCode, array $over = []): ExaminationWindow
    {
        $level = in_array($sectionCode, ['early_years', 'primary'], true) ? 'primary' : 'secondary';
        $term = CurrentLevelTerm::findOrFail($level)->levelTerm->term;

        return ExaminationWindow::factory()->create($over + [
            'academic_year_id' => $term->academic_year_id, 'term_id' => $term->id,
            'section_id' => Section::where('code', $sectionCode)->value('id'),
        ]);
    }

    protected function paperFor(SchoolClass $class, int $subjectId, int $by, array $over = []): ExaminationSubmission
    {
        return ExaminationSubmission::factory()->create($over + [
            'academic_year_id' => $this->year->id, 'term_id' => $this->term->term_id, 'class_id' => $class->id, 'subject_id' => $subjectId, 'submitted_by' => $by,
        ]);
    }

    protected function excuseFor(ExaminationWindow $window, SchoolClass $class, int $subjectId, int $teacher, array $over = []): ExaminationExcuseRequest
    {
        return ExaminationExcuseRequest::factory()->create($over + [
            'window_id' => $window->id, 'academic_year_id' => $window->academic_year_id, 'term_id' => $window->term_id,
            'class_id' => $class->id, 'subject_id' => $subjectId, 'teacher_id' => $teacher,
        ]);
    }
}
