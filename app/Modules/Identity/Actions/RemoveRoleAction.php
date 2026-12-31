<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Services\EffectivePermissionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RemoveRoleAction
{
    /**
     * @throws \InvalidArgumentException
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $target, string $roleName, string $reason, ?string $version = null): void
    {
        DB::transaction(function () use ($actor, $target, $roleName, $reason, $version) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            // The actor is read again here: a manager demoted or deactivated a moment ago must not finish the job.
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('changeRole', [$locked, $roleName]);
            app(EffectivePermissionService::class)->assertCurrent($locked, $version);

            if (! $actor->hasRole('super_admin') && ($roleName === 'super_admin' || $locked->hasRole('super_admin'))) {
                throw new \InvalidArgumentException('Only super_admin may modify a super_admin account.');
            }

            if (! $locked->hasRole($roleName)) {
                throw new \InvalidArgumentException("This user does not hold the role '{$roleName}'.");
            }

            if ($roleName === 'super_admin') {
                $this->assertAnotherActiveSuperAdmin($locked);
            }

            $before = $locked->getRoleNames()->all();
            $locked->removeRole($roleName);

            // These two exist only for super_admin, so a direct grant must not outlive the role.
            $dropped = $roleName === 'super_admin'
                ? $locked->permissions()->whereIn('name', ['trash.purge', 'sms.manage'])->pluck('name')->all()
                : [];

            if ($dropped !== []) {
                $locked->revokePermissionTo($dropped);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            AuditService::log(
                $actor,
                'role.removed',
                User::class,
                $locked->id,
                ['roles' => $before],
                [
                    'roles' => $locked->roles()->pluck('name')->all(),
                    'role_removed' => $roleName,
                    ...($dropped !== [] ? ['grants_removed' => $dropped] : []),
                    'target_name' => $locked->name,
                    'actor_roles' => $actor->getRoleNames()->all(),
                    'reason' => $reason,
                ],
            );
        });

        $target->unsetRelation('roles');
    }

    private function assertAnotherActiveSuperAdmin(User $target): void
    {
        // Locking the role row serialises two super_admins removing each other.
        Role::where('name', 'super_admin')->lockForUpdate()->first();

        if (! User::role('super_admin')->where('is_active', true)->whereKeyNot($target->id)->lockForUpdate()->first()) {
            throw new \InvalidArgumentException('The last active super_admin cannot lose that role.');
        }
    }
}
