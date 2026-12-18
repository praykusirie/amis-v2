<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\AssessmentScheme;
use App\Modules\Assessment\Models\GradeScale;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScale;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeSubjectYearGroup;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Support\ResultCalculator;
use App\Modules\Assessment\Support\ResultType;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StoreSchemeVersionAction
{
    /** @param  array<string, mixed>  $data */
    public function execute(AssessmentScheme $scheme, array $data, User $actor): SchemeVersion
    {
        Gate::forUser($actor)->authorize('update', $scheme);

        $ratings = $scheme->result_type === ResultType::RATINGS;
        $weighted = $scheme->result_type === ResultType::WEIGHTED;
        $components = $ratings ? [] : array_values($data['components'] ?? []);
        $subjectIds = $ratings ? [] : array_values(array_map('intval', $data['report_subject_ids'] ?? []));

        $this->checkScale($scheme, $data, $ratings);
        if (! $ratings) {
            $this->checkComponents($components, $weighted);
        }
        if (Subject::whereIn('id', $subjectIds)->where('section_id', $scheme->section_id)->count() !== count($subjectIds)) {
            throw ValidationException::withMessages(['report_subject_ids' => 'Report subjects must be different subjects of this section.']);
        }

        return DB::transaction(function () use ($scheme, $data, $actor, $ratings, $weighted, $components, $subjectIds): SchemeVersion {
            AssessmentScheme::whereKey($scheme->id)->lockForUpdate()->first();
            $previous = $scheme->versions()->orderByDesc('version')->first();

            $version = $scheme->versions()->create([
                'version' => $previous ? $previous->version + 1 : 1,
                'grade_scale_id' => $ratings ? null : $data['grade_scale_id'],
                'rating_scale_id' => $ratings ? $data['rating_scale_id'] : null,
                'missing_policy' => $ratings ? null : $data['missing_policy'],
                'rounding_steps' => $previous ? $previous->rounding_steps : ResultType::roundingSteps($scheme->result_type),
                'window_rule' => $previous ? $previous->window_rule : ResultType::windowRule($scheme->result_type),
                'created_by' => $actor->id,
            ]);

            foreach ($components as $i => $c) {
                $version->components()->create([
                    'key' => $c['key'],
                    'label' => $c['label'],
                    'group_key' => $weighted ? ($c['group_key'] ?? null) : null,
                    'weight' => $weighted ? $c['weight'] : null,
                    'opens_window' => $weighted ? null : ($c['opens_window'] ?? null),
                    'sort' => $i + 1,
                ]);
            }
            foreach ($subjectIds as $i => $subjectId) {
                $version->reportSubjects()->create(['subject_id' => $subjectId, 'sort' => $i + 1]);
            }
            if ($ratings && $previous) {
                $this->carryRatingsContent($previous, $version);
            }

            AuditService::log($actor, 'assessment.scheme_version_created', SchemeVersion::class, $version->id, null, [
                'assessment_scheme_id' => $scheme->id,
                'version' => $version->version,
                'grade_scale_id' => $version->grade_scale_id,
                'rating_scale_id' => $version->rating_scale_id,
                'missing_policy' => $version->missing_policy,
                'components' => $components,
                'report_subject_ids' => $subjectIds,
            ]);
            $this->moveDefaultLinks($version, $actor);

            return $version;
        });
    }

    /** A ratings version is never created empty: what the previous one rates and where it is offered comes with it. */
    private function carryRatingsContent(SchemeVersion $from, SchemeVersion $to): void
    {
        $now = now();
        $criteria = SchemeCpaCriterion::where('scheme_version_id', $from->id)->orderBy('id')->get()
            ->map(fn (SchemeCpaCriterion $c) => ['scheme_version_id' => $to->id, 'subject_id' => $c->subject_id, 'name' => $c->name, 'description' => $c->description, 'sort' => $c->sort, 'created_at' => $now, 'updated_at' => $now])->all();
        $offered = SchemeSubjectYearGroup::where('scheme_version_id', $from->id)->orderBy('id')->get()
            ->map(fn (SchemeSubjectYearGroup $o) => ['scheme_version_id' => $to->id, 'subject_id' => $o->subject_id, 'year_group_id' => $o->year_group_id, 'created_at' => $now, 'updated_at' => $now])->all();
        SchemeCpaCriterion::insert($criteria);
        SchemeSubjectYearGroup::insert($offered);
    }

    /**
     * Links that came from a default and have no marks follow the newest version. Closed terms
     * and hand-picked links stay. The query update skips the model guard, hence whereNull.
     */
    private function moveDefaultLinks(SchemeVersion $version, User $actor): void
    {
        $links = LevelTermScheme::whereNull('locked_at')->where('source', 'default')
            ->whereHas('version', fn ($q) => $q->where('assessment_scheme_id', $version->assessment_scheme_id))
            ->whereHas('levelTerm', fn ($q) => $q->where('status', 'open'))
            ->lockForUpdate()->get();
        if ($links->isEmpty()) {
            return;
        }

        LevelTermScheme::whereIn('id', $links->modelKeys())->whereNull('locked_at')->update(['scheme_version_id' => $version->id]);

        AuditService::log(
            $actor, 'assessment.term_links_moved', AssessmentScheme::class, $version->assessment_scheme_id,
            ['links' => $links->map(fn (LevelTermScheme $l) => $l->auditRow())->all()],
            ['links' => $links->map(fn (LevelTermScheme $l) => ['scheme_version_id' => $version->id] + $l->auditRow())->all()],
        );
    }

    /** @param  array<string, mixed>  $data */
    private function checkScale(AssessmentScheme $scheme, array $data, bool $ratings): void
    {
        $field = $ratings ? 'rating_scale_id' : 'grade_scale_id';
        $query = $ratings ? RatingScale::query() : GradeScale::query();

        if (! $query->whereKey($data[$field] ?? 0)->where('section_id', $scheme->section_id)->exists()) {
            throw ValidationException::withMessages([$field => "Choose a scale from this scheme's section."]);
        }
        if (! $ratings && ($data['missing_policy'] ?? null) !== ResultCalculator::POLICY[$scheme->result_type]) {
            $meaning = $scheme->result_type === ResultType::WEIGHTED ? 'count as 0' : 'be left out';
            throw ValidationException::withMessages(['missing_policy' => "For this kind of result a missing score must {$meaning}."]);
        }
    }

    /**
     * Weights are per part: a group counts once, and its rows carry the same weight.
     *
     * @param  array<int, array<string, mixed>>  $components
     */
    private function checkComponents(array $components, bool $weighted): void
    {
        $keys = array_column($components, 'key');
        if ($components === [] || count(array_unique($keys)) !== count($keys)) {
            throw ValidationException::withMessages(['components' => 'Add at least one component, each with its own key.']);
        }
        if (! $weighted) {
            return;
        }

        if (array_intersect(array_filter(array_column($components, 'group_key')), $keys) !== []) {
            throw ValidationException::withMessages(['components' => 'A group cannot have the same name as a component.']);
        }

        $parts = [];
        foreach ($components as $i => $c) {
            if (! isset($c['weight'])) {
                throw ValidationException::withMessages(["components.{$i}.weight" => 'Enter a weight for every component.']);
            }
            // Whole hundredths, so 33.33 + 33.33 + 33.34 compares exactly.
            $weight = (int) round((float) $c['weight'] * 100);
            $part = empty($c['group_key']) ? 'k:'.$c['key'] : 'g:'.$c['group_key'];
            if (($parts[$part] ?? $weight) !== $weight) {
                throw ValidationException::withMessages(['components' => 'Components in one group must have the same weight (the weight of the whole group).']);
            }
            $parts[$part] = $weight;
        }

        if (array_sum($parts) !== 10000) {
            $total = array_sum($parts) / 100;
            throw ValidationException::withMessages(['components' => "Weights must add up to exactly 100 (now {$total}). A group counts once."]);
        }
    }
}
