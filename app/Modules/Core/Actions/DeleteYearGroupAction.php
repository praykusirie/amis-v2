<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Assessment\Models\LevelTermScheme;
use App\Modules\Assessment\Models\YearGroupSchemeDefault;
use App\Modules\Core\Models\YearGroup;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteYearGroupAction
{
    public function execute(YearGroup $yearGroup, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $yearGroup);

        DB::transaction(function () use ($yearGroup, $actor) {
            $locked = YearGroup::lockForUpdate()->findOrFail($yearGroup->id);

            if ($locked->classes()->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot delete year group '{$locked->name}' while classes exist."
                );
            }

            // Links made automatically and never used go with the year group.
            $unused = LevelTermScheme::where('year_group_id', $locked->id)->where('source', 'default')->whereNull('locked_at')
                ->lockForUpdate()->get();
            LevelTermScheme::whereIn('id', $unused->modelKeys())->delete();

            if (DB::table('level_term_schemes')->where('year_group_id', $locked->id)->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot delete year group '{$locked->name}' while assessment schemes are set for it."
                );
            }

            $before = $locked->toArray() + [
                'removed_links' => $unused->map(fn (LevelTermScheme $l) => $l->auditRow())->all(),
                // The database removes these with the year group.
                'removed_defaults' => YearGroupSchemeDefault::where('year_group_id', $locked->id)->get()
                    ->map->only(['entry_kind', 'assessment_scheme_id'])->all(),
            ];
            $locked->delete();

            AuditService::log($actor, 'delete', 'year_group', $yearGroup->id, $before, null);
        });
    }
}
