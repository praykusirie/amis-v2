<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\ReportComment;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSkillCategory;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Attendance\Models\ReportAttendance;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Models\Enrollment;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reads everything one card prints into a plain array (the payload). A released section reads frozen snapshots only;
 * an unreleased one is computed live and the card is provisional. The payload holds no print date: the date is the day a version is made.
 * Attendance comes only from report_attendance, and a NULL stays NULL.
 */
class CardDataBuilder
{
    public function __construct(private CalculationService $calc) {}

    /** @return array<string, mixed> */
    public function build(Student $student, LevelTerm $levelTerm, ReportTemplate $template, bool $provisional): array
    {
        $levelTerm->loadMissing('term.academicYear');
        $yearId = (int) $levelTerm->term->academic_year_id;
        $enrollment = Enrollment::with('schoolClass.yearGroup.section')->where('student_id', $student->id)->where('academic_year_id', $yearId)->orderByDesc('id')->firstOrFail();
        $class = $enrollment->schoolClass;
        $yearGroup = $class->yearGroup;
        $section = $yearGroup->section;
        $settings = ReportSettings::all();

        $homeroom = ClassStaff::with('user')->where('class_id', $class->id)->where('role', 'homeroom')->orderBy('id')->first()?->user;
        $signatory = $template->config['signatory'] ?? 'primary_head';
        $assets = $this->assets($template, $homeroom?->id);
        $comment = ReportComment::where('student_id', $student->id)->where('level_term_id', $levelTerm->id)->value('class_teacher_notes');

        $data = [
            'template' => ['key' => $template->key, 'version' => $template->version],
            'provisional' => $provisional,
            'school' => ['name' => $settings['reports.school_name'], 'motto' => $settings['reports.school_motto']],
            'student' => [
                'name' => trim($student->first_name.' '.$student->last_name),
                'gender' => $student->gender === 'M' ? 'Male' : 'Female',
                'dob' => in_array('dob', $template->config['header'] ?? [], true) ? Carbon::parse($student->date_of_birth)->format('d/m/Y') : null,
            ],
            'class' => ['year_group' => $yearGroup->name, 'name' => $class->display_name, 'section' => $section->name],
            'term' => ['name' => $levelTerm->term->name, 'academic_year' => $levelTerm->term->academicYear->year_label],
            'homeroom' => $homeroom?->name,
            'comment' => ['label' => $template->config['comment_label'] ?? 'Overall progress', 'text' => $this->clean($comment)],
            'signatories' => $this->signatories($signatory, $settings, $homeroom?->name),
            'assets' => $assets,
            'footer' => str_replace('{section}', $section->name, (string) ($template->config['footer'] ?? '')),
        ];

        $kind = $template->key;
        $data['body'] = match (true) {
            $kind === 'secondary' => $this->secondary($student, $levelTerm, $class->year_group_id, $provisional, $yearId, $template),
            str_starts_with($kind, 'primary') => $this->primary($student, $levelTerm, $class->year_group_id, $provisional, $template),
            default => $this->earlyYears($student, $levelTerm, $class->year_group_id, $template),
        };

        if ($template->printsAttendance()) {
            $att = ReportAttendance::where('student_id', $student->id)->where('term_id', $levelTerm->term_id)->first();
            $data['attendance'] = ['days_of_school' => $att?->days_of_school, 'days_absent' => $att?->days_absent];
        }

        return $data;
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    /**
     * @param  array<string, string>  $settings
     * @return array<string, array<string, string|null>>
     */
    private function signatories(string $signatory, array $settings, ?string $homeroomName): array
    {
        if ($signatory === 'secondary_head') {
            return [
                'homeroom' => ['name' => $homeroomName, 'slot' => 'homeroom'],
                'head' => ['name' => $settings['reports.secondary_head_name'], 'title' => 'Head of Secondary'],
            ];
        }

        return ['head' => ['name' => $settings['reports.primary_head_name'], 'title' => 'Primary Head']];
    }

    /**
     * The images this layout prints, by slot, with the sha256 of each. A missing image is simply absent (printed blank).
     *
     * @return array<string, array{sha256: string, mime: string, slot: string}>
     */
    private function assets(ReportTemplate $template, ?int $homeroomId): array
    {
        $slots = ['logo', 'report_logo', 'stamp'];
        $slots[] = ($template->config['signatory'] ?? '') === 'secondary_head' ? 'secondary_head_signature' : 'primary_head_signature';
        if (($template->config['signatory'] ?? '') === 'secondary_head' && $homeroomId !== null) {
            $slots[] = ReportAsset::slotFor(ReportAsset::SIGNATURE, $homeroomId);
        }

        $out = [];
        foreach (ReportAsset::whereIn('slot', $slots)->get() as $asset) {
            // The teacher's slot name carries a user id; the card calls it "homeroom_signature".
            $key = $asset->kind === ReportAsset::SIGNATURE ? 'homeroom_signature' : $asset->slot;
            $out[$key] = ['sha256' => $asset->sha256, 'mime' => $asset->mime, 'slot' => $asset->slot];
        }
        ksort($out);

        return $out;
    }

    /** @return array<int, array<string, mixed>> subject id => result */
    private function results(Student $student, LevelTerm $levelTerm, bool $provisional): array
    {
        $all = $provisional ? $this->calc->results($levelTerm->id, [$student->id]) : $this->calc->frozenResults($levelTerm->id, [$student->id]);

        $mine = $all[$student->id] ?? [];
        if (collect($mine)->contains('mixed_versions', true)) {
            throw new CardException('mixed_versions');
        }

        return $mine;
    }

    private function schemeVersion(LevelTerm $levelTerm, int $yearGroupId, string $entryKind): ?SchemeVersion
    {
        $with = ['scheme', 'components', 'gradeScale.bands', 'ratingScale.options'];
        $link = LevelTermScheme::where(['level_term_id' => $levelTerm->id, 'year_group_id' => $yearGroupId, 'entry_kind' => $entryKind])->first();
        if ($link !== null) {
            return SchemeVersion::with($with)->find($link->scheme_version_id);
        }

        // No link yet means nothing was entered in this term (a link is made on the first save). A card is a read, so it never creates one:
        // it shows the layout of the year group's default scheme, with blank cells.
        $default = YearGroupSchemeDefault::where(['year_group_id' => $yearGroupId, 'entry_kind' => $entryKind])->first();

        return $default === null ? null : SchemeVersion::with($with)->where('assessment_scheme_id', $default->assessment_scheme_id)->orderByDesc('version')->first();
    }

    /**
     * Bands highest first, each with its printed range. A band runs up to the one above it.
     *
     * @return list<array{label: string, min: int, max: int}>
     */
    private function bands(?SchemeVersion $version): array
    {
        $bands = $version?->gradeScale?->bands->sortByDesc(fn ($b) => (float) $b->min_score)->values() ?? collect();
        $out = [];
        $top = 100;
        foreach ($bands as $band) {
            $min = (int) round((float) $band->min_score);
            $out[] = ['label' => $band->label, 'min' => $min, 'max' => $top];
            $top = $min - 1;
        }

        return $out;
    }

    /** @param  list<array{label: string, min: int, max: int}>  $bands */
    private function letter(array $bands, int|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }
        foreach ($bands as $band) {
            if ($value >= $band['min']) {
                return $band['label'];
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function secondary(Student $student, LevelTerm $levelTerm, int $yearGroupId, bool $provisional, int $yearId, ReportTemplate $template): array
    {
        $results = $this->results($student, $levelTerm, $provisional);
        $version = $this->schemeVersion($levelTerm, $yearGroupId, 'numeric');
        $parts = [];
        foreach ($version?->components->sortBy('sort') ?? [] as $c) {
            $key = $c->group_key ?? $c->key;
            $parts[$key] ??= ['key' => $key, 'weight' => (int) round((float) $c->weight), 'components' => []];
            $parts[$key]['components'][] = $c->key;
        }
        foreach ($parts as $key => &$part) {
            $part['label'] = $template->config['part_labels'][$key] ?? $key;
        }
        unset($part);

        // The student's own subjects: every subject with a result, plus the optional ones assigned this year.
        $ids = collect(array_keys($results))
            ->merge(StudentSubject::where('student_id', $student->id)->where('academic_year_id', $yearId)->pluck('subject_id'))->unique()->values();
        $rows = [];
        foreach (Subject::whereIn('id', $ids)->orderBy('name')->get() as $subject) {
            $r = $results[$subject->id] ?? null;
            $scores = $r['scores'] ?? [];
            $cells = [];
            foreach ($parts as $key => $part) {
                $has = array_intersect($part['components'], array_keys($scores)) !== [];
                $cells[$key] = $has ? $this->num($r['parts'][$key] ?? 0) : null;
            }
            $rows[] = [
                'subject' => $subject->name, 'parts' => $cells,
                'average' => $scores === [] ? null : $this->num($r['final'] ?? null), 'grade' => $scores === [] ? null : ($r['grade'] ?? null),
            ];
        }

        return [
            'parts' => array_values($parts),
            'rows' => $rows,
            'bands' => $this->bands($version),
            'criteria' => 'Grading Criteria: '.collect($parts)->map(fn ($p) => "{$p['label']} {$p['weight']}%")->implode(' | '),
        ];
    }

    /** A whole number for print: the calculator already rounded to whole numbers for weighted schemes. */
    private function num(int|float|string|null $v): int|float|null
    {
        if ($v === null || $v === '') {
            return null;
        }

        return $v == (int) $v ? (int) $v : (float) $v;
    }

    /** @return array<string, mixed> */
    private function primary(Student $student, LevelTerm $levelTerm, int $yearGroupId, bool $provisional, ReportTemplate $template): array
    {
        $results = $this->results($student, $levelTerm, $provisional);
        $version = $this->schemeVersion($levelTerm, $yearGroupId, 'numeric');
        $bands = $this->bands($version);
        $sectionId = $version?->scheme?->section_id;
        $subjects = Subject::when($sectionId, fn ($q) => $q->where('section_id', $sectionId))->whereIn('name', $template->config['subject_order'] ?? [])->pluck('id', 'name');

        $rows = [];
        foreach ($template->config['subject_order'] ?? [] as $name) {
            $r = isset($subjects[$name]) ? ($results[$subjects[$name]] ?? null) : null;
            $row = ['subject' => $name, 'cells' => null];
            if ($r !== null) {
                $cells = [];
                foreach (['monthly', 'midterm', 'endterm'] as $key) {
                    $absent = in_array($key, $r['absent'] ?? [], true);
                    $v = $absent ? null : ($r['scores'][$key] ?? null);
                    $cells[$key] = ['value' => $this->num($v), 'letter' => $this->letter($bands, $v), 'absent' => $absent];
                }
                $avg = $r['card_value'] ?? null;
                $cells['average'] = ['value' => $avg, 'letter' => $avg === null ? null : ($r['grade'] ?? $this->letter($bands, $avg)), 'absent' => false];
                $row['cells'] = $cells;
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'bands' => $bands, 'cpa' => $this->cpa($student, $levelTerm, $yearGroupId, $template)];
    }

    /** @return list<array<string, mixed>> */
    private function cpa(Student $student, LevelTerm $levelTerm, int $yearGroupId, ReportTemplate $template): array
    {
        $version = $this->schemeVersion($levelTerm, $yearGroupId, 'cpa');
        if ($version === null) {
            return [];
        }
        $ratings = CpaRating::where('student_id', $student->id)->where('level_term_id', $levelTerm->id)->pluck('rating_option_id', 'criterion_id');
        $options = RatingScaleOption::whereIn('id', $ratings->filter()->values())->pluck('label', 'id');
        $scale = $version->ratingScale?->options->sortBy('sort')->pluck('label')->values()->all() ?? [];
        $criteria = SchemeCpaCriterion::with('subject')->where('scheme_version_id', $version->id)->orderBy('sort')->get()->groupBy(fn ($c) => $c->subject->name);

        $out = [];
        foreach ($template->config['cpa_subjects'] ?? [] as $name) {
            $out[] = [
                'subject' => $name, 'scale' => $scale,
                'criteria' => ($criteria[$name] ?? collect())->map(fn ($c) => [
                    'name' => $c->name, 'description' => $c->description, 'rating' => $options[$ratings[$c->id] ?? 0] ?? null,
                ])->values()->all(),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function earlyYears(Student $student, LevelTerm $levelTerm, int $yearGroupId, ReportTemplate $template): array
    {
        $version = $this->schemeVersion($levelTerm, $yearGroupId, 'skill');
        if ($version === null) {
            return ['categories' => [], 'scale' => []];
        }
        $ratings = SkillRating::where('student_id', $student->id)->where('level_term_id', $levelTerm->id)->pluck('rating_option_id', 'competency_id');
        $options = RatingScaleOption::whereIn('id', $ratings->filter()->values())->pluck('label', 'id');
        $skills = SchemeSkillCompetency::where('scheme_version_id', $version->id)->orderBy('sort')->get()->groupBy('category_id');

        $categories = SchemeSkillCategory::where('scheme_version_id', $version->id)->orderBy('sort')->get()->map(fn ($cat) => [
            'name' => $cat->name,
            'skills' => ($skills[$cat->id] ?? collect())->map(fn ($s) => ['label' => $s->report_label, 'rating' => $options[$ratings[$s->id] ?? 0] ?? null])->values()->all(),
        ])->values()->all();

        /** @var Collection<int, RatingScaleOption> $scaleOptions */
        $scaleOptions = $version->ratingScale?->options->sortBy('sort') ?? collect();

        return [
            'categories' => $categories,
            'scale' => $scaleOptions->map(fn ($o) => ['label' => $o->label, 'description' => $o->description, 'legend' => $o->legend])->values()->all(),
            'show_scale_box' => isset($template->config['scale_box']),
        ];
    }
}
