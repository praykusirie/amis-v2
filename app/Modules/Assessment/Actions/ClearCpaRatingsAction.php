<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\CpaRating;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Services\MarkConflictException;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;

class ClearCpaRatingsAction extends RatingWriteAction
{
    /**
     * Sets ratings to "not rated", never to a level, with the same checks as a save. All or nothing:
     * if any rating was changed by someone else, nothing is cleared and the current ratings come back.
     * The row stays and the old option stays in the audit log.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells[student_id, criterion_id, version]
     * @return array{cells: list<array<string, mixed>>}
     *
     * @throws MarkConflictException
     */
    public function execute(array $data, User $actor): array
    {
        return $this->run($data, $actor, function (LevelTerm $term, LevelTermScheme $link, Collection $criteria, User $actor, array $cells): array {
            $ids = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
            $stored = CpaRating::with('enteredBy')->where('level_term_id', $term->id)->whereIn('student_id', $ids)->whereIn('criterion_id', $criteria->keys())->orderBy('student_id')->orderBy('criterion_id')->lockForUpdate()->get()
                ->keyBy(fn (CpaRating $r) => "{$r->student_id}:{$r->criterion_id}");

            $conflicts = [];
            $toClear = [];
            foreach ($cells as $cell) {
                $row = $stored->get((int) $cell['student_id'].':'.(int) $cell['criterion_id']);
                if ($row === null || $row->rating_option_id === null) {
                    continue;
                }
                if ((int) $row->version !== (int) $cell['version']) {
                    $conflicts[] = $this->cell($row, 'conflict');
                } else {
                    $toClear[] = $row;
                }
            }
            if ($conflicts !== []) {
                throw new MarkConflictException($conflicts);
            }

            foreach ($toClear as $row) {
                $before = $row->only(['student_id', 'criterion_id', 'level_term_id', 'rating_option_id', 'version']);
                $row->forceFill(['rating_option_id' => null, 'version' => $row->version + 1, 'entered_by' => $actor->id])->save();
                $row->setRelation('enteredBy', $actor);
                AuditService::log($actor, 'cpa_rating.cleared', CpaRating::class, $row->id, $before, $row->only(['student_id', 'criterion_id', 'level_term_id', 'rating_option_id', 'version']));
            }

            return array_map(function (array $cell) use ($stored): array {
                $row = $stored->get((int) $cell['student_id'].':'.(int) $cell['criterion_id']);

                return $row === null
                    ? ['student_id' => (int) $cell['student_id'], 'criterion_id' => (int) $cell['criterion_id'], 'status' => 'cleared', 'option_id' => null, 'version' => 0, 'by' => null, 'at' => null]
                    : $this->cell($row, 'cleared');
            }, $cells);
        });
    }

    /** @return array<string, mixed> */
    private function cell(CpaRating $row, string $status): array
    {
        return [
            'student_id' => $row->student_id, 'criterion_id' => $row->criterion_id, 'status' => $status,
            'option_id' => $row->rating_option_id, 'version' => (int) $row->version,
            'by' => $row->enteredBy?->name, 'at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
