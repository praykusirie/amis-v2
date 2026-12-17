<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class SetAssessmentPeriodAction
{
    public function execute(LevelTerm $levelTerm, string $period, User $actor): void
    {
        Gate::forUser($actor)->authorize('setAssessmentPeriod', $levelTerm);

        if (! in_array($period, LevelTerm::ASSESSMENT_PERIODS, true)) {
            throw new InvalidArgumentException('Choose Monthly, Mid-term or End-term.');
        }

        DB::transaction(function () use ($levelTerm, $period, $actor): void {
            // Checked again with the pointer held, so a term switch cannot slip in between.
            CurrentLevelTerm::where('level', $levelTerm->level)->sharedLock()->get();
            Gate::forUser($actor)->authorize('setAssessmentPeriod', $levelTerm);
            $term = LevelTerm::whereKey($levelTerm->id)->lockForUpdate()->firstOrFail();
            $before = $term->toArray();
            $term->update([
                'current_assessment' => $period,
                'updated_by' => $actor->id,
            ]);
            AuditService::log($actor, 'set_assessment_period', 'level_terms', $term->id, $before, $term->fresh()?->toArray());
        });
    }
}
