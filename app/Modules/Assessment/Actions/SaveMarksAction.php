<?php

namespace App\Modules\Assessment\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\NumericScore;
use App\Modules\Assessment\Models\SchemeComponent;
use App\Modules\Assessment\Support\MarkInput;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Student;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

class SaveMarksAction extends MarkWriteAction
{
    /**
     * Saves each cell on its own: a bad mark or a stale version stops that cell, not the others.
     * The version the page holds must match the stored one; a second writer gets the current mark back.
     *
     * @param  array<string, mixed>  $data  level_term_id, class_id, subject_id, cells[student_id, component_id, value, version]
     * @return array{cells: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public function execute(array $data, User $actor): array
    {
        $cells = $data['cells'];

        return $this->run($data, $actor, function (LevelTerm $term, LevelTermScheme $link, Collection $components, User $actor, Subject $subject) use ($cells): array {
            $ids = array_values(array_unique(array_map(fn (array $c) => (int) $c['student_id'], $cells)));
            $stored = NumericScore::with('enteredBy')->where('level_term_id', $term->id)->where('subject_id', $subject->id)
                ->whereIn('student_id', $ids)->whereIn('scheme_component_id', $components->keys())->get()
                ->keyBy(fn (NumericScore $s) => "{$s->student_id}:{$s->scheme_component_id}");
            $names = Student::whereIn('id', $ids)->get()->keyBy('id');

            $out = [];
            $changed = false;
            foreach ($cells as $cell) {
                $studentId = (int) $cell['student_id'];
                $component = $components[(int) $cell['component_id']];
                $label = "{$names[$studentId]->full_name}, {$component->label}";

                try {
                    $mark = MarkInput::parse($cell['value'] ?? null);
                } catch (InvalidArgumentException $e) {
                    $out[] = $this->rejected($cell, "{$label}: {$e->getMessage()}");

                    continue;
                }
                if ($mark === null) {
                    $out[] = $this->rejected($cell, "{$label}: a blank does not clear a mark. Use Clear this mark.");

                    continue;
                }

                $key = "{$studentId}:{$component->id}";
                $score = $this->store($stored->get($key), $term, $subject, $studentId, $component, $mark, (int) $cell['version'], $actor);
                $stored->put($key, $score['row']);
                $changed = $changed || $score['written'];
                $out[] = $score['cell'];
            }

            if ($changed) {
                $this->lockLink($link, $actor);
            }

            return $out;
        });
    }

    /** @return array{row: NumericScore, written: bool, cell: array<string, mixed>} */
    private function store(?NumericScore $current, LevelTerm $term, Subject $subject, int $studentId, SchemeComponent $component, int $mark, int $version, User $actor): array
    {
        $where = ['student_id' => $studentId, 'subject_id' => $subject->id, 'level_term_id' => $term->id, 'scheme_component_id' => $component->id];

        if ($current === null) {
            try {
                $row = NumericScore::create($where + ['value' => $mark, 'status' => 'entered', 'version' => 1, 'entered_by' => $actor->id]);
            } catch (UniqueConstraintViolationException) {
                // Someone saved this cell since the page loaded; a locking read sees their row.
                return $this->settle(NumericScore::with('enteredBy')->where($where)->lockForUpdate()->firstOrFail(), $mark);
            }
            $this->audit($actor, 'numeric_score.created', $row, null);

            return ['row' => $row, 'written' => true, 'cell' => $this->cell($row, 'saved', $actor->name)];
        }

        if ($current->status === 'entered' && (int) round((float) $current->value) === $mark) {
            return $this->settle($current, $mark);
        }
        if ((int) $current->version !== $version) {
            return ['row' => $current, 'written' => false, 'cell' => $this->cell($current, 'conflict')];
        }

        $before = $this->snapshot($current);
        $updated = NumericScore::whereKey($current->id)->where('version', $version)->update([
            'value' => $mark, 'status' => 'entered', 'version' => $version + 1, 'entered_by' => $actor->id,
        ]);
        if ($updated === 0) {
            return ['row' => $current, 'written' => false, 'cell' => $this->cell(NumericScore::with('enteredBy')->whereKey($current->id)->lockForUpdate()->firstOrFail(), 'conflict')];
        }
        $row = $current->fresh();
        $this->audit($actor, 'numeric_score.updated', $row, $before);

        return ['row' => $row, 'written' => true, 'cell' => $this->cell($row, 'saved', $actor->name)];
    }

    /**
     * The same value again is a resend, not a change: saved, version and audit untouched. Anything else is a conflict.
     *
     * @return array{row: NumericScore, written: bool, cell: array<string, mixed>}
     */
    private function settle(NumericScore $current, int $mark): array
    {
        $same = $current->status === 'entered' && (int) round((float) $current->value) === $mark;

        return ['row' => $current, 'written' => false, 'cell' => $this->cell($current, $same ? 'saved' : 'conflict')];
    }

    private function lockLink(LevelTermScheme $link, User $actor): void
    {
        // A builder update skips the model's refusal to touch a locked link; this is the one allowed change.
        $locked = LevelTermScheme::whereKey($link->id)->whereNull('locked_at')->update(['locked_at' => now()]);
        if ($locked === 1) {
            AuditService::log($actor, 'assessment.term_link_locked', LevelTermScheme::class, $link->id, ['locked_at' => null], $link->auditRow() + ['locked_at' => now()->toIso8601String()]);
        }
    }

    /** @param  array<string, mixed>  $before */
    private function audit(User $actor, string $action, NumericScore $row, ?array $before): void
    {
        AuditService::log($actor, $action, NumericScore::class, $row->id, $before, $this->snapshot($row));
    }

    /** @return array<string, mixed> */
    private function snapshot(NumericScore $row): array
    {
        return $row->only(['student_id', 'subject_id', 'level_term_id', 'scheme_component_id', 'value', 'status', 'version']);
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>
     */
    private function rejected(array $cell, string $message): array
    {
        return [
            'student_id' => (int) $cell['student_id'], 'component_id' => (int) $cell['component_id'], 'status' => 'rejected',
            'value' => null, 'version' => (int) $cell['version'], 'message' => $message,
        ];
    }

    /** @return array<string, mixed> */
    private function cell(NumericScore $row, string $status, ?string $by = null): array
    {
        $writer = $by ?? $row->enteredBy?->name;

        return [
            'student_id' => $row->student_id, 'component_id' => $row->scheme_component_id, 'status' => $status,
            'value' => $row->status === 'entered' ? (int) round((float) $row->value) : null,
            'version' => (int) $row->version, 'by' => $writer, 'at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
