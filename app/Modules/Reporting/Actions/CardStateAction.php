<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Assessment\Support\MarkRoster;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Reporting\Models\ReportCard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * What approve, publish, unpublish and withdraw share: who may act (one policy check for a class, one for a section), which pupils a class run
 * covers, and the latest card version of each. Every audit row written by the subclasses holds ids, versions, counts and a reason LENGTH only.
 */
abstract class CardStateAction
{
    /** @return list<SchoolClass> */
    protected function authorizeClass(User $actor, SchoolClass $class, LevelTerm $levelTerm): array
    {
        Gate::forUser($actor)->authorize('approveClass', [ReportCard::class, $class, $levelTerm]);

        return [$class];
    }

    /** @return list<SchoolClass> */
    protected function authorizeSection(User $actor, Section $section, LevelTerm $levelTerm): array
    {
        Gate::forUser($actor)->authorize('approveSection', [ReportCard::class, $section, $levelTerm]);

        return SchoolClass::with('yearGroup.section')->whereIn('year_group_id', $section->yearGroups()->select('id'))->orderBy('id')->get()->all();
    }

    /**
     * @param  list<int>|null  $only  narrow to these pupils (ids outside the class are ignored)
     * @return list<int>
     */
    protected function pupils(SchoolClass $class, LevelTerm $levelTerm, ?array $only): array
    {
        $levelTerm->loadMissing('term');
        $ids = MarkRoster::classStudentIds($class, (int) $levelTerm->term->academic_year_id);
        sort($ids);

        return $only === null ? $ids : array_values(array_intersect($ids, array_map('intval', $only)));
    }

    /**
     * The newest version row of each pupil. No payload: it holds names, marks and comments and no run needs it.
     *
     * @param  list<int>  $studentIds
     * @return Collection<int, ReportCard> student id => latest row
     */
    protected function latest(LevelTerm $levelTerm, array $studentIds): Collection
    {
        return ReportCard::select(['id', 'student_id', 'level_term_id', 'version', 'status', 'render_state', 'provisional', 'stale_at'])
            ->where('level_term_id', $levelTerm->id)->whereIn('student_id', $studentIds)->orderByDesc('version')->get()->unique('student_id')->keyBy('student_id');
    }
}
