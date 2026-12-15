<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AssignSectionAction
{
    private const PRIMARY_SECTION_CODES = ['early_years', 'primary'];

    private const SECONDARY_SECTION_CODES = ['lower_secondary', 'igcse', 'a_level'];

    /** head_of_secondary and deputies: secondary sections only. */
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
    public function execute(?User $actor, User $target, array $sectionIds, ?string $reason = null): void
    {
        $this->authorize($actor, $target);

        $sections = Section::findMany($sectionIds);

        $this->validateSectionRestrictions($target, $sections);

        DB::transaction(function () use ($actor, $target, $sectionIds, $sections, $reason) {
            $before = $target->sections->pluck('id')->toArray();
            $target->sections()->sync($sectionIds);

            AuditService::log(
                $actor,
                'section.assigned',
                User::class,
                $target->id,
                ['sections' => $before],
                array_filter(['sections' => $sections->pluck('id')->toArray(), 'reason' => $reason], fn ($value) => $value !== null),
            );
        });
    }

    private function authorize(?User $actor, User $target): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to assign sections.');
        }

        if (! $actor->hasRole('super_admin') && ! $actor->hasRole('admin')) {
            throw new \InvalidArgumentException('Only super_admin or admin may assign sections.');
        }

        // Only super_admin may change a super_admin's sections.
        if ($target->hasRole('super_admin') && ! $actor->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may change a super_admin\'s sections.');
        }
    }

    /** @param Collection<int, Section> $sections */
    private function validateSectionRestrictions(User $target, $sections): void
    {
        // head_of_secondary and deputies: secondary sections only.
        if ($target->hasAnyRole(self::SECONDARY_ONLY_ROLES)) {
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

        // head_of_primary: primary sections only (early_years and primary).
        if ($target->hasRole('head_of_primary')) {
            $forbidden = $sections->filter(
                fn (Section $s) => in_array($s->code, self::SECONDARY_SECTION_CODES, true)
            );

            if ($forbidden->isNotEmpty()) {
                $names = $forbidden->pluck('name')->join(', ');
                throw new \InvalidArgumentException(
                    "head_of_primary may not be assigned to secondary sections: {$names}."
                );
            }
        }
    }
}
