<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\SchemeException;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Approve or reject the SUBMITTED rows of one class, subject and term (or one row). The state is checked inside the transaction after the lock.
 * Nobody decides a row they own or last edited (Q7): those rows stay submitted and are counted as skipped. Reject needs a note of 10+ characters.
 */
class DecideSchemeAction
{
    public const MIN_NOTE = 10;

    /**
     * @param  list<int>|null  $rowIds  null = every submitted row of the pair
     * @return array{decided: int, skipped_own: int}
     *
     * @throws SchemeException
     */
    public function execute(string $decision, SchoolClass $class, Subject $subject, Term $term, User $actor, ?array $rowIds = null, ?string $note = null): array
    {
        Gate::forUser($actor)->authorize('decidePair', [SchemeRow::class, $class, $subject, $term]);
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw new SchemeException('Choose approve or reject.');
        }
        $note = $note === null ? null : trim($note);
        if ($decision === 'reject' && mb_strlen((string) $note) < self::MIN_NOTE) {
            throw new SchemeException('Say what to change, in at least '.self::MIN_NOTE.' characters.');
        }

        return DB::transaction(function () use ($decision, $class, $subject, $term, $actor, $rowIds, $note): array {
            $rows = SchemeRow::where(['term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'status' => 'submitted'])
                ->when($rowIds !== null, fn ($q) => $q->whereIn('id', $rowIds))->lockForUpdate()->get(['id', 'owner_id', 'updated_by']);
            $mine = fn ($r) => $r->owner_id === $actor->id || $r->updated_by === $actor->id;
            $eligible = $rows->reject($mine);

            if ($eligible->isNotEmpty()) {
                SchemeRow::whereIn('id', $eligible->pluck('id'))->update([
                    'status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(),
                    'decision_note' => $decision === 'reject' ? $note : null,
                ]);
            }
            AuditService::log($actor, 'scheme.'.($decision === 'approve' ? 'approved' : 'rejected'), 'class', $class->id, null, [
                'subject_id' => $subject->id, 'term_id' => $term->id, 'rows' => $eligible->count(), 'skipped_own' => $rows->count() - $eligible->count(),
            ]);

            return ['decided' => $eligible->count(), 'skipped_own' => $rows->count() - $eligible->count()];
        });
    }
}
