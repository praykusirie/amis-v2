<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteSectionAction
{
    public function execute(Section $section, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $section);

        DB::transaction(function () use ($section, $actor) {
            $locked = Section::lockForUpdate()->findOrFail($section->id);

            if ($locked->yearGroups()->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot delete section '{$locked->name}' while year groups exist."
                );
            }

            if (DB::table('user_sections')->where('section_id', $locked->id)->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot delete section '{$locked->name}' while users are assigned to it."
                );
            }

            foreach (['grade_scales', 'rating_scales', 'assessment_schemes'] as $table) {
                if (DB::table($table)->where('section_id', $locked->id)->exists()) {
                    throw new \InvalidArgumentException(
                        "Cannot delete section '{$locked->name}' while it has assessment schemes or scales."
                    );
                }
            }

            $before = $locked->toArray();
            $locked->delete();

            AuditService::log($actor, 'delete', 'section', $section->id, $before, null);
        });
    }
}
