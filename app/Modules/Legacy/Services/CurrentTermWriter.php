<?php

namespace App\Modules\Legacy\Services;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\CurrentLevelTerm;
use App\Modules\Core\Models\LevelTerm;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * The one write of "current year" and "current term of a level" for the import.
 * SwitchCurrentTermAction and SetCurrentAcademicYearAction refuse the moves an import needs,
 * so this only writes the pointers, under locks, inside one transaction, and audits the change.
 */
class CurrentTermWriter
{
    /** @return bool true when something changed */
    public function set(string $level, AcademicYear $year, LevelTerm $levelTerm, User $actor): bool
    {
        return DB::transaction(function () use ($level, $year, $levelTerm, $actor): bool {
            AcademicYear::query()->lockForUpdate()->get(['id']);
            $pointer = CurrentLevelTerm::where('level', $level)->lockForUpdate()->first();
            $before = ['year_current' => (bool) AcademicYear::whereKey($year->id)->value('is_current'), 'level_term_id' => $pointer?->level_term_id];
            $changed = false;

            if (! $before['year_current']) {
                AcademicYear::where('is_current', true)->update(['is_current' => false]);
                AcademicYear::whereKey($year->id)->update(['is_current' => true]);
                $changed = true;
            }
            if ($pointer === null) {
                CurrentLevelTerm::create(['level' => $level, 'level_term_id' => $levelTerm->id]);
                $changed = true;
            } elseif ($pointer->level_term_id !== $levelTerm->id) {
                CurrentLevelTerm::where('level', $level)->update(['level_term_id' => $levelTerm->id]);
                $changed = true;
            }
            if ($changed) {
                AuditService::log($actor, 'legacy.current_term_set', 'current_level_term', $level, $before, ['year_id' => $year->id, 'level_term_id' => $levelTerm->id]);
            }

            return $changed;
        });
    }
}
