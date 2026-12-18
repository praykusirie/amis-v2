<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Services\CalculationService;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** What the marks page shows. Reads only: opening a sheet never creates a term link. */
class MarkGrid
{
    public function __construct(private CalculationService $calculation, private EntryWindow $window) {}

    /**
     * @return array{terms: list<array<string, mixed>>, term: array<string, mixed>|null, classes: list<array<string, mixed>>, grid: array<string, mixed>}
     */
    public function build(User $user, ?int $termId, ?int $classId, ?int $subjectId): array
    {
        $levelTerms = LevelTerm::with('term.academicYear')->where('level', 'secondary')->orderByDesc('id')->get();
        $currentId = CurrentLevelTerm::where('level', 'secondary')->value('level_term_id');
        $term = $levelTerms->firstWhere('id', $termId) ?? $levelTerms->firstWhere('id', $currentId);
        $terms = $levelTerms->map(fn (LevelTerm $t) => [
            'id' => $t->id, 'name' => "{$t->term->name}, {$t->term->academicYear->year_label}", 'current' => $t->id === $currentId,
        ])->values()->all();

        if ($term === null) {
            return ['terms' => $terms, 'term' => null, 'classes' => [], 'classes_note' => null, 'grid' => $this->empty('no_term', 'There is no secondary term yet.')];
        }

        $access = new MarkAccess($user, (int) $term->term->academic_year_id);
        $classes = $this->classList($access);

        return [
            'terms' => $terms,
            'term' => ['id' => $term->id, 'current' => $term->id === $currentId],
            'classes' => $classes['list'],
            'classes_note' => $classes['note'],
            'grid' => $classId === null || $subjectId === null
                ? $this->empty('no_selection', 'Choose a class and a subject.')
                : $this->sheet($user, $access, $term, $classes['models'][$classId] ?? null, $subjectId),
        ];
    }

    /** The class and subject the user may open, or null when they may not (a 403). */
    public function allowed(User $user, int $termId, int $classId, int $subjectId): bool
    {
        $term = LevelTerm::with('term')->find($termId);
        $class = SchoolClass::with('yearGroup.section')->find($classId);
        $subject = Subject::find($subjectId);

        return $term && $class && $subject
            && (new MarkAccess($user, (int) $term->term->academic_year_id))->canView($class, $subject)
            && $subject->section_id === $class->yearGroup->section_id && $subject->is_active
            && EntryKinds::level($class->yearGroup->section->code) === 'secondary';
    }

    /** @return array{list: list<array<string, mixed>>, models: array<int, SchoolClass>, note: string|null} */
    private function classList(MarkAccess $access): array
    {
        $classes = SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            ->filter(fn (SchoolClass $c) => EntryKinds::level($c->yearGroup->section->code) === 'secondary')
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->sort_order, $c->stream])->values();
        $subjects = Subject::where('is_active', true)->whereIn('section_id', $classes->pluck('yearGroup.section_id'))->orderBy('name')->get()->groupBy('section_id');

        $list = [];
        foreach ($classes as $class) {
            $open = ($subjects[$class->yearGroup->section_id] ?? collect())->filter(fn (Subject $s) => $access->canView($class, $s));
            if ($open->isNotEmpty()) {
                $list[] = [
                    'id' => $class->id, 'name' => trim($class->yearGroup->name.' '.$class->stream),
                    'subjects' => $open->map(fn (Subject $s) => ['id' => $s->id, 'name' => $s->name])->values()->all(),
                ];
            }
        }

        return ['list' => $list, 'models' => $classes->keyBy('id')->all(), 'note' => $list === [] ? $this->whyEmpty($classes->isEmpty(), $subjects->isEmpty()) : null];
    }

    /** The cause, so the page can say what to do instead of showing empty lists. */
    private function whyEmpty(bool $noClasses, bool $noSubjects): string
    {
        return match (true) {
            $noClasses => 'No secondary classes have been created yet. An administrator can add them under Classes.',
            $noSubjects => 'No subjects have been set up for this section yet.',
            default => 'You have no classes or subjects assigned for this academic year. Ask an administrator.',
        };
    }

    /** @return array<string, mixed> */
    private function sheet(User $user, MarkAccess $access, LevelTerm $term, ?SchoolClass $class, int $subjectId): array
    {
        $subject = Subject::find($subjectId);
        if ($class === null || $subject === null) {
            return $this->empty('no_selection', 'Choose a class and a subject.');
        }
        $group = $class->yearGroup;
        $version = $this->version($term, $group->id);
        if ($version === null) {
            return $this->empty('no_scheme', "No scheme is set for {$group->name}. Ask an administrator to set the default on the Term schemes page.");
        }

        $yearId = (int) $term->term->academic_year_id;
        $ids = MarkRoster::studentIds($class, $subject, $yearId);
        $components = SchemeComponent::where('scheme_version_id', $version->id)->orderBy('sort')->get();

        $editable = $access->canEnter($class, $subject);
        $message = $editable ? null : 'You can view these marks but not change them.';
        if ($editable) {
            try {
                $this->window->assertOpen($term->id, $user);
            } catch (EntryLockedException $e) {
                [$editable, $message] = [false, $e->getMessage()];
            }
        }

        $base = [
            'state' => $ids === [] ? 'no_students' : 'ready', 'message' => $ids === [] ? 'No students are on this class list for this subject.' : $message,
            'editable' => $editable && $ids !== [],
            'columns' => $components->map(fn (SchemeComponent $c) => ['id' => $c->id, 'key' => $c->key, 'label' => $c->label, 'group' => $c->group_key])->values()->all(),
            'parts' => $this->parts($components),
            'students' => [],
        ];
        if ($ids === []) {
            return $base;
        }
        if ($message !== null) {
            $base['message'] = $message;
        }

        $scores = NumericScore::where('level_term_id', $term->id)->where('subject_id', $subject->id)
            ->whereIn('student_id', $ids)->whereIn('scheme_component_id', $components->pluck('id'))->get()->groupBy('student_id');
        $results = $this->calculation->results($term->id, $ids);

        $base['students'] = Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->map(function (Student $s) use ($scores, $results, $subject) {
            $cells = [];
            foreach ($scores->get($s->id, collect()) as $score) {
                $cells[$score->scheme_component_id] = [
                    'value' => $score->status === 'entered' ? (int) round((float) $score->value) : null, 'version' => (int) $score->version,
                ];
            }
            $r = $results[$s->id][$subject->id] ?? [];

            return [
                'id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number, 'cells' => (object) $cells,
                'result' => ['final' => $r['final'] ?? null, 'grade' => $r['grade'] ?? null, 'parts' => (object) ($r['parts'] ?? [])],
            ];
        })->values()->all();

        return $base;
    }

    /** The term's own link decides the columns; before the first mark, the year group's default does. */
    private function version(LevelTerm $term, int $yearGroupId): ?SchemeVersion
    {
        $link = LevelTermScheme::where(['level_term_id' => $term->id, 'year_group_id' => $yearGroupId, 'entry_kind' => 'numeric'])->first();
        if ($link) {
            return SchemeVersion::find($link->scheme_version_id);
        }
        $default = YearGroupSchemeDefault::where(['year_group_id' => $yearGroupId, 'entry_kind' => 'numeric'])->first();

        return $default ? SchemeVersion::where('assessment_scheme_id', $default->assessment_scheme_id)->orderByDesc('version')->first() : null;
    }

    /**
     * @param  Collection<int, SchemeComponent>  $components
     * @return list<array{key: string, label: string}>
     */
    private function parts(Collection $components): array
    {
        return $components->map(fn (SchemeComponent $c) => $c->group_key !== null
            ? ['key' => $c->group_key, 'label' => Str::headline($c->group_key)]
            : ['key' => $c->key, 'label' => $c->label])->unique('key')->values()->all();
    }

    /** @return array<string, mixed> */
    private function empty(string $state, string $message): array
    {
        return ['state' => $state, 'message' => $message, 'editable' => false, 'columns' => [], 'parts' => [], 'students' => []];
    }
}
