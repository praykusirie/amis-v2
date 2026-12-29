<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Exceptions\PortalInviteException;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LinkGuardianToStaffUserAction
{
    /**
     * A guardian who already has a staff sign-in (same email) keeps that account and gains the parent view. No new user, no
     * password or role change; the account stays under the staff rules (2FA included).
     *
     * @throws PortalInviteException
     */
    public function execute(Guardian $guardian, User $actor): User
    {
        Gate::forUser($actor)->authorize('linkStaff', [PortalInvite::class, $guardian]);

        return DB::transaction(function () use ($guardian, $actor): User {
            $guardian = Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            $user = $guardian->email === null ? null : User::where('email', $guardian->email)->lockForUpdate()->first();

            if ($guardian->user_id !== null || $user === null || ! $user->is_active || $user->isPortalOnly()) {
                throw new PortalInviteException('There is no staff account with this email address to link.');
            }
            if (Guardian::where('user_id', $user->id)->exists()) {
                throw new PortalInviteException('That staff account is already linked to a guardian.');
            }

            $guardian->forceFill(['user_id' => $user->id])->save();
            PortalInvite::where('guardian_id', $guardian->id)->open()->update(['revoked_at' => now(), 'revoked_reason' => 'linked_staff']);
            AuditService::log($actor, 'portal.linked_staff_user', 'guardian', $guardian->id, null, ['user_id' => $user->id]);

            return $user;
        });
    }
}
