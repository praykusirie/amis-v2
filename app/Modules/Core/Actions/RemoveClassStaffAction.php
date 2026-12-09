<?php

namespace App\Modules\Core\Actions;

use App\Models\User;
use App\Modules\Core\Models\ClassStaff;
use App\Modules\Core\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RemoveClassStaffAction
{
    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, ClassStaff $classStaff): void
    {
        Gate::forUser($actor)->authorize('delete', $classStaff);

        DB::transaction(function () use ($actor, $classStaff): void {
            $before = ['class_id' => $classStaff->class_id, 'user_id' => $classStaff->user_id, 'role' => $classStaff->role];

            $classStaff->delete();

            // Intentionally NOT removing the spatie role (decision 3):
            // a teacher removed from a class may still hold the role for other classes
            // or may be re-assigned; role revocation is a separate admin action.

            AuditService::log(
                $actor,
                'class_staff.removed',
                ClassStaff::class,
                $classStaff->id,
                $before,
                null,
            );
        });
    }
}
