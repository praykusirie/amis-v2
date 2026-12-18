<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;

/** Who is absent for which assessment, per class of the current primary term. Reads only. */
class AbsenceSheet
{
    public function __construct(private MarkGrid $grid, private EntryWindow $window) {}

    /**
     * @return array{term: array<string, mixed>|null, classes: list<array<string, mixed>>, sheet: array<string, mixed>|null}
     */
    public function build(User $user, ?int $classId): array
    {
        $term = LevelTerm::with('term')->find(CurrentLevelTerm::where('level', 'primary')->value('level_term_id'));
        if ($term === null) {
            return ['term' => null, 'classes' => [], 'sheet' => null];
        }

        $access = new MarkAccess($user, (int) $term->term->academic_year_id);
        $classes = SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            ->filter(fn (SchoolClass $c) => in_array('numeric', EntryKinds::for($c->yearGroup->section->code), true) && $access->canMarkAbsence($c))
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->sort_order, $c->stream])->values();

        return [
            'term' => ['id' => $term->id],
            'classes' => $classes->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => trim($c->yearGroup->name.' '.$c->stream)])->all(),
            'sheet' => $classId === null ? null : $this->sheet($user, $term, $classes->firstWhere('id', $classId)),
        ];
    }

    /** True when the user may open this class's absences. */
    public function allowed(User $user, int $classId): bool
    {
        $term = LevelTerm::with('term')->find(CurrentLevelTerm::where('level', 'primary')->value('level_term_id'));
        $class = SchoolClass::with('yearGroup.section')->find($classId);

        return $term && $class && (new MarkAccess($user, (int) $term->term->academic_year_id))->canMarkAbsence($class);
    }

    /** @return array<string, mixed>|null */
    private function sheet(User $user, LevelTerm $term, ?SchoolClass $class): ?array
    {
        if ($class === null) {
            return null;
        }
        $version = $this->grid->version($term, $class->year_group_id);
        if ($version === null) {
            return ['state' => 'no_scheme', 'message' => "No scheme is set for {$class->yearGroup->name}.", 'editable' => false, 'columns' => [], 'students' => []];
        }

        $components = SchemeComponent::where('scheme_version_id', $version->id)->orderBy('sort')->get();
        $message = null;
        $termOpen = true;
        try {
            $this->window->assertOpen($term->id, $user);
        } catch (EntryLockedException $e) {
            [$termOpen, $message] = [false, $e->getMessage()];
        }

        $ids = MarkRoster::classStudentIds($class, (int) $term->term->academic_year_id);
        $absent = NumericScore::where('level_term_id', $term->id)->where('status', 'absent')->whereIn('subject_id', SchemeReportSubject::where('scheme_version_id', $version->id)->select('subject_id'))->whereIn('student_id', $ids)
            ->whereIn('scheme_component_id', $components->pluck('id'))->get(['student_id', 'scheme_component_id'])
            ->groupBy('student_id')->map(fn ($rows) => $rows->pluck('scheme_component_id')->flip());

        return [
            'state' => $ids === [] ? 'no_students' : 'ready',
            'message' => $ids === [] ? 'No students are on this class list.' : $message,
            'editable' => $termOpen && $ids !== [],
            'columns' => $components->map(fn (SchemeComponent $c) => ['id' => $c->id, 'key' => $c->key, 'label' => $c->label, 'open' => $termOpen && $this->open($term, $user, $c)])->values()->all(),
            'students' => Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->map(fn (Student $s) => [
                'id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number,
                'absent' => (object) $components->mapWithKeys(fn (SchemeComponent $c) => [$c->id => isset($absent[$s->id][$c->id])])->all(),
            ])->all(),
        ];
    }

    private function open(LevelTerm $term, User $user, SchemeComponent $component): bool
    {
        try {
            $this->window->assertOpen($term->id, $user, $component);

            return true;
        } catch (EntryLockedException) {
            return false;
        }
    }
}
