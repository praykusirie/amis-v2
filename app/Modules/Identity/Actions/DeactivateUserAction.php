<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Support\Facades\DB;

class DeactivateUserAction
{
    /**
     * Deactivate a user account.
     *
     * Rules (enforced via hard role checks, not Gate, to survive super_admin bypass):
     *  - actor cannot deactivate themselves.
     *  - cannot deactivate the last active super_admin.
     *  - only super_admin or admin may deactivate.
     *  - admin cannot deactivate a super_admin.
     *
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, User $target): void
    {
        $this->authorize($actor, $target);

        DB::transaction(function () use ($actor, $target) {
            $target->lockForUpdate()->find($target->id);

            $target->forceFill([
                'is_active' => false,
                'remember_token' => null,
            ])->save();

            // Delete all sessions for this user from the database.
            DB::table('sessions')->where('user_id', $target->id)->delete();

            AuditService::log(
                $actor,
                'staff.deactivated',
                User::class,
                $target->id,
                ['is_active' => true],
                ['is_active' => false],
            );
        });
    }

    private function authorize(User $actor, User $target): void
    {
        $actorIsSuperAdmin = $actor->hasRole('super_admin');
        $actorIsAdmin = $actor->hasRole('admin');

        if (! $actorIsSuperAdmin && ! $actorIsAdmin) {
            throw new \InvalidArgumentException('Only super_admin or admin may deactivate users.');
        }

        if ($actor->id === $target->id) {
            throw new \InvalidArgumentException('You cannot deactivate your own account.');
        }

        if (! $actorIsSuperAdmin && $target->hasRole('super_admin')) {
            throw new \InvalidArgumentException('Only super_admin may deactivate a super_admin account.');
        }

        // Guard against deactivating the last active super_admin (checked inside the transaction with a lock).
        if ($target->hasRole('super_admin')) {
            $activeCount = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))
                ->where('is_active', true)
                ->lockForUpdate()
                ->count();

            if ($activeCount <= 1) {
                throw new \InvalidArgumentException('Cannot deactivate the last active super_admin.');
            }
        }
    }
}
