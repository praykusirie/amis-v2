<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\RatingScaleOption;
use App\Modules\Assessment\Models\SchemeCpaCriterion;
use App\Modules\Assessment\Models\SchemeVersion;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

class SaveCpaRatingsAction extends RatingWriteAction
{
    /**
     * Saves each cell on its own: an unknown option or a stale version stops that cell, not the others.
     * The version the page holds must match the stored one; a second writer gets the current rating back.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells[student_id, criterion_id, option_id, version]
     * @return array{cells: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        $cells = $data['cells'];

        return $this->run($data, $actor, function (LevelTerm $term, LevelTermScheme $link, Collection $criteria, User $actor) use ($cells): array {
            $ids = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
            $options = RatingScaleOption::where('rating_scale_id', SchemeVersion::whereKey($link->scheme_version_id)->value('rating_scale_id'))->pluck('id')->flip();
            $stored = CpaRating::with('enteredBy')->where('level_term_id', $term->id)->whereIn('student_id', $ids)->whereIn('criterion_id', $criteria->keys())->get()
                ->keyBy(fn (CpaRating $r) => "{$r->student_id}:{$r->criterion_id}");
            $names = Student::whereIn('id', $ids)->get()->keyBy('id');

            $out = [];
            $changed = false;
            foreach ($cells as $cell) {
                $studentId = (int) $cell['student_id'];
                $criterion = $criteria[(int) $cell['criterion_id']];
                $label = "{$names[$studentId]->full_name}, {$criterion->name}";
                $option = isset($cell['option_id']) ? (int) $cell['option_id'] : null;

                if ($option === null) {
                    $out[] = $this->rejected($cell, "{$label}: a blank does not clear a rating. Use Clear this rating.");

                    continue;
                }
                if (! $options->has($option)) {
                    $out[] = $this->rejected($cell, "{$label}: that is not a level of this scale.");

                    continue;
                }

                $key = "{$studentId}:{$criterion->id}";
                $result = $this->store($stored->get($key), $term, $studentId, $criterion, $option, (int) $cell['version'], $actor);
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

    /** @return array{row: CpaRating, written: bool, cell: array<string, mixed>} */
    private function store(?CpaRating $current, LevelTerm $term, int $studentId, SchemeCpaCriterion $criterion, int $option, int $version, User $actor): array
    {
        $where = ['student_id' => $studentId, 'criterion_id' => $criterion->id, 'level_term_id' => $term->id];

        if ($current === null) {
            try {
                $row = CpaRating::create($where + ['rating_option_id' => $option, 'version' => 1, 'entered_by' => $actor->id]);
            } catch (UniqueConstraintViolationException) {
                // Someone saved this cell since the page loaded; a locking read sees their row.
                return $this->settle(CpaRating::with('enteredBy')->where($where)->lockForUpdate()->firstOrFail(), $option);
            }
            AuditService::log($actor, 'cpa_rating.created', CpaRating::class, $row->id, null, $this->snapshot($row));

            return ['row' => $row, 'written' => true, 'cell' => $this->cell($row, 'saved', $actor->name)];
        }

        if ($current->rating_option_id === $option) {
            return $this->settle($current, $option);
        }
        if ((int) $current->version !== $version) {
            return ['row' => $current, 'written' => false, 'cell' => $this->cell($current, 'conflict')];
        }

        $before = $this->snapshot($current);
        $updated = CpaRating::whereKey($current->id)->where('version', $version)->update([
            'rating_option_id' => $option, 'version' => $version + 1, 'entered_by' => $actor->id,
        ]);
        if ($updated === 0) {
            return ['row' => $current, 'written' => false, 'cell' => $this->cell(CpaRating::with('enteredBy')->whereKey($current->id)->lockForUpdate()->firstOrFail(), 'conflict')];
        }
        $row = $current->fresh();
        AuditService::log($actor, 'cpa_rating.updated', CpaRating::class, $row->id, $before, $this->snapshot($row));

        return ['row' => $row, 'written' => true, 'cell' => $this->cell($row, 'saved', $actor->name)];
    }

    /**
     * The same option again is a resend, not a change: saved, version and audit untouched. Anything else is a conflict.
     *
     * @return array{row: CpaRating, written: bool, cell: array<string, mixed>}
     */
    private function settle(CpaRating $current, int $option): array
    {
        return ['row' => $current, 'written' => false, 'cell' => $this->cell($current, $current->rating_option_id === $option ? 'saved' : 'conflict')];
    }

    /** @return array<string, mixed> */
    private function snapshot(CpaRating $row): array
    {
        return $row->only(['student_id', 'criterion_id', 'level_term_id', 'rating_option_id', 'version']);
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>
     */
    private function rejected(array $cell, string $message): array
    {
        return [
            'student_id' => (int) $cell['student_id'], 'criterion_id' => (int) $cell['criterion_id'], 'status' => 'rejected',
            'option_id' => null, 'version' => (int) $cell['version'], 'message' => $message,
        ];
    }

    /** @return array<string, mixed> */
    private function cell(CpaRating $row, string $status, ?string $by = null): array
    {
        return [
            'student_id' => $row->student_id, 'criterion_id' => $row->criterion_id, 'status' => $status,
            'option_id' => $row->rating_option_id, 'version' => (int) $row->version,
            'by' => $by ?? $row->enteredBy?->name, 'at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
