<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        Gate::forUser($actor)->authorize('update', $target);

        DB::transaction(function () use ($target, $actor) {
            $target->load('term');

            $currentYear = AcademicYear::where('is_current', true)->first();

            if (! $currentYear || $target->term->academic_year_id !== $currentYear->id) {
                throw new InvalidArgumentException('The target term must belong to the current academic year.');
            }

            $currentPointer = CurrentLevelTerm::where('level', $target->level)
                ->lockForUpdate()
                ->with('levelTerm.term')
                ->first();

            if ($currentPointer) {
                if ($target->term->sort_order <= $currentPointer->levelTerm->term->sort_order) {
                    throw new InvalidArgumentException(
                        'Cannot switch to an earlier or the same term. Use a timed edit window to correct past terms.'
                    );
                }
            }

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

        // After the commit: a failure here must not undo the switch.
        app(ResolveTermScheme::class)->createForTermQuietly($target, $actor->id);
    }
}
