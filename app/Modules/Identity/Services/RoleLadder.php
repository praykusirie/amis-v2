<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\RoleSetting;
use Spatie\Permission\Models\Role;

/**
 * The manager ladder in one place. A manager may act only on a person of a LOWER rank than their own, and only give or take
 * away roles of a lower rank. A person's rank is the highest rank among their roles. Nothing here changes what anyone can
 * see: data scope stays with sections and permissions.
 *
 * Heads and deputies (anyone below admin) may hand out only roles an admin has flagged "managers may assign", and only to people
 * whose sections are all inside their own. Admin may hand out any role below admin, and must hold every permission that role adds.
 */
class RoleLadder
{
    public const NOT_ALLOWED_TO_MANAGE = 'no_permission';

    public function rankOfRole(string $roleName): int
    {
        $row = $this->setting($roleName);

        return $row !== null
            ? $row->rank
            : (int) config('permissions_catalog.ladder.'.$roleName, config('permissions_catalog.ladder_default_rank'));
    }

    /** The highest rank among the person's roles; a person with no role is 0. */
    public function rankOfUser(User $user): int
    {
        $ranks = $user->getRoleNames()->map(fn (string $name) => $this->rankOfRole($name));

        return $ranks->isEmpty() ? 0 : (int) $ranks->max();
    }

    public function isFlagged(string $roleName): bool
    {
        $row = $this->setting($roleName);

        if ($row !== null) {
            return $row->managers_may_assign;
        }

        return in_array($roleName, config('permissions_catalog.limited_assignable_roles'), true);
    }

    /**
     * Why $actor may not give (or take away) $roleName to $target, or null when they may. The reason is a short code
     * the screens turn into a sentence. $removing skips the permission test: taking a role away cannot raise anyone.
     */
    public function refusal(User $actor, User $target, string $roleName, bool $removing = false): ?string
    {
        if ($actor->id === $target->id) {
            return 'self';
        }

        if ($actor->hasRole('super_admin')) {
            return null;
        }

        $isAdmin = $actor->hasRole('admin');

        if (! ($actor->can('staff.roles.assign_limited') || ($isAdmin && $actor->can('staff.manage')))) {
            return self::NOT_ALLOWED_TO_MANAGE;
        }

        $actorRank = $this->rankOfUser($actor);

        if ($actorRank <= $this->rankOfUser($target)) {
            return 'target_not_below';
        }

        if ($actorRank <= $this->rankOfRole($roleName)) {
            return 'role_not_below';
        }

        if (! $isAdmin) {
            if (! $this->sectionsWithin($target, $actor)) {
                return 'outside_sections';
            }

            if (! $this->isFlagged($roleName)) {
                return 'role_not_flagged';
            }

            return null;
        }

        if ($removing || $this->isFlagged($roleName)) {
            return null;
        }

        $missing = $this->missingPermissions($actor, $target, $roleName);

        return $missing === [] ? null : 'missing_permissions';
    }

    public function mayChangeRole(User $actor, User $target, string $roleName, bool $removing = false): bool
    {
        return $this->refusal($actor, $target, $roleName, $removing) === null;
    }

    /**
     * Permissions the role would add to $target that $actor does not hold. Used for roles that are not flagged.
     *
     * @return string[]
     */
    public function missingPermissions(User $actor, User $target, string $roleName): array
    {
        $service = app(EffectivePermissionService::class);
        $role = Role::where('name', $roleName)->first();

        if ($role === null) {
            return [];
        }

        $added = array_diff($role->permissions()->pluck('name')->all(), $service->effectiveAbilities($target));

        return array_values(array_diff($added, $service->effectiveAbilities($actor)));
    }

    /**
     * Whether $actor stands above $target on the ladder AND every section of $target is also the actor's. Used for the per-person
     * permission panel: a head or deputy may manage someone only when both hold. Admin and super_admin are judged by their own permission.
     */
    public function mayManagePerson(User $actor, User $target): bool
    {
        return $actor->id !== $target->id
            && $this->rankOfUser($actor) > $this->rankOfUser($target)
            && $this->sectionsWithin($target, $actor);
    }

    /** Non-empty, and every one of the target's sections is also the actor's. */
    private function sectionsWithin(User $target, User $actor): bool
    {
        $targetSections = $target->sections()->pluck('sections.id');

        return $targetSections->isNotEmpty()
            && $targetSections->diff($actor->sections()->pluck('sections.id'))->isEmpty();
    }

    private function setting(string $roleName): ?RoleSetting
    {
        return RoleSetting::query()
            ->whereIn('role_id', Role::query()->where('name', $roleName)->select('id'))
            ->first();
    }
}
