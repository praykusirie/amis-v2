<?php

namespace App\Modules\Assessment\Support;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeSkillCategory;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Assessment\Services\CardLock;
use App\Modules\Assessment\Services\EntryLockedException;
use App\Modules\Assessment\Services\EntryWindow;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Student;
use Illuminate\Support\Facades\Gate;

/**
 * What the skill ratings page shows: the current primary term only (no year or term pickers).
 * Reads only: opening a sheet never creates a term link. The homeroom or assistant sees their Early Years
 * classes; the primary leaders see every one. Ratings a child earned under another scheme version are kept,
 * not shown, and counted.
 */
class SkillGrid
{
    public function __construct(private EntryWindow $window) {}

    /**
     * @return array{term: array<string, mixed>|null, classes: list<array<string, mixed>>, classes_note: string|null, grid: array<string, mixed>}
     */
    public function build(User $user, ?int $classId): array
    {
        $term = LevelTerm::with('term')->find(CurrentLevelTerm::where('level', 'primary')->value('level_term_id'));
        if ($term === null) {
            return ['term' => null, 'classes' => [], 'classes_note' => null, 'grid' => $this->empty('no_term', 'There is no primary term yet.')];
        }

        $access = new MarkAccess($user, (int) $term->term->academic_year_id);
        $all = SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            ->filter(fn (SchoolClass $c) => in_array('skill', EntryKinds::for($c->yearGroup->section->code), true))
            ->sortBy(fn (SchoolClass $c) => [$c->yearGroup->sort_order, $c->stream])->values();
        $mine = $all->filter(fn (SchoolClass $c) => $access->canRateSkills($c))->values();

        return [
            'term' => ['id' => $term->id, 'current' => true],
            'classes' => $mine->map(fn (SchoolClass $c) => ['id' => $c->id, 'name' => trim($c->yearGroup->name.' '.$c->stream)])->all(),
            'classes_note' => $mine->isEmpty() ? $this->whyEmpty($all->isEmpty()) : null,
            'grid' => $classId === null
                ? $this->empty('no_selection', 'Choose a class.')
                : $this->sheet($user, $access, $term, $mine->firstWhere('id', $classId)),
        ];
    }

    /** The class the user may open, or false when they may not (a 403). */
    public function allowed(User $user, int $termId, int $classId): bool
    {
        $term = LevelTerm::with('term')->find($termId);
        $class = SchoolClass::with('yearGroup.section')->find($classId);
        if (! $term || ! $class || ! in_array('skill', EntryKinds::for($class->yearGroup->section->code), true)
            || EntryKinds::level($class->yearGroup->section->code) !== $term->level) {
            return false;
        }

        return Gate::forUser($user)->allows('viewRatings', [SkillRating::class, $class, (int) $term->term->academic_year_id])
            && $this->version($term, $class->year_group_id) !== null;
    }

    private function whyEmpty(bool $noClasses): string
    {
        return $noClasses
            ? 'No Early Years classes have been created yet. An administrator can add them under Classes.'
            : 'You are not the homeroom or assistant teacher of an Early Years class. Ask an administrator.';
    }

    /** @return array<string, mixed> */
    private function sheet(User $user, MarkAccess $access, LevelTerm $term, ?SchoolClass $class): array
    {
        if ($class === null) {
            return $this->empty('no_selection', 'Choose a class.');
        }
        $version = $this->version($term, $class->year_group_id);
        if ($version === null) {
            return $this->empty('no_scheme', "No scheme is set for {$class->yearGroup->name}. Ask an administrator to set the default on the Term schemes page.");
        }

        $yearId = (int) $term->term->academic_year_id;
        $ids = MarkRoster::classStudentIds($class, $yearId);
        $categories = SchemeSkillCategory::where('scheme_version_id', $version->id)->orderBy('sort')->get();
        $competencies = SchemeSkillCompetency::where('scheme_version_id', $version->id)->orderBy('sort')->get()->groupBy('category_id');
        $options = RatingScaleOption::where('rating_scale_id', $version->rating_scale_id)->orderBy('sort')->get();

        $editable = $access->canRateSkills($class);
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
            'categories' => $categories->map(fn (SchemeSkillCategory $c) => [
                'id' => $c->id, 'name' => $c->name,
                'competencies' => $competencies->get($c->id, collect())->map(fn (SchemeSkillCompetency $k) => [
                    'id' => $k->id, 'label' => $k->report_label, 'name' => $k->legacy_name,
                ])->values()->all(),
            ])->all(),
            'options' => $options->map(fn (RatingScaleOption $o) => ['id' => $o->id, 'label' => $o->label, 'description' => $o->description, 'legend' => $o->legend])->all(),
            'students' => [],
        ];
        if ($ids === []) {
            return $base;
        }

        $locked = app(CardLock::class)->lockedForGrid($term->id, (int) $class->yearGroup->section_id, $ids);
        $shown = $competencies->flatten()->pluck('id');
        $stored = SkillRating::where('level_term_id', $term->id)->whereIn('student_id', $ids)->get();
        $ratings = $stored->whereIn('competency_id', $shown)->groupBy('student_id');
        $hidden = $stored->whereNotIn('competency_id', $shown)->whereNotNull('rating_option_id')->countBy('student_id');
        $base['students'] = Student::whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->map(function (Student $s) use ($ratings, $hidden, $locked) {
            $cells = [];
            foreach ($ratings->get($s->id, collect()) as $rating) {
                $cells[$rating->competency_id] = ['option_id' => $rating->rating_option_id, 'version' => (int) $rating->version];
            }

            return ['id' => $s->id, 'name' => $s->full_name, 'admission_number' => $s->admission_number, 'cells' => $cells, 'hidden_count' => (int) $hidden->get($s->id, 0), 'locked' => isset($locked[$s->id])];
        })->values()->all();

        return $base;
    }

    /** The term's own link decides the competencies; before the first rating, the year group's default does. */
    private function version(LevelTerm $term, int $yearGroupId): ?SchemeVersion
    {
        $link = LevelTermScheme::where(['level_term_id' => $term->id, 'year_group_id' => $yearGroupId, 'entry_kind' => 'skill'])->first();
        if ($link) {
            return SchemeVersion::find($link->scheme_version_id);
        }
        $default = YearGroupSchemeDefault::where(['year_group_id' => $yearGroupId, 'entry_kind' => 'skill'])->first();

        return $default ? SchemeVersion::where('assessment_scheme_id', $default->assessment_scheme_id)->orderByDesc('version')->first() : null;
    }

    /** @return array<string, mixed> */
    private function empty(string $state, string $message): array
    {
        return ['state' => $state, 'message' => $message, 'editable' => false, 'categories' => [], 'options' => [], 'students' => []];
    }
}
