<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Services\CardLock;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * What the CPA ratings page shows: the current primary term only (no year or term pickers).
 * Reads only: opening a sheet never creates a term link. A teacher sees the classes and subjects
 * they are assigned; the primary leaders see every class with the subjects offered there.
 */
class CpaGrid
{
    public function __construct(private EntryWindow $window) {}

    /**
     * @return array{term: array<string, mixed>|null, classes: list<array<string, mixed>>, classes_note: string|null, grid: array<string, mixed>}
     */
    public function build(User $user, ?int $classId, ?int $subjectId): array
    {
        $term = LevelTerm::with('term')->find(CurrentLevelTerm::where('level', 'primary')->value('level_term_id'));
        if ($term === null) {
            return ['term' => null, 'classes' => [], 'classes_note' => null, 'grid' => $this->empty('no_term', 'There is no primary term yet.')];
        }

        $access = new MarkAccess($user, (int) $term->term->academic_year_id);
        $classes = $this->classList($term, $access);

        return [
            'term' => ['id' => $term->id, 'current' => true],
            'classes' => $classes['list'],
            'classes_note' => $classes['note'],
            'grid' => $classId === null || $subjectId === null
                ? $this->empty('no_selection', 'Choose a class and a subject.')
                : $this->sheet($user, $access, $term, $classes['models'][$classId] ?? null, $subjectId),
        ];
    }

    /** The class and subject the user may open, or false when they may not (a 403). */
    public function allowed(User $user, int $termId, int $classId, int $subjectId): bool
    {
        $term = LevelTerm::with('term')->find($termId);
        $class = SchoolClass::with('yearGroup.section')->find($classId);
        $subject = Subject::find($subjectId);
        if (! $term || ! $class || ! $subject || ! $subject->is_active || $subject->section_id !== $class->yearGroup->section_id
            || ! in_array('cpa', EntryKinds::for($class->yearGroup->section->code), true) || EntryKinds::level($class->yearGroup->section->code) !== $term->level) {
            return false;
        }
        $version = $this->version($term, $class->year_group_id);

        return Gate::forUser($user)->allows('viewRatings', [CpaRating::class, $class, $subject, (int) $term->term->academic_year_id])
            && $version !== null && $this->offered([$version->id])->has("{$version->id}:{$class->year_group_id}:{$subject->id}");
    }

    /** @return array{list: list<array<string, mixed>>, models: array<int, SchoolClass>, note: string|null} */
    private function classList(LevelTerm $term, MarkAccess $access): array
    {
        $classes = SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            ->filter(fn (SchoolClass $c) => in_array('cpa', EntryKinds::for($c->yearGroup->section->code), true))
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->sort_order, $c->stream])->values();

        $versions = [];
        foreach ($classes->pluck('year_group_id')->unique() as $yearGroupId) {
            $versions[$yearGroupId] = $this->version($term, $yearGroupId)?->id;
        }
        $offered = $this->offered(array_values(array_filter($versions)));
        $subjects = Subject::where('is_active', true)->whereIn('id', $offered->pluck('subject_id')->unique())->orderBy('name')->get()->keyBy('id');

        $list = [];
        foreach ($classes as $class) {
            $open = $offered->filter(fn (SchemeSubjectYearGroup $o) => $o->scheme_version_id === ($versions[$class->year_group_id] ?? null) && $o->year_group_id === $class->year_group_id)
                ->map(fn (SchemeSubjectYearGroup $o) => $subjects->get($o->subject_id))->filter()
                ->filter(fn (Subject $s) => $access->canEnterPrimary($class, $s))->sortBy('name')->values();
            if ($open->isNotEmpty()) {
                $list[] = [
                    'id' => $class->id, 'name' => trim($class->yearGroup->name.' '.$class->stream),
                    'subjects' => $open->map(fn (Subject $s) => ['id' => $s->id, 'name' => $s->name])->all(),
                ];
            }
        }

        return ['list' => $list, 'models' => $classes->keyBy('id')->all(), 'note' => $list === [] ? $this->whyEmpty($classes->isEmpty(), $subjects->isEmpty()) : null];
    }

    /**
     * @param  list<int>  $versionIds
     * @return Collection<string, SchemeSubjectYearGroup> keyed version:yearGroup:subject
     */
    private function offered(array $versionIds)
    {
        return SchemeSubjectYearGroup::whereIn('scheme_version_id', $versionIds)->get()
            ->keyBy(fn (SchemeSubjectYearGroup $o) => "{$o->scheme_version_id}:{$o->year_group_id}:{$o->subject_id}");
    }

    private function whyEmpty(bool $noClasses, bool $noSubjects): string
    {
        return match (true) {
            $noClasses => 'No classes have been created yet. An administrator can add them under Classes.',
            $noSubjects => 'No CPA subjects have been set up for this section yet.',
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
        $version = $this->version($term, $class->year_group_id);
        if ($version === null) {
            return $this->empty('no_scheme', "No scheme is set for {$class->yearGroup->name}. Ask an administrator to set the default on the Term schemes page.");
        }

        $ids = MarkRoster::studentIds($class, $subject, (int) $term->term->academic_year_id);
        $criteria = SchemeCpaCriterion::where('scheme_version_id', $version->id)->where('subject_id', $subject->id)->orderBy('sort')->get();
        $options = RatingScaleOption::where('rating_scale_id', $version->rating_scale_id)->orderBy('sort')->get();

        $editable = $access->canEnterPrimary($class, $subject);
        $message = null;
        if ($editable) {
            try {
                $this->window->assertOpen($term->id, $user);
                app(CardLock::class)->assertWritable($term->id, (int) $class->yearGroup->section_id, []);
            } catch (EntryLockedException $e) {
                [$editable, $message] = [false, $e->getMessage()];
            }
        }

        $base = [
            'state' => $ids === [] ? 'no_students' : 'ready',
            'message' => $ids === [] ? 'No students are on this class list.' : $message,
            'editable' => $editable && $ids !== [],
            'columns' => $criteria->map(fn (SchemeCpaCriterion $c) => ['id' => $c->id, 'name' => $c->name, 'description' => $c->description])->all(),
            'options' => $options->map(fn (RatingScaleOption $o) => ['id' => $o->id, 'label' => $o->label, 'description' => $o->description])->all(),
            'students' => [],
        ];
        if ($ids === []) {
            return $base;
        }

        $locked = app(CardLock::class)->lockedForGrid($term->id, (int) $class->yearGroup->section_id, $ids);
        $ratings = CpaRating::where('level_term_id', $term->id)->whereIn('student_id', $ids)->whereIn('criterion_id', $criteria->pluck('id'))->get()->groupBy('student_id');
        $base['students'] = Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->map(function (Student $s) use ($ratings, $locked) {
            $cells = [];
            foreach ($ratings->get($s->id, collect()) as $rating) {
                $cells[$rating->criterion_id] = ['option_id' => $rating->rating_option_id, 'version' => (int) $rating->version];
            }

            return ['id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number, 'cells' => $cells, 'locked' => isset($locked[$s->id])];
        })->values()->all();

        return $base;
    }

    /** The term's own link decides the criteria; before the first rating, the year group's default does. */
    private function version(LevelTerm $term, int $yearGroupId): ?SchemeVersion
    {
        $link = LevelTermScheme::where(['level_term_id' => $term->id, 'year_group_id' => $yearGroupId, 'entry_kind' => 'cpa'])->first();
        if ($link) {
            return SchemeVersion::find($link->scheme_version_id);
        }
        $default = YearGroupSchemeDefault::where(['year_group_id' => $yearGroupId, 'entry_kind' => 'cpa'])->first();

        return $default ? SchemeVersion::where('assessment_scheme_id', $default->assessment_scheme_id)->orderByDesc('version')->first() : null;
    }

    /** @return array<string, mixed> */
    private function empty(string $state, string $message): array
    {
        return ['state' => $state, 'message' => $message, 'editable' => false, 'columns' => [], 'options' => [], 'students' => []];
    }
}
