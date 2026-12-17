<?php

namespace Database\Seeders;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Support\ResultType;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * School policy as data. Create-if-missing only: a scale or scheme that already exists is left
 * alone, so an admin's changes survive a re-run.
 * Sources: v1 comment_rules (active rows), the printed report cards, the primary setup script.
 */
class AssessmentSchemeSeeder extends Seeder
{
    /** The order printed on the primary numeric report cards. */
    private const REPORT_SUBJECTS = ['Mathematics', 'English', 'Science', 'French', 'Computing', 'Global Perspectives', 'Swahili'];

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

    public function run(): void
    {
        $sections = Section::pluck('id', 'code');

        DB::transaction(function () use ($sections): void {
            $short = ['A*' => 90, 'A' => 80, 'B' => 70, 'C' => 60, 'D' => 50, 'E' => 40, 'U' => 0];
            $grades = [
                'Primary' => $this->gradeScale($sections['primary'], 'Primary', $short),
                'Lower Secondary' => $this->gradeScale(
                    $sections['lower_secondary'],
                    'Lower Secondary',
                    ['A' => 81, 'B' => 66, 'C' => 51, 'D' => 36, 'E' => 21, 'F' => 0],
                    ['A' => 'Outstanding', 'B' => 'High', 'C' => 'Good', 'D' => 'Aspiring', 'E' => 'Basic'],
                ),
                'IGCSE' => $this->gradeScale($sections['igcse'], 'IGCSE', ['A*' => 90, 'A' => 80, 'B' => 70, 'C' => 60, 'D' => 50, 'E' => 40, 'F' => 30, 'G' => 20, 'U' => 0]),
                'A-Level' => $this->gradeScale($sections['a_level'], 'A-Level', $short),
            ];

            $skill3 = $this->ratingScale($sections['early_years'], 'Skill-3', [
                ['Emerging', 'Beginning to develop the skill'],
                ['Developing', 'Progressing with some support'],
                ['Secure', 'Consistently demonstrates the skill independently'],
            ]);
            $skill4 = $this->ratingScale($sections['early_years'], 'Skill-4', [
                ['Exceeding Expectations', 'Consistently demonstrates skills independently and confidently. Applies learning in new situations with minimal support.', '85% – 100%'],
                ['Meeting Expectations', 'Demonstrates age-appropriate skills consistently. Completes tasks with occasional guidance.', '70% – 84%'],
                ['Developing', 'Demonstrates skills with regular teacher support. Still building confidence and consistency.', '50% – 69%'],
                ['Emerging', 'Beginning to develop the skill. Requires continuous support and encouragement.', 'Below 50%'],
            ]);
            $cpa = $this->ratingScale($sections['primary'], 'CPA', [['Needs Improvement'], ['Developing'], ['Proficient']]);

            foreach (['lower_secondary' => 'Lower Secondary', 'igcse' => 'IGCSE', 'a_level' => 'A-Level'] as $code => $name) {
                $this->scheme($sections[$code], $name, ResultType::WEIGHTED, ['grade_scale_id' => $grades[$name], 'missing_policy' => 'zero'], [
                    ['key' => 'cl1', 'label' => 'CL1', 'group_key' => 'classwork', 'weight' => 25],
                    ['key' => 'cl2', 'label' => 'CL2', 'group_key' => 'classwork', 'weight' => 25],
                    ['key' => 'cl3', 'label' => 'CL3', 'group_key' => 'classwork', 'weight' => 25],
                    ['key' => 'midterm', 'label' => 'Mid Term', 'weight' => 25],
                    ['key' => 'endterm', 'label' => 'End Term', 'weight' => 50],
                ]);
            }

            $this->scheme($sections['primary'], 'Primary Numeric', ResultType::MEAN, ['grade_scale_id' => $grades['Primary'], 'missing_policy' => 'skip'], [
                ['key' => 'monthly', 'label' => 'Monthly', 'opens_window' => 'monthly'],
                ['key' => 'midterm', 'label' => 'Mid-Term', 'opens_window' => 'midterm'],
                ['key' => 'endterm', 'label' => 'End-Term', 'opens_window' => 'endterm'],
            ], self::REPORT_SUBJECTS);

            $this->scheme($sections['primary'], 'Primary CPA', ResultType::RATINGS, ['rating_scale_id' => $cpa]);
            $this->scheme($sections['early_years'], 'Skill-3', ResultType::RATINGS, ['rating_scale_id' => $skill3]);
            $this->scheme($sections['early_years'], 'Skill-4', ResultType::RATINGS, ['rating_scale_id' => $skill4]);

            $this->defaults($sections);
        });

        // The term already current never "becomes current", so its links are made here.
        Artisan::call('assessment:create-term-links');
        $this->command?->line(trim(Artisan::output()));
    }

    /** @param  Collection<string, int>  $sections */
    private function defaults(Collection $sections): void
    {
        foreach (self::DEFAULTS as [$code, $yearGroups, $kind, $schemeName]) {
            $schemeId = AssessmentScheme::where('section_id', $sections[$code])->where('name', $schemeName)->value('id');
            if ($schemeId === null) {
                $this->command?->warn("No '{$schemeName}' scheme: its defaults were skipped.");

                continue;
            }
            foreach (YearGroup::where('section_id', $sections[$code])->whereIn('name', $yearGroups)->pluck('id') as $yearGroupId) {
                YearGroupSchemeDefault::firstOrCreate(
                    ['year_group_id' => $yearGroupId, 'entry_kind' => $kind],
                    ['assessment_scheme_id' => $schemeId],
                );
            }
        }
    }

    /**
     * @param  array<string, int>  $mins
     * @param  array<string, string>  $descriptors
     */
    private function gradeScale(int $sectionId, string $name, array $mins, array $descriptors = []): int
    {
        $existing = GradeScale::where('section_id', $sectionId)->where('name', $name)->orderByDesc('version')->first();
        if ($existing) {
            return $existing->id;
        }

        $scale = GradeScale::create(['section_id' => $sectionId, 'name' => $name, 'version' => 1]);
        foreach ($mins as $label => $min) {
            $scale->bands()->create(['label' => $label, 'min_score' => $min, 'descriptor' => $descriptors[$label] ?? null]);
        }

        return $scale->id;
    }

    /** @param  array<int, array<int, string>>  $options  label, description, legend */
    private function ratingScale(int $sectionId, string $name, array $options): int
    {
        $existing = RatingScale::where('section_id', $sectionId)->where('name', $name)->orderByDesc('version')->first();
        if ($existing) {
            return $existing->id;
        }

        $scale = RatingScale::create(['section_id' => $sectionId, 'name' => $name, 'version' => 1]);
        foreach ($options as $i => $option) {
            $scale->options()->create([
                'label' => $option[0],
                'description' => $option[1] ?? null,
                'legend' => $option[2] ?? null,
                'sort' => $i + 1,
            ]);
        }

        return $scale->id;
    }

    /**
     * @param  array<string, int|string>  $settings
     * @param  array<int, array<string, int|string>>  $components
     * @param  list<string>  $reportSubjects
     */
    private function scheme(int $sectionId, string $name, string $type, array $settings, array $components = [], array $reportSubjects = []): void
    {
        $scheme = AssessmentScheme::firstOrCreate(['section_id' => $sectionId, 'name' => $name], ['result_type' => $type]);
        if (! $scheme->wasRecentlyCreated) {
            return;
        }

        $version = $scheme->versions()->create($settings + [
            'version' => 1,
            'rounding_steps' => ResultType::roundingSteps($type),
            'window_rule' => ResultType::windowRule($type),
        ]);
        foreach ($components as $i => $component) {
            $version->components()->create($component + ['sort' => $i + 1]);
        }
        foreach ($reportSubjects as $i => $subjectName) {
            $subject = Subject::firstOrCreate(
                ['section_id' => $sectionId, 'name' => $subjectName],
                ['subject_type' => 'Academic', 'is_optional' => false, 'is_active' => true],
            );
            $version->reportSubjects()->create(['subject_id' => $subject->id, 'sort' => $i + 1]);
        }
    }
}
