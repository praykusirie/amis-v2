<?php

namespace App\Modules\Assessment\Services;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

/** Release setup, run from the console only. A default that exists, edited or not, is left alone. */
class CreateMissingSchemeDefaults
{
    /** What each year group uses: legacy class tracks (primary) and stages (secondary). */
    private const DEFAULTS = [
        ['early_years', ['Nursery'], 'skill', 'Skill-3'],
        ['early_years', ['Junior', 'Senior'], 'skill', 'Skill-4'],
        ['primary', ['Year 1', 'Year 2', 'Year 3', 'Year 4', 'Year 5', 'Year 6'], 'numeric', 'Primary Numeric'],
        ['primary', ['Year 1', 'Year 2', 'Year 3', 'Year 4', 'Year 5', 'Year 6'], 'cpa', 'Primary CPA'],
        ['lower_secondary', ['Year 7', 'Year 8', 'Year 9'], 'numeric', 'Lower Secondary'],
        ['igcse', ['Year 10', 'Year 11'], 'numeric', 'IGCSE'],
        ['a_level', ['Year 12', 'Year 13'], 'numeric', 'A-Level'],
    ];

    /** @return array{created: int, skipped: list<string>} skipped: schemes that do not exist */
    public function execute(string $triggeredBy): array
    {
        return DB::transaction(function () use ($triggeredBy): array {
            $sections = Section::pluck('id', 'code');
            $created = [];
            $skipped = [];
            foreach (self::DEFAULTS as [$code, $yearGroups, $kind, $schemeName]) {
                $schemeId = AssessmentScheme::where('section_id', $sections->get($code))->where('name', $schemeName)->value('id');
                if ($schemeId === null) {
                    $skipped[] = $schemeName;

                    continue;
                }
                foreach (YearGroup::where('section_id', $sections->get($code))->whereIn('name', $yearGroups)->pluck('id') as $yearGroupId) {
                    $default = YearGroupSchemeDefault::firstOrCreate(
                        ['year_group_id' => $yearGroupId, 'entry_kind' => $kind],
                        ['assessment_scheme_id' => $schemeId],
                    );
                    if ($default->wasRecentlyCreated) {
                        $created[] = $default->only(['id', 'year_group_id', 'entry_kind', 'assessment_scheme_id']);
                    }
                }
            }
            if ($created !== []) {
                AuditService::log(
                    null, 'assessment.scheme_defaults_created', YearGroupSchemeDefault::class, 'batch',
                    null, ['triggered_by' => $triggeredBy, 'defaults' => $created],
                );
            }

            return ['created' => count($created), 'skipped' => $skipped];
        });
    }
}
