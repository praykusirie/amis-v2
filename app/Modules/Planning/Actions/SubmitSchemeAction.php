<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\Subject;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use App\Modules\Planning\Models\SchemeRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Sends the draft and returned rows of one class, subject and term for approval. Breaks and holidays are never submitted; a counted row with no topic stays a draft. */
class SubmitSchemeAction
{
    /** @return array{submitted: int, skipped: int} */
    public function execute(SchoolClass $class, Subject $subject, Term $term, User $actor): array
    {
        Gate::forUser($actor)->authorize('writePair', [SchemeRow::class, $class, $subject, $term]);

        return DB::transaction(function () use ($class, $subject, $term, $actor): array {
            $rows = SchemeRow::where(['term_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $subject->id])
                ->whereIn('status', ['draft', 'rejected'])->whereIn('row_type', SchemeRow::COUNTED_TYPES)->lockForUpdate()->get(['id', 'topic']);
            $ready = $rows->filter(fn ($r) => $r->topic !== null && $r->topic !== '')->pluck('id');
            if ($ready->isNotEmpty()) {
                SchemeRow::whereIn('id', $ready)->update(['status' => 'submitted', 'submitted_at' => now(), 'decided_by' => null, 'decided_at' => null]);
            }
            AuditService::log($actor, 'scheme.submitted', 'class', $class->id, null, ['subject_id' => $subject->id, 'term_id' => $term->id, 'rows' => $ready->count()]);

            return ['submitted' => $ready->count(), 'skipped' => $rows->count() - $ready->count()];
        });
    }
}
