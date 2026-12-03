<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AssignSectionAction
{
    /**
     * Sections that heads/deputies of secondary may not be assigned to.
     * head_of_secondary and both deputies are limited to secondary sections only.
     */
    private const PRIMARY_SECTION_CODES = ['early_years', 'primary'];

    /**
     * Roles that cannot be assigned to primary/early-years sections.
     */
    private const SECONDARY_ONLY_ROLES = [
        'head_of_secondary',
        'deputy_lower_secondary',
        'deputy_upper_secondary',
    ];

    /**
     * Sync the user's section assignments. $sectionIds replaces the current list.
     *
     * @param  array<int>  $sectionIds
     *
     * @throws \InvalidArgumentException
     */
    public function execute(?User $actor, User $target, array $sectionIds): void
    {
        $this->authorize($actor);

        $sections = Section::findMany($sectionIds);

        $this->validateSectionRestrictions($target, $sections);

        DB::transaction(function () use ($actor, $target, $sectionIds, $sections) {
            $before = $target->sections->pluck('id')->toArray();
            $target->sections()->sync($sectionIds);

            AuditService::log(
                $actor,
                'section.assigned',
                User::class,
                $target->id,
                ['sections' => $before],
                ['sections' => $sections->pluck('id')->toArray()],
            );
        });
    }

    private function authorize(?User $actor): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to assign sections.');
        }

        if (! $actor->hasRole('super_admin') && ! $actor->hasRole('admin')) {
            throw new \InvalidArgumentException('Only super_admin or admin may assign sections.');
        }
    }

    /** @param Collection<int, Section> $sections */
    private function validateSectionRestrictions(User $target, $sections): void
    {
        if (! $target->hasAnyRole(self::SECONDARY_ONLY_ROLES)) {
            return;
        }

        $forbidden = $sections->filter(
            fn (Section $s) => in_array($s->code, self::PRIMARY_SECTION_CODES, true)
        );

        if ($forbidden->isNotEmpty()) {
            $names = $forbidden->pluck('name')->join(', ');
            throw new \InvalidArgumentException(
                "head_of_secondary and deputies may not be assigned to primary/early-years sections: {$names}."
            );
        }
    }
}
