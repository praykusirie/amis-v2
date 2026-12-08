<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeactivateUserAction
{
    /**
     * @throws AuthorizationException
     * @throws \InvalidArgumentException
     */
    public function execute(User $actor, User $target): void
    {
        Gate::forUser($actor)->authorize('deactivate', $target);

        DB::transaction(function () use ($actor, $target) {
            $fresh = User::lockForUpdate()->findOrFail($target->id);

            if ($actor->id === $target->id) {
                throw new \InvalidArgumentException('You cannot deactivate your own account.');
            }

            if ($target->hasRole('super_admin')) {
                $activeCount = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();

                if ($activeCount <= 1) {
                    throw new \InvalidArgumentException('Cannot deactivate the last active super_admin.');
                }
            }

            $fresh->forceFill([
                'is_active' => false,
                'remember_token' => null,
            ])->save();

            DB::table('sessions')->where('user_id', $fresh->id)->delete();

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
}
