<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SwitchCurrentTermAction
{
    /**
     * Close and lock the current term for the level, open the target, re-point
     * current_level_terms — all in one transaction.
     *
     * Refuses if:
     *   - target term is not in the current academic year
     *   - target term is not strictly later than the current term (by sort_order)
     */
    public function execute(LevelTerm $target, User $actor): void
    {
        $currentYear = AcademicYear::where('is_current', true)->first();

        if (! $currentYear || $target->term->academic_year_id !== $currentYear->id) {
            throw new InvalidArgumentException('The target term must belong to the current academic year.');
        }

        $currentPointer = CurrentLevelTerm::where('level', $target->level)
            ->with('levelTerm.term')
            ->first();

        if ($currentPointer) {
            $currentTerm = $currentPointer->levelTerm->term;
            $targetTerm = $target->term;

            $isForward = $targetTerm->sort_order > $currentTerm->sort_order;

            if (! $isForward) {
                throw new InvalidArgumentException(
                    'Cannot switch to an earlier or the same term. Use a timed edit window to correct past terms.'
                );
            }
        }

        DB::transaction(function () use ($target, $currentPointer, $actor) {
            // Close and lock the previous term.
            if ($currentPointer && $currentPointer->levelTerm->id !== $target->id) {
                $prev = $currentPointer->levelTerm;
                $prevBefore = $prev->toArray();
                $prev->update([
                    'status' => 'closed',
                    'is_locked' => true,
                    'allow_edit' => false,
                    'unlock_until' => null,
                    'updated_by' => $actor->id,
                ]);
                AuditService::log($actor, 'close', 'level_terms', $prev->id, $prevBefore, $prev->fresh()->toArray());
            }

            // Open the target term (clear any edit window).
            $targetBefore = $target->toArray();
            $target->update([
                'status' => 'open',
                'is_locked' => false,
                'allow_edit' => false,
                'unlock_until' => null,
                'updated_by' => $actor->id,
            ]);
            AuditService::log($actor, 'open', 'level_terms', $target->id, $targetBefore, $target->fresh()->toArray());

            // Re-point the current pointer.
            $ptrBefore = $currentPointer?->toArray();
            CurrentLevelTerm::where('level', $target->level)->update(['level_term_id' => $target->id]);
            AuditService::log(
                $actor, 'switch_current_term', 'current_level_terms', $target->level,
                $ptrBefore, ['level_term_id' => $target->id]
            );
        });
    }
}
