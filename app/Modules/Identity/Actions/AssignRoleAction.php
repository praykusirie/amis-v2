<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Services\EffectivePermissionService;
use App\Modules\Identity\Services\RoleLadder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AssignRoleAction
{
    private const SECONDARY_ONLY_ROLES = [
        'head_of_secondary',
        'deputy_lower_secondary',
        'deputy_upper_secondary',
    ];

    private const PRIMARY_SECTION_CODES = ['early_years', 'primary'];

    private const SECONDARY_SECTION_CODES = ['lower_secondary', 'igcse', 'a_level'];

    /**
     * Assign a role to $target, performed by $actor.
     * Who may do it is decided by UserPolicy::changeRole (the manager ladder, RoleLadder). Then:
     *  - only super_admin may assign super_admin or modify a super_admin.
     *  - exam_reviewer may only be added to a head or deputy.
     *  - head_of_secondary/deputies cannot be assigned if target has primary sections.
     *  - head_of_primary cannot be assigned if target has secondary sections.
     *
     * $reason is required by the role screens; staff creation and import pass none.
     *
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(?User $actor, User $target, string $roleName, ?string $reason = null, ?string $version = null): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to assign roles.');
        }

        DB::transaction(function () use ($actor, $target, $roleName, $reason, $version) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            // The actor is read again here: a manager demoted or deactivated a moment ago must not finish the job.
            $actor = User::findOrFail($actor->id);

            // The database matches names ignoring case, the guards below do not: refuse anything but the stored name.
            // The role row is locked too, so a role cannot be deleted (DeleteRoleAction) while someone is being given it.
            $role = Role::query()->where('name', $roleName)->lockForUpdate()->first() ?? Role::findByName($roleName);
            if ($role->name !== $roleName) {
                throw new \InvalidArgumentException("Unknown role '{$roleName}'.");
            }

            Gate::forUser($actor)->authorize('changeRole', [$locked, $roleName]);
            app(EffectivePermissionService::class)->assertCurrent($locked, $version);
            $this->assertRules($actor, $locked, $roleName);

            $before = $locked->getRoleNames()->all();
            $locked->assignRole($role);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            AuditService::log(
                $actor,
                'role.assigned',
                User::class,
                $locked->id,
                ['roles' => $before],
                array_filter([
                    'roles' => $locked->roles()->pluck('name')->all(),
                    'role_added' => $roleName,
                    'target_name' => $locked->name,
                    'actor_roles' => $actor->getRoleNames()->all(),
                    'via_flag' => ! $actor->hasAnyRole(['super_admin', 'admin']) && app(RoleLadder::class)->isFlagged($roleName),
                    'reason' => $reason,
                ]),
            );
        });

        $target->unsetRelation('roles');
    }

    private function assertRules(User $actor, User $target, string $roleName): void
    {
        $isSuperAdmin = $actor->hasRole('super_admin');

        if (! $isSuperAdmin && $roleName === 'super_admin') {
            throw new \InvalidArgumentException('Only super_admin may assign the super_admin role.');
        }

        if (! $isSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may modify a super_admin account.');
        }

        // Parent-only accounts never get staff permissions (design section 5).
        if ($roleName !== 'parent' && $target->getRoleNames()->all() === ['parent']) {
            throw new \InvalidArgumentException('A parent-only account cannot be given a staff role.');
        }

        $headOrDeputyRoles = [
            'head_of_primary',
            'head_of_secondary',
            'deputy_lower_secondary',
            'deputy_upper_secondary',
        ];

        if ($roleName === 'exam_reviewer' && ! $target->hasAnyRole($headOrDeputyRoles)) {
            throw new \InvalidArgumentException('exam_reviewer may only be added to a head or deputy.');
        }

        // Assigning a secondary-only role to someone who already has a primary section is refused.
        if (in_array($roleName, self::SECONDARY_ONLY_ROLES, true)) {
            if ($target->sections()->whereIn('code', self::PRIMARY_SECTION_CODES)->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot assign '{$roleName}': user has primary sections assigned. Remove them first."
                );
            }
        }

        // Assigning head_of_primary to someone who already has a secondary section is refused.
        if ($roleName === 'head_of_primary') {
            if ($target->sections()->whereIn('code', self::SECONDARY_SECTION_CODES)->exists()) {
                throw new \InvalidArgumentException(
                    "Cannot assign 'head_of_primary': user has secondary sections assigned. Remove them first."
                );
            }
        }
    }
}
