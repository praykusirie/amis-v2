<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\ResultSnapshot;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use Illuminate\Support\Facades\DB;

/** What the release screen shows and the release rules check. Counts only: no names, no marks. */
class ReleaseCounts
{
    /** Student and subject pairs of this section with a score row and no snapshot, the same test the Term 1 import uses. */
    public static function unfrozen(int $levelTermId, int $sectionId): int
    {
        $pairs = DB::table('numeric_scores as n')
            ->join('subjects as sub', 'sub.id', '=', 'n.subject_id')
            ->leftJoin('result_snapshots as s', fn ($j) => $j->on('s.student_id', '=', 'n.student_id')->on('s.subject_id', '=', 'n.subject_id')->on('s.level_term_id', '=', 'n.level_term_id'))
            ->where('n.level_term_id', $levelTermId)->where('sub.section_id', $sectionId)->whereNull('s.id')
            ->select('n.student_id', 'n.subject_id')->distinct();

        return DB::query()->fromSub($pairs, 'pairs')->count();
    }

    /** Pupils of this section with at least one score row that has no snapshot yet. */
    public static function unfrozenPupils(int $levelTermId, int $sectionId): int
    {
        $pupils = DB::table('numeric_scores as n')
            ->join('subjects as sub', 'sub.id', '=', 'n.subject_id')
            ->leftJoin('result_snapshots as s', fn ($j) => $j->on('s.student_id', '=', 'n.student_id')->on('s.subject_id', '=', 'n.subject_id')->on('s.level_term_id', '=', 'n.level_term_id'))
            ->where('n.level_term_id', $levelTermId)->where('sub.section_id', $sectionId)->whereNull('s.id')
            ->select('n.student_id')->distinct();

        return DB::query()->fromSub($pupils, 'pupils')->count();
    }

    /**
     * Per class: pupils on the roll, pupils with at least one mark, results (pupil and subject with a mark) and how many are frozen.
     *
     * @return list<array{class_id: int, name: string, pupils: int, pupils_with_marks: int, pupils_without_marks: int, subjects: int, results: int, frozen: int}>
     */
    public static function classes(LevelTerm $levelTerm, Section $section): array
    {
        $levelTerm->loadMissing('term');
        $classes = SchoolClass::with('yearGroup')->where('is_active', true)
            ->whereHas('yearGroup', fn ($q) => $q->where('section_id', $section->id))->orderBy('id')->get();
        $classOf = Enrollment::where('academic_year_id', $levelTerm->term->academic_year_id)->where('status', 'active')
            ->whereIn('class_id', $classes->pluck('id'))->pluck('class_id', 'student_id');
        $studentIds = $classOf->keys()->all();

        $marked = NumericScore::where('level_term_id', $levelTerm->id)->whereIn('student_id', $studentIds)->where('status', '!=', 'not_entered')
            ->whereIn('subject_id', fn ($q) => $q->select('id')->from('subjects')->where('section_id', $section->id))
            ->select('student_id', 'subject_id')->distinct()->get();
        $frozen = ResultSnapshot::where('level_term_id', $levelTerm->id)->whereIn('student_id', $studentIds)
            ->select('student_id', 'subject_id')->distinct()->get()
            ->mapWithKeys(fn ($s) => ["{$s->student_id}-{$s->subject_id}" => true]);

        $rows = [];
        foreach ($classes as $class) {
            $pupils = $classOf->filter(fn ($classId) => $classId === $class->id)->keys();
            $mine = $marked->whereIn('student_id', $pupils->all());
            $withMarks = $mine->pluck('student_id')->unique()->count();
            $rows[] = [
                'class_id' => $class->id,
                'name' => $class->display_name,
                'pupils' => $pupils->count(),
                'pupils_with_marks' => $withMarks,
                'pupils_without_marks' => $pupils->count() - $withMarks,
                'subjects' => $mine->pluck('subject_id')->unique()->count(),
                'results' => $mine->count(),
                'frozen' => $mine->filter(fn ($m) => isset($frozen["{$m->student_id}-{$m->subject_id}"]))->count(),
            ];
        }

        return $rows;
    }
}
