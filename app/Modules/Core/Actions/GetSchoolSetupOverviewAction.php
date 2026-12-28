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
            ->get()
            ->each(function (Section $section): void {
                $section->setAttribute('classes_count', SchoolClass::query()
                    ->whereHas('yearGroup', fn ($q) => $q->where('section_id', $section->id))
                    ->count());
            });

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
