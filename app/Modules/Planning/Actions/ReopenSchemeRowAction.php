<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Exceptions\SchemeException;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** A leader sends a submitted or approved row back to draft with a note (the way a deputy edits someone else's plan). The note is audited by length only. */
class ReopenSchemeRowAction
{
    public function execute(SchemeRow $row, string $note, User $actor): void
    {
        $row->loadMissing(['schoolClass.yearGroup.section', 'subject', 'term']);
        Gate::forUser($actor)->authorize('decide', $row);
        $note = trim($note);
        if (mb_strlen($note) < DecideSchemeAction::MIN_NOTE) {
            throw new SchemeException('Say why, in at least '.DecideSchemeAction::MIN_NOTE.' characters.');
        }

        DB::transaction(function () use ($row, $note, $actor): void {
            $locked = SchemeRow::whereKey($row->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['submitted', 'approved'], true)) {
                throw new SchemeException('Only a submitted or approved row can be reopened.');
            }
            $locked->forceFill([
                'status' => 'draft', 'submitted_at' => null, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note,
                'version' => $locked->version + 1,
            ])->save();
            AuditService::log($actor, 'scheme.reopened', 'scheme_row', $locked->id, null, ['note_length' => mb_strlen($note)]);
        });
    }
}
