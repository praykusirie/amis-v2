<?php

namespace Database\Seeders;

use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSkillCategory;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Support\ResultType;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Seeder;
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

    /**
     * Creative and Performing Arts: the printed criteria (three per subject) and the years each subject is offered in.
     * Year 1 and 2 have no Music; that is this data, not code.
     */
    private const CPA = [
        'Music' => ['years' => [3, 4, 5, 6], 'criteria' => [
            ['Rhythm & Timing', 'Ability to keep time, follow the beat, and perform with steady rhythm'],
            ['Expression & Creativity', 'Demonstrates emotion, musicality, and creative interpretation'],
            ['Participation & Engagement', 'Enthusiasm, willingness to perform, and active involvement in music activities'],
        ]],
        'Art' => ['years' => [1, 2, 3, 4, 5, 6], 'criteria' => [
            ['Technique & Skills', 'Use of materials, tools, and artistic techniques appropriately'],
            ['Creativity & Imagination', 'Originality, innovative ideas, and personal expression'],
            ['Effort & Presentation', 'Care, attention to detail, and completeness of artwork'],
        ]],
        'PE' => ['years' => [1, 2, 3, 4, 5, 6], 'criteria' => [
            ['Motor Skills & Coordination', 'Demonstrates control, balance, agility, and coordination in physical activities'],
            ['Participation & Effort', 'Actively engages in PE lessons, shows enthusiasm, and gives consistent effort'],
            ['Teamwork & Sportsmanship', 'Works well with peers, follows rules, and demonstrates fair play'],
        ]],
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
        });

        DB::transaction(fn () => $this->cpaContent($sections['primary']));
        $this->skillContent(database_path('seeders/data/skill_competencies.csv'));

        // Defaults, and links for the term already current (it never "becomes current").
        Artisan::call('assessment:create-term-links');
        $this->command?->line(trim(Artisan::output()));
    }

    /**
     * Adds the CPA subjects, criteria and offered years. In place only while nothing points at the version
     * (no term link, no rating); otherwise a version 2 carries them and unlocked default links follow it.
     * A newer version an administrator made is never touched.
     */
    private function cpaContent(int $primarySectionId): void
    {
        $subjects = [];
        foreach (array_keys(self::CPA) as $name) {
            $subjects[$name] = Subject::firstOrCreate(
                ['section_id' => $primarySectionId, 'name' => $name],
                ['subject_type' => 'CPA', 'is_optional' => false, 'is_active' => true],
            );
        }

        // A numeric subject of the same name would hand its teachers CPA rights: stop and let a person decide.
        foreach ($subjects as $subject) {
            if ($subject->subject_type !== 'CPA') {
                throw new \RuntimeException("The primary subject {$subject->name} exists but is not a CPA subject. Rename it or change its type, then seed again.");
            }
        }

        $scheme = AssessmentScheme::where(['section_id' => $primarySectionId, 'name' => 'Primary CPA'])->first();
        $latest = $scheme?->versions()->orderByDesc('version')->first();
        if ($latest === null || SchemeCpaCriterion::where('scheme_version_id', $latest->id)->exists()) {
            return;
        }
        if ($latest->created_by !== null) {
            $this->command?->warn('Primary CPA: the newest version was made by an administrator and has no criteria. Left alone.');

            return;
        }

        // Locked reads: a link made by another process meanwhile waits for this, then sees the criteria.
        SchemeVersion::whereKey($latest->id)->lockForUpdate()->first();
        if (LevelTermScheme::where('scheme_version_id', $latest->id)->lockForUpdate()->exists()) {
            $new = $scheme->versions()->create([
                'version' => $latest->version + 1, 'rating_scale_id' => $latest->rating_scale_id,
                'rounding_steps' => $latest->rounding_steps, 'window_rule' => $latest->window_rule,
            ]);
            $this->fillCpa($new, $subjects, $primarySectionId);
            $this->moveDefaultLinks($latest, $new);
            $this->command?->line("Primary CPA: version {$new->version} created with the criteria (version {$latest->version} is in use).");

            return;
        }

        $this->fillCpa($latest, $subjects, $primarySectionId);
    }

    /**
     * Adds the Early Years competencies and categories from a names-only CSV (track, category, legacy_name,
     * report_label, sort). The same rules as the CPA content: in place only while nothing points at the
     * version, otherwise a new version carries them; a version an administrator made is never touched.
     * A bad file stops the whole seed before anything is written, and says which row, never its text.
     */
    public function skillContent(string $path): void
    {
        if (! is_file($path)) {
            $this->command?->warn('Skill competencies: no file, skipped.');

            return;
        }
        $tracks = $this->readSkillFile($path);
        $sectionId = Section::where('code', 'early_years')->value('id');
        foreach ($tracks as $track => $rows) {
            DB::transaction(fn () => $this->skillTrack((int) $sectionId, $track, $rows));
        }
    }

    /** @return array<string, list<array{string, string, string, int}>> track => rows of category, legacy name, label, sort */
    private function readSkillFile(string $path): array
    {
        $handle = fopen($path, 'r');
        $head = fgetcsv($handle, escape: '');
        $head[0] = ltrim((string) ($head[0] ?? ''), "\xEF\xBB\xBF");
        if ($head !== ['track', 'category', 'legacy_name', 'report_label', 'sort']) {
            throw new \RuntimeException('Skill competencies: the header row is not track,category,legacy_name,report_label,sort.');
        }

        $tracks = [];
        $line = 1;
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($cells === [null]) {
                continue;
            }
            $cells = array_map(fn ($c) => trim((string) $c), $cells);
            $fail = fn (string $why) => throw new \RuntimeException("Skill competencies: row {$line} {$why}.");
            if (count($cells) !== 5 || in_array('', $cells, true)) {
                $fail('is incomplete');
            }
            foreach ($cells as $cell) {
                // A spreadsheet would run a cell that starts like a formula.
                if (str_contains('=+-@', $cell[0])) {
                    $fail('has a cell that starts like a formula');
                }
            }
            [$track, $category, $name, $label, $sort] = $cells;
            if (! in_array($track, ['Skill-3', 'Skill-4'], true)) {
                $fail('has an unknown track');
            }
            if (! ctype_digit($sort) || (int) $sort < 1 || mb_strlen($category) > 100 || mb_strlen($name) > 150 || mb_strlen($label) > 150) {
                $fail('has a bad sort or a value that is too long');
            }
            foreach ($tracks[$track] ?? [] as $seen) {
                if ($seen[1] === $name || $seen[3] === (int) $sort) {
                    $fail('repeats a name or a sort of its track');
                }
            }
            $tracks[$track][] = [$category, $name, $label, (int) $sort];
        }
        fclose($handle);

        foreach (['Skill-3' => 20, 'Skill-4' => 23] as $track => $expected) {
            if (count($tracks[$track] ?? []) !== $expected) {
                $this->command?->warn("Skill competencies: {$track} has ".count($tracks[$track] ?? [])." rows, expected {$expected}.");
            }
        }

        return $tracks;
    }

    /** @param  list<array{string, string, string, int}>  $rows */
    private function skillTrack(int $sectionId, string $track, array $rows): void
    {
        $scheme = AssessmentScheme::where(['section_id' => $sectionId, 'name' => $track])->first();
        $latest = $scheme?->versions()->orderByDesc('version')->first();
        if ($latest === null) {
            $this->command?->warn("{$track}: no scheme, skipped.");

            return;
        }
        if (SchemeSkillCompetency::where('scheme_version_id', $latest->id)->exists()) {
            return;
        }
        if ($latest->created_by !== null) {
            $this->command?->warn("{$track}: the newest version was made by an administrator and has no competencies. Left alone.");

            return;
        }

        // Locked reads: a link made by another process meanwhile waits for this, then sees the competencies.
        SchemeVersion::whereKey($latest->id)->lockForUpdate()->first();
        if (LevelTermScheme::where('scheme_version_id', $latest->id)->lockForUpdate()->exists()) {
            $new = $scheme->versions()->create([
                'version' => $latest->version + 1, 'rating_scale_id' => $latest->rating_scale_id,
                'rounding_steps' => $latest->rounding_steps, 'window_rule' => $latest->window_rule,
            ]);
            $this->fillSkill($new, $rows);
            $this->moveDefaultLinks($latest, $new);
            $this->command?->line("{$track}: version {$new->version} created with the competencies (version {$latest->version} is in use).");

            return;
        }

        $this->fillSkill($latest, $rows);
    }

    /** @param  list<array{string, string, string, int}>  $rows */
    private function fillSkill(SchemeVersion $version, array $rows): void
    {
        usort($rows, fn (array $a, array $b) => $a[3] <=> $b[3]);
        $categories = [];
        foreach ($rows as [$category, $name, $label, $sort]) {
            $categories[$category] ??= SchemeSkillCategory::create(['scheme_version_id' => $version->id, 'name' => $category, 'sort' => count($categories) + 1]);
            SchemeSkillCompetency::create([
                'scheme_version_id' => $version->id, 'category_id' => $categories[$category]->id,
                'legacy_name' => $name, 'report_label' => $label, 'sort' => $sort,
            ]);
        }
    }

    /** @param  array<string, Subject>  $subjects */
    private function fillCpa(SchemeVersion $version, array $subjects, int $primarySectionId): void
    {
        $years = YearGroup::where('section_id', $primarySectionId)->pluck('id', 'name');
        foreach (self::CPA as $name => $data) {
            foreach ($data['criteria'] as $i => [$criterion, $description]) {
                SchemeCpaCriterion::create([
                    'scheme_version_id' => $version->id, 'subject_id' => $subjects[$name]->id,
                    'name' => $criterion, 'description' => $description, 'sort' => $i + 1,
                ]);
            }
            foreach ($data['years'] as $year) {
                if ($years->has("Year {$year}")) {
                    SchemeSubjectYearGroup::create(['scheme_version_id' => $version->id, 'subject_id' => $subjects[$name]->id, 'year_group_id' => $years["Year {$year}"]]);
                }
            }
        }
    }

    /** Links that came from a default and hold no ratings follow the new version; locked ones stay. */
    private function moveDefaultLinks(SchemeVersion $from, SchemeVersion $to): void
    {
        $links = LevelTermScheme::where('scheme_version_id', $from->id)->whereNull('locked_at')->where('source', 'default')
            ->whereHas('levelTerm', fn ($q) => $q->where('status', 'open'))->lockForUpdate()->get();
        if ($links->isEmpty()) {
            return;
        }

        LevelTermScheme::whereIn('id', $links->modelKeys())->whereNull('locked_at')->update(['scheme_version_id' => $to->id]);
        AuditService::log(
            null, 'assessment.term_links_moved', AssessmentScheme::class, $to->assessment_scheme_id,
            ['links' => $links->map(fn (LevelTermScheme $l) => $l->auditRow())->all()],
            ['triggered_by' => 'seeder', 'links' => $links->map(fn (LevelTermScheme $l) => ['scheme_version_id' => $to->id] + $l->auditRow())->all()],
        );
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
