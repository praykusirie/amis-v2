<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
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
            DB::table('level_term_schemes')->where('year_group_id', $locked->id)
                ->where('source', 'default')->whereNull('locked_at')->delete();

            if (DB::table('level_term_schemes')->where('year_group_id', $locked->id)->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot delete year group '{$locked->name}' while assessment schemes are set for it."
                );
            }

            $before = $locked->toArray();
            $locked->delete();

            AuditService::log($actor, 'delete', 'year_group', $yearGroup->id, $before, null);
        });
    }
}
