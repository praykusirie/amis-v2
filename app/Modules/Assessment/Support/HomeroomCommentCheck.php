<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;

/**
 * Whether the whole-report comment exists, for the Phase 4 report card to block generation without it.
 * "Exists" means not blank. The minimum length is checked when a person writes, so an imported short remark never blocks a report.
 */
class HomeroomCommentCheck
{
    public static function exists(int $studentId, int $levelTermId): bool
    {
        return in_array($studentId, self::withComment($levelTermId, [$studentId]), true);
    }

    /**
     * Students on the class list this year with no whole-report comment for the term.
     *
     * @return list<int>
     */
    public static function missingForClass(SchoolClass $class, LevelTerm $levelTerm): array
    {
        $levelTerm->loadMissing('term');
        $roster = MarkRoster::classStudentIds($class, (int) $levelTerm->term->academic_year_id);

        return array_values(array_diff($roster, self::withComment($levelTerm->id, $roster)));
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<int>
     */
    private static function withComment(int $levelTermId, array $studentIds): array
    {
        return ReportComment::where('level_term_id', $levelTermId)->whereIn('student_id', $studentIds)->get(['student_id', 'class_teacher_notes'])
            ->filter(fn (ReportComment $c) => trim((string) $c->class_teacher_notes) !== '')
            ->map(fn (ReportComment $c) => (int) $c->student_id)->values()->all();
    }
}
