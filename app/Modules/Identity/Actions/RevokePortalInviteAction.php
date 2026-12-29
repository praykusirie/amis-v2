<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\Guardian;
use App\Modules\Identity\Models\PortalInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RevokePortalInviteAction
{
    /** Cancels every open invitation of the guardian; returns how many. */
    public function execute(Guardian $guardian, User $actor): int
    {
        Gate::forUser($actor)->authorize('revoke', [PortalInvite::class, $guardian]);

        return DB::transaction(function () use ($guardian, $actor): int {
            $count = PortalInvite::where('guardian_id', $guardian->id)->open()->update(['revoked_at' => now(), 'revoked_reason' => 'staff']);
            if ($count > 0) {
                AuditService::log($actor, 'portal.invite_revoked', 'guardian', $guardian->id, null, ['count' => $count]);
            }

            return $count;
        });
    }
}
