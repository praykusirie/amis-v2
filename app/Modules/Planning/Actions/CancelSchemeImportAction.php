<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Imports\Models\Import;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\Gate;

/** Throw an upload away: the file and the row text are deleted. Same permission as writing the scheme. */
class CancelSchemeImportAction
{
    public function __construct(private readonly CommitSchemeImportAction $commit) {}

    public function execute(Import $import, User $actor): void
    {
        $o = (array) $import->options;
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, SchoolClass::findOrFail($o['class_id']), Subject::findOrFail($o['subject_id']), Term::findOrFail($o['term_id'])]);
        abort_unless($import->user_id === $actor->id && $import->type === 'scheme', 404);
        if (in_array($import->status, ['completed', 'cancelled'], true)) {
            return;
        }
        $this->commit->discard($import);
        $import->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        AuditService::log($actor, 'scheme.import_cancelled', 'import', $import->id, null, ['class_id' => $o['class_id'], 'subject_id' => $o['subject_id'], 'term_id' => $o['term_id']]);
    }
}
