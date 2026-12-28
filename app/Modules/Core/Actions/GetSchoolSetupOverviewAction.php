<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Term;
use Illuminate\Support\Collection;

/**
 * Real numbers for the School Setup home: sections the viewer may see with their
 * year group and class counts, the current academic year, its terms and the
 * current term of each level.
 */
class GetSchoolSetupOverviewAction
{
    /**
     * @return array{
     *     academicYear: AcademicYear|null,
     *     sections: Collection<int, Section>,
     *     terms: Collection<int, Term>,
     *     currentTerms: array<string, string|null>
     * }
     */
    public function execute(User $user): array
    {
        $sections = Section::query()
            ->visibleTo($user)
            ->withCount('yearGroups')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // One grouped query for every section's class count, instead of one query per section.
        $classCounts = SchoolClass::query()
            ->join('year_groups', 'year_groups.id', '=', 'classes.year_group_id')
            ->whereIn('year_groups.section_id', $sections->modelKeys())
            ->toBase()
            ->select('year_groups.section_id')
            ->selectRaw('count(*) as total')
            ->groupBy('year_groups.section_id')
            ->pluck('total', 'section_id');

        $sections->each(fn (Section $section) => $section->setAttribute('classes_count', (int) ($classCounts[$section->id] ?? 0)));

        $academicYear = AcademicYear::query()->where('is_current', true)->first();
        $terms = $academicYear
            ? $academicYear->terms()->orderBy('sort_order')->get()
            : collect();

        $current = CurrentLevelTerm::query()->with('levelTerm.term')->get()->keyBy('level');

        return [
            'academicYear' => $academicYear,
            'sections' => $sections,
            'terms' => $terms,
            'currentTerms' => [
                'primary' => $current->get('primary')?->levelTerm?->term?->name,
                'secondary' => $current->get('secondary')?->levelTerm?->term?->name,
            ],
        ];
    }
}
