<?php

namespace App\Modules\Imports\Support;

use App\Models\User;
use App\Modules\Core\Models\AcademicYear;
use App\Modules\Core\Models\SchoolClass;
use App\Modules\Core\Models\YearGroup;
use Illuminate\Support\Collection;

class ClassResolver
{
    /** Roles that are restricted to their assigned sections. All others see every active class. */
    private const SECTION_SCOPED_ROLES = [
        'head_of_primary', 'head_of_secondary',
        'deputy_lower_secondary', 'deputy_upper_secondary',
    ];

    /** @var Collection<int, SchoolClass>|null */
    private ?Collection $classes = null;

    /** @var Collection<int, int>|null class IDs allowed for the actor */
    private ?Collection $allowedIds = null;

    public function __construct(private readonly User $actor) {}

    /**
     * Resolve a display name to a SchoolClass, or null if not found.
     * Also populates allowedIds if not already built.
     */
    public function resolve(string $displayName): ?SchoolClass
    {
        $this->load();

        $needle = strtolower(preg_replace('/\s+/', ' ', trim($displayName)));

        return $this->classes->first(function (SchoolClass $c) use ($needle) {
            return strtolower(preg_replace('/\s+/', ' ', trim($c->display_name))) === $needle;
        });
    }

    public function isAllowed(SchoolClass $class): bool
    {
        $this->load();

        // admin / super_admin see all
        if ($this->actor->hasRole(['admin', 'super_admin'])) {
            return true;
        }

        return $this->allowedIds->contains($class->id);
    }

    /** Whether this actor has at least one allowed section. */
    public function hasAnySections(): bool
    {
        // school-wide or non-section-scoped roles: no restriction
        if (! $this->actor->hasAnyRole(self::SECTION_SCOPED_ROLES)) {
            return true;
        }

        $sectionIds = $this->actor->scopedSections()->pluck('sections.id');

        return $sectionIds->isNotEmpty();
    }

    private function load(): void
    {
        if ($this->classes !== null) {
            return;
        }

        $year = AcademicYear::where('is_current', true)->first();

        $this->classes = $year
            ? SchoolClass::with('yearGroup.section')->where('is_active', true)->get()
            : collect();

        // Non-section-scoped users see all active classes
        if (! $this->actor->hasAnyRole(self::SECTION_SCOPED_ROLES)) {
            $this->allowedIds = $this->classes->pluck('id');

            return;
        }

        $sectionIds = $this->actor->scopedSections()->pluck('sections.id');
        $yearGroupIds = YearGroup::whereIn('section_id', $sectionIds)->pluck('id');
        $this->allowedIds = SchoolClass::whereIn('year_group_id', $yearGroupIds)->pluck('id');
    }
}
