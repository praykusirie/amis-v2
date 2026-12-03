<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class AssignRoleAction
{
    /**
     * Assign a role to $target, performed by $actor.
     * Rules:
     *  - Only super_admin/admin may assign roles.
     *  - admin cannot assign super_admin or modify another super_admin.
     *  - exam_reviewer may only be added to a head or deputy.
     *
     * @throws \InvalidArgumentException
     */
    public function execute(?User $actor, User $target, string $roleName): void
    {
        $this->authorize($actor, $target, $roleName);

        DB::transaction(function () use ($actor, $target, $roleName) {
            $before = $target->getRoleNames()->toArray();

            $role = Role::findByName($roleName);
            $target->assignRole($role);

            AuditService::log(
                $actor,
                'role.assigned',
                User::class,
                $target->id,
                ['roles' => $before],
                ['roles' => $target->fresh()->getRoleNames()->toArray()],
            );
        });
    }

    private function authorize(?User $actor, User $target, string $roleName): void
    {
        if ($actor === null) {
            throw new \InvalidArgumentException('An actor is required to assign roles.');
        }

        $isSuperAdmin = $actor->hasRole('super_admin');
        $isAdmin = $actor->hasRole('admin');

        if (! $isSuperAdmin && ! $isAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may assign roles.');
        }

        if (! $isSuperAdmin && $roleName === 'super_admin') {
            throw new \InvalidArgumentException('Only super_admin may assign the super_admin role.');
        }

        if (! $isSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may modify a super_admin account.');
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
    }
}
