<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Services\MarkConflictException;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;

class ClearMarksAction extends MarkWriteAction
{
    /**
     * Sets marks to "not entered", never to 0, with the same checks as a save. All or nothing:
     * if any mark was changed by someone else, nothing is cleared and the current marks come back.
     * The old value stays in the audit log.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells[student_id, component_id, version]
     * @return array{cells: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     *
     * @throws MarkConflictException
     */
    public function execute(array $data, User $actor): array
    {
        $cells = $data['cells'];

        return $this->run($data, $actor, function (LevelTerm $term, LevelTermScheme $link, Collection $components, User $actor, Subject $subject) use ($cells): array {
            $ids = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
            $stored = NumericScore::with('enteredBy')->where('level_term_id', $term->id)->where('subject_id', $subject->id)
                ->whereIn('student_id', $ids)->whereIn('scheme_component_id', $components->keys())->lockForUpdate()->get()
                ->keyBy(fn (NumericScore $s) => "{$s->student_id}:{$s->scheme_component_id}");

            $conflicts = [];
            $toClear = [];
            foreach ($cells as $cell) {
                $row = $stored->get("{$cell['student_id']}:{$cell['component_id']}");
                if ($row === null || $row->status === 'not_entered') {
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
                $before = $row->only(['student_id', 'subject_id', 'level_term_id', 'scheme_component_id', 'value', 'status', 'version']);
                $row->forceFill(['value' => null, 'status' => 'not_entered', 'version' => $row->version + 1, 'entered_by' => $actor->id])->save();
                $row->setRelation('enteredBy', $actor);
                AuditService::log($actor, 'numeric_score.cleared', NumericScore::class, $row->id, $before,
                    $row->only(['student_id', 'subject_id', 'level_term_id', 'scheme_component_id', 'value', 'status', 'version']));
            }

            return array_map(function (array $cell) use ($stored): array {
                $row = $stored->get("{$cell['student_id']}:{$cell['component_id']}");

                return $row === null
                    ? ['student_id' => (int) $cell['student_id'], 'component_id' => (int) $cell['component_id'], 'status' => 'cleared', 'value' => null, 'version' => 0, 'by' => null, 'at' => null]
                    : $this->cell($row, 'cleared');
            }, $cells);
        });
    }

    /** @return array<string, mixed> */
    private function cell(NumericScore $row, string $status): array
    {
        return [
            'student_id' => $row->student_id, 'component_id' => $row->scheme_component_id, 'status' => $status,
            'value' => $row->status === 'entered' ? (int) round((float) $row->value) : null,
            'version' => (int) $row->version, 'by' => $row->enteredBy?->name, 'at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
