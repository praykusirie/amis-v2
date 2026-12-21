<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Section;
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

    /** @return list<array{value: string, label: string}> */
    public static function subjects(): array
    {
        return Subject::with('section:id,name')->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Subject $s) => ['value' => (string) $s->id, 'label' => "{$s->name} ({$s->section->name})"])->all();
    }

    /** @return list<array{value: string, label: string}> */
    public static function sections(?ReportScope $scope = null): array
    {
        return Section::orderBy('sort_order')->get(['id', 'name'])
            ->map(fn (Section $s) => ['value' => (string) $s->id, 'label' => $s->name])->all();
    }
}
