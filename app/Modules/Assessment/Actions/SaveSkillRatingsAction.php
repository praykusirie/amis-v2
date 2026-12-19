<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeSkillCompetency;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Assessment\Models\SkillRating;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

class SaveSkillRatingsAction extends SkillWriteAction
{
    /**
     * Saves each cell on its own: an unknown option or a stale version stops that cell, not the others.
     * The version the page holds must match the stored one; a second writer gets the current rating back.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, cells[student_id, competency_id, option_id, version]
     * @return array{cells: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        return $this->run($data, $actor, function (LevelTerm $term, LevelTermScheme $link, Collection $competencies, User $actor, array $cells): array {
            $ids = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
            $options = RatingScaleOption::where('rating_scale_id', SchemeVersion::whereKey($link->scheme_version_id)->value('rating_scale_id'))->pluck('id')->flip();
            $stored = SkillRating::with('enteredBy')->where('level_term_id', $term->id)->whereIn('student_id', $ids)->whereIn('competency_id', $competencies->keys())->get()
                ->keyBy(fn (SkillRating $r) => "{$r->student_id}:{$r->competency_id}");
            $names = Student::whereIn('id', $ids)->get()->keyBy('id');

            $out = [];
            $changed = false;
            foreach ($cells as $cell) {
                $studentId = (int) $cell['student_id'];
                $competency = $competencies[(int) $cell['competency_id']];
                $label = "{$names[$studentId]->full_name}, {$competency->report_label}";
                $option = isset($cell['option_id']) ? (int) $cell['option_id'] : null;

                if ($option === null) {
                    $out[] = $this->rejected($cell, "{$label}: a blank does not clear a rating. Use Clear this rating.");

                    continue;
                }
                if (! $options->has($option)) {
                    $out[] = $this->rejected($cell, "{$label}: that is not a level of this scale.");

                    continue;
                }

                $key = "{$studentId}:{$competency->id}";
                $result = $this->store($stored->get($key), $term, $studentId, $competency, $option, (int) $cell['version'], $actor);
                $stored->put($key, $result['row']);
                $changed = $changed || $result['written'];
                $out[] = $result['cell'];
            }

            if ($changed) {
                $this->lockLink($link, $actor);
            }

            return $out;
        });
    }

    /** @return array{row: SkillRating, written: bool, cell: array<string, mixed>} */
    private function store(?SkillRating $current, LevelTerm $term, int $studentId, SchemeSkillCompetency $competency, int $option, int $version, User $actor): array
    {
        $where = ['student_id' => $studentId, 'competency_id' => $competency->id, 'level_term_id' => $term->id];

        if ($current === null) {
            try {
                $row = SkillRating::create($where + ['rating_option_id' => $option, 'version' => 1, 'entered_by' => $actor->id]);
            } catch (UniqueConstraintViolationException) {
                // Someone saved this cell since the page loaded; a locking read sees their row.
                return $this->settle(SkillRating::with('enteredBy')->where($where)->lockForUpdate()->firstOrFail(), $option);
            }
            AuditService::log($actor, 'skill_rating.created', SkillRating::class, $row->id, null, $this->snapshot($row));

            return ['row' => $row, 'written' => true, 'cell' => $this->cell($row, 'saved', $actor->name)];
        }

        if ($current->rating_option_id === $option) {
            return $this->settle($current, $option);
        }
        if ((int) $current->version !== $version) {
            return ['row' => $current, 'written' => false, 'cell' => $this->cell($current, 'conflict')];
        }

        $before = $this->snapshot($current);
        $updated = SkillRating::whereKey($current->id)->where('version', $version)->update([
            'rating_option_id' => $option, 'version' => $version + 1, 'entered_by' => $actor->id,
        ]);
        if ($updated === 0) {
            return ['row' => $current, 'written' => false, 'cell' => $this->cell(SkillRating::with('enteredBy')->whereKey($current->id)->lockForUpdate()->firstOrFail(), 'conflict')];
        }
        $row = $current->fresh();
        AuditService::log($actor, 'skill_rating.updated', SkillRating::class, $row->id, $before, $this->snapshot($row));

        return ['row' => $row, 'written' => true, 'cell' => $this->cell($row, 'saved', $actor->name)];
    }

    /**
     * The same option again is a resend, not a change: saved, version and audit untouched. Anything else is a conflict.
     *
     * @return array{row: SkillRating, written: bool, cell: array<string, mixed>}
     */
    private function settle(SkillRating $current, int $option): array
    {
        return ['row' => $current, 'written' => false, 'cell' => $this->cell($current, $current->rating_option_id === $option ? 'saved' : 'conflict')];
    }

    /** @return array<string, mixed> */
    private function snapshot(SkillRating $row): array
    {
        return $row->only(['student_id', 'competency_id', 'level_term_id', 'rating_option_id', 'version']);
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>
     */
    private function rejected(array $cell, string $message): array
    {
        return [
            'student_id' => (int) $cell['student_id'], 'competency_id' => (int) $cell['competency_id'], 'status' => 'rejected',
            'option_id' => null, 'version' => (int) $cell['version'], 'message' => $message,
        ];
    }

    /** @return array<string, mixed> */
    private function cell(SkillRating $row, string $status, ?string $by = null): array
    {
        return [
            'student_id' => $row->student_id, 'competency_id' => $row->competency_id, 'status' => $status,
            'option_id' => $row->rating_option_id, 'version' => (int) $row->version,
            'by' => $by ?? $row->enteredBy?->name, 'at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
