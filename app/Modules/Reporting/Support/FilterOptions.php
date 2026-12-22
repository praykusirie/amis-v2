<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Models\StudentSubject;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;

/** The dropdown lists the report filters share. Lists are limited to what the user's scope allows; the definition still re-checks the chosen value. */
final class FilterOptions
{
    /** @return list<array{value: string, label: string}> */
    public static function years(): array
    {
        return AcademicYear::orderByDesc('start_date')->get(['id', 'year_label'])
            ->map(fn (AcademicYear $y) => ['value' => (string) $y->id, 'label' => $y->year_label])->all();
    }

    /** @return list<array{value: string, label: string, group: string}> the group is the academic year id, so the page can show only that year's terms */
    public static function terms(): array
    {
        return Term::with('academicYear:id,year_label')->orderByDesc('academic_year_id')->orderBy('sort_order')->get()
            ->map(fn (Term $t) => ['value' => (string) $t->id, 'label' => "{$t->academicYear->year_label} · {$t->name}", 'group' => (string) $t->academic_year_id])->all();
    }

    /** The term of the current secondary term when it belongs to the chosen year; otherwise none. */
    public static function defaultTermId(?int $yearId): ?string
    {
        $termId = LevelTerm::whereKey(CurrentLevelTerm::where('level', 'secondary')->value('level_term_id'))->value('term_id');

        return $termId !== null && Term::whereKey($termId)->where('academic_year_id', $yearId)->exists() ? (string) $termId : null;
    }

    /** @return list<array{value: string, label: string}> */
    public static function classes(ReportScope $scope): array
    {
        $ids = $scope->classIds();

        return SchoolClass::with('yearGroup')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->get()->sortBy(fn (SchoolClass $c) => [$c->yearGroup->sort_order, $c->stream])->values()
            ->map(fn (SchoolClass $c) => ['value' => (string) $c->id, 'label' => $c->display_name])->all();
    }

    /**
     * Each subject lists the classes it applies to, so the page offers only the subjects of the chosen class: the class's section,
     * an optional subject only where pupils of that class take it, and for a subject teacher only their assigned pairs.
     * Optional subjects are matched over all years, because the year is chosen on the page after this list is built.
     *
     * @return list<array{value: string, label: string, classes: list<string>}>
     */
    public static function subjects(ReportScope $scope): array
    {
        $ids = $scope->classIds();
        $classes = SchoolClass::with('yearGroup:id,section_id')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->get(['id', 'year_group_id']);
        $taken = StudentSubject::select('subject_id', 'class_id')->distinct()->get()
            ->groupBy('subject_id')->map(fn ($rows) => $rows->pluck('class_id')->map(fn ($id) => (int) $id)->all());

        $options = [];
        foreach (Subject::with('section:id,name')->where('is_active', true)->orderBy('name')->orderBy('id')->get() as $subject) {
            $applies = $classes
                ->filter(function (SchoolClass $c) use ($scope, $subject, $taken) {
                    $allowed = $scope->subjectIds($c->id);
                    if ($allowed !== null) {
                        return in_array($subject->id, $allowed, true);
                    }

                    return $c->yearGroup->section_id === $subject->section_id
                        && (! $subject->is_optional || in_array($c->id, $taken[$subject->id] ?? [], true));
                })
                ->map(fn (SchoolClass $c) => (string) $c->id)->values()->all();
            if ($applies !== []) {
                $options[] = ['value' => (string) $subject->id, 'label' => "{$subject->name} ({$subject->section->name})", 'classes' => $applies];
            }
        }

        return $options;
    }

    /** @return list<array{value: string, label: string}> */
    public static function sections(?ReportScope $scope = null): array
    {
        return Section::orderBy('sort_order')->get(['id', 'name'])
            ->map(fn (Section $s) => ['value' => (string) $s->id, 'label' => $s->name])->all();
    }
}
