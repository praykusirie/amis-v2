<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Assessment\Services\ResolveTermScheme;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class SetCurrentAcademicYearAction
{
    public function execute(AcademicYear $target, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $target);

        // Refuse setting an earlier year as current.
        $currentYear = AcademicYear::where('is_current', true)->first();
        if ($currentYear && $target->start_date->lt($currentYear->start_date)) {
            throw new InvalidArgumentException(
                "Cannot set an earlier year ({$target->year_label}) as current when {$currentYear->year_label} is already current."
            );
        }

        // Setting it again would send both levels back to Term 1 with no time limit.
        if ($currentYear && $target->is($currentYear)) {
            throw new InvalidArgumentException("{$target->year_label} is already the current year.");
        }

        // Verify sort_order=1 term / both levels exist in the target year before touching anything.
        foreach (['primary', 'secondary'] as $level) {
            $term1 = Term::where('academic_year_id', $target->id)
                ->where('sort_order', 1)
                ->first();

            if (! $term1) {
                throw new InvalidArgumentException(
                    "A first term (sort_order=1) does not exist in year {$target->year_label}. Create it before changing the current year."
                );
            }

            $lt = LevelTerm::where('term_id', $term1->id)->where('level', $level)->first();

            if (! $lt) {
                throw new InvalidArgumentException(
                    "Level term for {$level} / Term 1 / {$target->year_label} does not exist. Run the seeder or create it first."
                );
            }
        }

        DB::transaction(function () use ($target, $actor) {
            // Pointers first, the order mark saves lock them, so a switch cannot deadlock one.
            CurrentLevelTerm::query()->lockForUpdate()->get();

            // Close and lock each level's current term.
            foreach (['primary', 'secondary'] as $level) {
                $curr = CurrentLevelTerm::where('level', $level)->with('levelTerm')->first();

                if ($curr && $curr->levelTerm && ($curr->levelTerm->status === 'open' || $curr->levelTerm->unlock_until !== null)) {
                    $before = $curr->levelTerm->toArray();
                    $curr->levelTerm->update([
                        'status' => 'closed',
                        'is_locked' => true,
                        'allow_edit' => false,
                        'unlock_until' => null,
                        'updated_by' => $actor->id,
                    ]);
                    AuditService::log($actor, 'close', 'level_terms', $curr->levelTerm->id, $before, $curr->levelTerm->fresh()->toArray());
                }
            }

            // Flip the current year.
            $before = AcademicYear::where('is_current', true)->first()?->toArray();
            AcademicYear::query()->update(['is_current' => false]);
            $target->update(['is_current' => true]);
            AuditService::log($actor, 'update', 'academic_years', $target->id, $before, $target->fresh()->toArray());

            // Switch each level to the first term (sort_order=1) of the new year.
            foreach (['primary', 'secondary'] as $level) {
                $term1 = Term::where('academic_year_id', $target->id)->where('sort_order', 1)->first();
                /** @var LevelTerm $lt */
                $lt = LevelTerm::where('term_id', $term1->id)->where('level', $level)->first();

                $ltBefore = $lt->toArray();
                $lt->update([
                    'status' => 'open',
                    'is_locked' => false,
                    'allow_edit' => false,
                    'unlock_until' => null,
                    'updated_by' => $actor->id,
                ]);
                AuditService::log($actor, 'open', 'level_terms', $lt->id, $ltBefore, $lt->fresh()->toArray());

                $currBefore = CurrentLevelTerm::where('level', $level)->first()?->toArray();
                CurrentLevelTerm::where('level', $level)->update(['level_term_id' => $lt->id]);
                AuditService::log($actor, 'switch_current_year', 'current_level_terms', $level, $currBefore, ['level_term_id' => $lt->id]);
            }
        });

        // After the commit: a failure here must not undo the switch.
        foreach (CurrentLevelTerm::with('levelTerm')->get() as $pointer) {
            app(ResolveTermScheme::class)->createForTermQuietly($pointer->levelTerm, $actor->id);
        }
    }
}
