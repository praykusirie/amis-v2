<?php

namespace App\Modules\Legacy\Services;

use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Legacy\Support\Term1Scope;
use Illuminate\Support\Facades\DB;

/**
 * [13c R6, R9] Where a student stands in Term 1 (year group, section, level term) and what the term's scheme links offer.
 * Everything is loaded once, or once per chunk of students; nothing is looked up per row.
 */
final class Term1Placement
{
    /** @var array<int, array{yg: int, section_id: int, section: string, level: string, lt: int, classes: list<int>, class: int}|null> */
    private array $place = [];

    /** @var array<int, true> students whose placement comes from an active enrolment */
    private array $active = [];

    /** @var array<string, true> "student|subject" optional subjects a student takes this year */
    private array $taken = [];

    /** @var array<string, LevelTermScheme> "yearGroup|kind" */
    private array $links = [];

    /** @var array<int, array{section_id: int, is_active: bool, is_optional: bool}> */
    private array $subjects = [];

    /** @var array<int, array<string, int>> version => key => component id */
    private array $components = [];

    /** @var array<int, array<int, true>> version => report subject ids */
    private array $reportSubjects = [];

    /** @var array<int, array<string, int>> version => "subject|name" => criterion id (a null subject when ambiguous is not stored) */
    private array $criteria = [];

    /** @var array<int, array<string, true>> version => "subject|yearGroup" */
    /** @var array<int, array<string, bool>> */
    private array $offered = [];

    /** @var array<int, array<string, int>> version => competency legacy name => id */
    private array $competencies = [];

    /** @var array<int, array<string, int>> version => option label => id */
    private array $options = [];

    public function __construct(private Term1Scope $scope)
    {
        foreach (LevelTermScheme::whereIn('level_term_id', array_map(fn ($l) => $l->id, $this->scope->levelTerms))->get() as $link) {
            $this->links["{$link->year_group_id}|{$link->entry_kind}"] = $link;
        }
        foreach (DB::table('subjects')->get(['id', 'section_id', 'is_active', 'is_optional']) as $s) {
            $this->subjects[(int) $s->id] = ['section_id' => (int) $s->section_id, 'is_active' => (bool) $s->is_active, 'is_optional' => (bool) $s->is_optional];
        }
    }

    /** @param  list<int>  $students */
    public function load(array $students): void
    {
        $new = array_values(array_filter(array_unique($students), fn ($id) => ! array_key_exists($id, $this->place)));
        if ($new === []) {
            return;
        }
        foreach ($new as $id) {
            $this->place[$id] = null;
        }
        $rows = DB::table('student_enrollments as e')
            ->join('classes as c', 'c.id', '=', 'e.class_id')->join('year_groups as g', 'g.id', '=', 'c.year_group_id')->join('sections as s', 's.id', '=', 'g.section_id')
            ->where('e.academic_year_id', $this->scope->year->id)->whereIn('e.student_id', $new)->orderBy('e.id')
            ->get(['e.student_id', 'e.status', 'e.class_id', 'g.id as yg', 's.id as section_id', 's.code']);
        foreach ($rows as $e) {
            $id = (int) $e->student_id;
            $classes = array_merge($this->place[$id]['classes'] ?? [], [(int) $e->class_id]);
            // The active enrolment decides the year group; without one, the latest row does.
            if (isset($this->active[$id])) {
                $this->place[$id]['classes'] = $classes;

                continue;
            }
            $level = EntryKinds::level((string) $e->code);
            $this->place[$id] = ['yg' => (int) $e->yg, 'section_id' => (int) $e->section_id, 'section' => (string) $e->code, 'level' => $level,
                'lt' => $this->scope->levelTermId($level), 'classes' => $classes, 'class' => (int) $e->class_id];
            if ($e->status === 'active') {
                $this->active[$id] = true;
            }
        }
        foreach (DB::table('student_subjects')->where('academic_year_id', $this->scope->year->id)->whereIn('student_id', $new)->get(['student_id', 'subject_id']) as $t) {
            $this->taken["{$t->student_id}|{$t->subject_id}"] = true;
        }
    }

    /** @return array{yg: int, section_id: int, section: string, level: string, lt: int, classes: list<int>, class: int}|null */
    public function placement(int $student): ?array
    {
        return $this->place[$student] ?? null;
    }

    /** @param  array{yg: int}  $p */
    public function link(array $p, string $kind): ?LevelTermScheme
    {
        return $this->links["{$p['yg']}|{$kind}"] ?? null;
    }

    public function componentId(LevelTermScheme $link, string $key): ?int
    {
        $v = $link->scheme_version_id;
        $this->components[$v] ??= DB::table('scheme_components')->where('scheme_version_id', $v)->pluck('id', 'key')->map(fn ($i) => (int) $i)->all();

        return $this->components[$v][$key] ?? null;
    }

    /**
     * Why this student's mark in this subject cannot be placed in this scheme, or null when it can.
     *
     * @param  array{section_id: int}  $p
     */
    public function subjectCode(int $student, int $subject, array $p, LevelTermScheme $link): ?string
    {
        $s = $this->subjects[$subject] ?? null;
        if ($s === null || ! $s['is_active'] || $s['section_id'] !== $p['section_id']) {
            return 'SUBJECT_NOT_OFFERED';
        }
        $report = $this->reportSubjectIds($link);
        if ($report !== [] && ! isset($report[$subject])) {
            return 'SUBJECT_NOT_OFFERED';
        }
        if ($s['is_optional'] && ! isset($this->taken["{$student}|{$subject}"])) {
            return 'OPTIONAL_NOT_TAKEN';
        }

        return null;
    }

    /** @return array<int, true> */
    public function reportSubjectIds(LevelTermScheme $link): array
    {
        $v = $link->scheme_version_id;
        $this->reportSubjects[$v] ??= array_fill_keys(DB::table('scheme_report_subjects')->where('scheme_version_id', $v)->pluck('subject_id')->map(fn ($i) => (int) $i)->all(), true);

        return $this->reportSubjects[$v];
    }

    /**
     * The subjects a class-wide absence covers for this student: the scheme's report subjects, optional ones only if taken.
     *
     * @param  array<string, mixed>  $p
     * @return list<int>
     */
    public function absenceSubjects(int $student, array $p, LevelTermScheme $link): array
    {
        $out = [];
        foreach (array_keys($this->reportSubjectIds($link)) as $id) {
            if ($this->subjectCode($student, $id, $p, $link) === null) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /** @param  array{yg: int}  $p */
    public function criterionId(LevelTermScheme $link, array $p, int $subject, string $name): ?int
    {
        $v = $link->scheme_version_id;
        $this->criteria[$v] ??= DB::table('scheme_cpa_criteria')->where('scheme_version_id', $v)->get(['id', 'subject_id', 'name'])
            ->mapWithKeys(fn ($c) => ["{$c->subject_id}|".mb_strtolower(trim($c->name)) => (int) $c->id])->all();
        $this->offered[$v] ??= DB::table('scheme_subject_year_groups')->where('scheme_version_id', $v)->get(['subject_id', 'year_group_id'])
            ->mapWithKeys(fn ($o) => ["{$o->subject_id}|{$o->year_group_id}" => true])->all();
        if (! isset($this->offered[$v]["{$subject}|{$p['yg']}"])) {
            return null;
        }

        return $this->criteria[$v]["{$subject}|".mb_strtolower(trim($name))] ?? null;
    }

    public function competencyId(LevelTermScheme $link, string $name): ?int
    {
        $v = $link->scheme_version_id;
        $this->competencies[$v] ??= DB::table('scheme_skill_competencies')->where('scheme_version_id', $v)->get(['id', 'legacy_name'])
            ->mapWithKeys(fn ($c) => [mb_strtolower(trim($c->legacy_name)) => (int) $c->id])->all();

        return $this->competencies[$v][mb_strtolower(trim($name))] ?? null;
    }

    public function optionId(LevelTermScheme $link, string $label): ?int
    {
        $v = $link->scheme_version_id;
        $this->options[$v] ??= DB::table('rating_scale_options')
            ->where('rating_scale_id', DB::table('scheme_versions')->where('id', $v)->value('rating_scale_id'))->get(['id', 'label'])
            ->mapWithKeys(fn ($o) => [mb_strtolower(trim($o->label)) => (int) $o->id])->all();

        return $this->options[$v][mb_strtolower(trim($label))] ?? null;
    }

    public function subjectKnown(int $subject): bool
    {
        return isset($this->subjects[$subject]);
    }
}
