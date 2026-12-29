<?php

namespace Database\Seeders\Demo;

use App\Modules\Assessment\Actions\SaveCpaRatingsAction;
use App\Modules\Assessment\Actions\SaveReportCommentsAction;
use App\Modules\Assessment\Actions\SaveSkillRatingsAction;
use App\Modules\Assessment\Actions\SaveSubjectCommentsAction;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeReportSubject;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Assessment\Support\EntryKinds;
use App\Modules\Core\Models\Subject;

/** Ratings and comments, saved through the app's own actions; used for both terms. */
final class DemoRecords
{
    public function __construct(private DemoContext $c) {}

    public static function mark(int $studentId, int $subjectId, int $componentId): int
    {
        return 35 + DemoContext::pick("{$studentId}:{$subjectId}:{$componentId}", 64);
    }

    /** @return list<Subject> what takes numeric marks: a primary scheme lists its report subjects, a secondary one none */
    public function numericSubjects(string $class, int $schemeVersionId): array
    {
        $listed = SchemeReportSubject::where('scheme_version_id', $schemeVersionId)->pluck('subject_id')->flip();

        return array_values(array_filter($this->c->classSubjects[$class], fn (Subject $s) => $listed->isEmpty() || $listed->has($s->id)));
    }

    /** @param  list<string>  $classes */
    public function cpa(int $term, array $classes): void
    {
        $levelTerm = $this->c->levelTerm($term, 'primary');
        foreach ($classes as $name) {
            if ($this->c->section($name) !== 'primary' || $this->c->pupils($name) === []) {
                continue;
            }
            $class = $this->c->classes[$name];
            $link = app(ResolveTermScheme::class)->resolve($levelTerm, $class->yearGroup, 'cpa', $this->c->admin->id);
            $options = $this->options($link->scheme_version_id);
            $offered = SchemeSubjectYearGroup::where(['scheme_version_id' => $link->scheme_version_id, 'year_group_id' => $class->year_group_id])->pluck('subject_id');
            foreach ($offered as $subjectId) {
                $criteria = SchemeCpaCriterion::where(['scheme_version_id' => $link->scheme_version_id, 'subject_id' => $subjectId])->pluck('id');
                $cells = [];
                foreach ($this->c->pupils($name) as $studentId) {
                    foreach ($criteria as $criterionId) {
                        $cells[] = ['student_id' => $studentId, 'criterion_id' => $criterionId, 'option_id' => $options[DemoContext::pick("{$studentId}:{$criterionId}", count($options))], 'version' => 0];
                    }
                }
                app(SaveCpaRatingsAction::class)->execute(['level_term_id' => $levelTerm->id, 'class_id' => $class->id, 'subject_id' => $subjectId, 'cells' => $cells], $this->c->admin);
            }
        }
    }

    /**
     * @param  list<string>  $classes
     * @param  int|null  $first  only the first so many competencies, for a sheet half done
     */
    public function skills(int $term, array $classes, ?int $first = null): void
    {
        $levelTerm = $this->c->levelTerm($term, 'primary');
        foreach ($classes as $name) {
            if ($this->c->section($name) !== 'early_years' || $this->c->pupils($name) === []) {
                continue;
            }
            $class = $this->c->classes[$name];
            $link = app(ResolveTermScheme::class)->resolve($levelTerm, $class->yearGroup, 'skill', $this->c->admin->id);
            $options = $this->options($link->scheme_version_id);
            $competencies = SchemeSkillCompetency::where('scheme_version_id', $link->scheme_version_id)->orderBy('id')->pluck('id')->take($first ?? PHP_INT_MAX);
            $cells = [];
            foreach ($this->c->pupils($name) as $studentId) {
                foreach ($competencies as $competencyId) {
                    $cells[] = ['student_id' => $studentId, 'competency_id' => $competencyId, 'option_id' => $options[DemoContext::pick("{$studentId}:{$competencyId}", count($options))], 'version' => 0];
                }
            }
            app(SaveSkillRatingsAction::class)->execute(['level_term_id' => $levelTerm->id, 'class_id' => $class->id, 'cells' => $cells], $this->c->admin);
        }
    }

    /** @param  list<string>  $classes */
    public function classComments(int $term, array $classes): void
    {
        foreach ($classes as $name) {
            $pupils = $this->c->pupils($name);
            if ($pupils === []) {
                continue;
            }
            $levelTerm = $this->c->levelTerm($term, EntryKinds::level($this->c->section($name)));
            app(SaveReportCommentsAction::class)->execute([
                'level_term_id' => $levelTerm->id, 'class_id' => $this->c->classes[$name]->id,
                'cells' => array_map(fn (int $id) => ['student_id' => $id, 'version' => 0, 'class_teacher_notes' => 'Demo comment: works steadily and takes part well in class.'], $pupils),
            ], $this->c->admin);
        }
    }

    /** @param  list<string>  $classes  secondary classes only; primary has no subject comments */
    public function subjectComments(int $term, array $classes): void
    {
        $levelTerm = $this->c->levelTerm($term, 'secondary');
        foreach ($classes as $name) {
            if (EntryKinds::level($this->c->section($name)) !== 'secondary') {
                continue;
            }
            foreach ($this->c->classSubjects[$name] as $subject) {
                $takers = $this->c->takers($name, $subject);
                if ($takers === []) {
                    continue;
                }
                app(SaveSubjectCommentsAction::class)->execute([
                    'level_term_id' => $levelTerm->id, 'class_id' => $this->c->classes[$name]->id, 'subject_id' => $subject->id,
                    'cells' => array_map(fn (int $id) => ['student_id' => $id, 'version' => 0, 'strengths' => 'Demo: clear written answers.', 'areas_for_improvement' => 'Demo: show the working.'], $takers),
                ], $this->c->admin);
            }
        }
    }

    /** @return list<int> the rating options of a scheme version's scale */
    private function options(int $schemeVersionId): array
    {
        return RatingScaleOption::where('rating_scale_id', SchemeVersion::whereKey($schemeVersionId)->value('rating_scale_id'))->orderBy('id')->pluck('id')->all();
    }
}
