<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Support\SectionAssignments;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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
     * Admin and super_admin may set anything allowed by the role rules below. A manager (head or deputy with staff.sections.assign_below)
     * may only change people below them (UserPolicy::changeSections), only to sections they look after themselves, never to none,
     * and never take a section away while the person still works on a class or subject there.
     *
     * @param  array<int>  $sectionIds
     *
     * @throws \InvalidArgumentException
     * @throws ValidationException
     */
    public function execute(?User $actor, User $target, array $sectionIds, ?string $reason = null, ?string $version = null): void
    {
        $this->authorize($actor, $target);

        $sectionIds = collect($sectionIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $sections = Section::findMany($sectionIds);

        $this->validateSectionRestrictions($target, $sections);

        DB::transaction(function () use ($actor, $target, $sectionIds, $sections, $reason, $version) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            // The actor is read again here: a manager demoted or deactivated a moment ago must not finish the job.
            $actor = User::findOrFail($actor->id);
            $manager = ! $actor->hasAnyRole(['super_admin', 'admin']);

            if ($manager) {
                Gate::forUser($actor)->authorize('changeSections', $locked);
                $this->assertManagerMayApply($actor, $locked, $sectionIds);
            }

            app(EffectivePermissionService::class)->assertSectionsCurrent($locked, $version);

            $before = $locked->sections()->pluck('sections.id')->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($before === $sectionIds) {
                return;
            }

            $locked->sections()->sync($sectionIds);

            AuditService::log(
                $actor,
                'section.assigned',
                User::class,
                $locked->id,
                ['sections' => $before],
                array_filter([
                    'sections' => $sections->pluck('id')->toArray(),
                    'actor_roles' => $actor->getRoleNames()->all(),
                    'target_name' => $locked->name,
                    'reason' => $reason,
                ], fn ($value) => $value !== null),
            );
        });

        $target->unsetRelation('sections');
    }

    private function authorize(?User $actor, User $target): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to assign sections.');
        }

        if ($actor->hasAnyRole(['super_admin', 'admin'])) {
            // Called directly (staff creation and the staff import, both behind staff.manage) an admin may set another admin's sections;
            // the staff profile route is stricter and refuses it through UserPolicy::changeSections. Do not widen this without a decision.
            // Only super_admin may change a super_admin's sections.
            if ($target->hasRole('super_admin') && ! $actor->hasRole('super_admin')) {
                throw new \InvalidArgumentException('Only super_admin may change a super_admin\'s sections.');
            }

            return;
        }

        if (! Gate::forUser($actor)->allows('changeSections', $target)) {
            throw new \InvalidArgumentException('Only an admin, or a head or deputy for someone below them who works only in sections they look after, may change sections.');
        }
    }

    /**
     * The extra rules for a manager: only sections they look after, never none, and nothing the person still works on.
     *
     * @param  array<int>  $sectionIds
     */
    private function assertManagerMayApply(User $actor, User $target, array $sectionIds): void
    {
        $own = $actor->sections()->pluck('sections.id')->map(fn ($id) => (int) $id)->all();

        if (array_diff($sectionIds, $own) !== []) {
            throw new \InvalidArgumentException('You can only give the sections you look after.');
        }

        if ($sectionIds === []) {
            throw new \InvalidArgumentException('A person must keep at least one section. Only an admin can leave someone with none.');
        }

        $current = $target->sections()->pluck('sections.id')->map(fn ($id) => (int) $id)->all();
        $counts = SectionAssignments::counts($target);

        foreach (array_diff($current, $sectionIds) as $removedId) {
            $text = SectionAssignments::blockedText($target->name, Section::query()->whereKey($removedId)->value('name') ?? 'that section', $counts[$removedId] ?? 0);

            if ($text !== null) {
                throw new \InvalidArgumentException($text);
            }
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
