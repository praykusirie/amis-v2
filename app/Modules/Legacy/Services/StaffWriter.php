<?php

namespace App\Modules\Legacy\Services;

use App\Models\User;
use App\Modules\Core\Models\Section;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Actions\AssignRoleAction;
use App\Modules\Identity\Actions\CreateStaffAction;
use App\Modules\Identity\Models\StaffProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Creates staff accounts with an unusable random password and never sends mail. [USER 2026-12-18] */
class StaffWriter
{
    /** @param  list<string>  $roles  first role creates the account, the rest are added
     * @param  list<string>  $sectionCodes */
    public function create(User $actor, string $name, string $email, bool $active, array $roles, array $sectionCodes): User
    {
        $sectionIds = Section::whereIn('code', $sectionCodes)->pluck('id')->all();

        if ($roles === []) {
            return DB::transaction(function () use ($actor, $name, $email, $active): User {
                $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(64)), 'is_active' => $active]);
                $user->forceFill(['email_verified_at' => now()])->save();
                StaffProfile::create(['user_id' => $user->id]);
                AuditService::log($actor, 'staff.created', User::class, $user->id, null, ['role' => null]);

                return $user;
            });
        }

        return DB::transaction(function () use ($actor, $name, $email, $active, $roles, $sectionIds): User {
            $user = (new CreateStaffAction)->execute(
                $actor, ['name' => $name, 'email' => $email, 'is_active' => $active], [], $roles[0], $sectionIds, false,
            );
            foreach (array_slice($roles, 1) as $role) {
                (new AssignRoleAction)->execute($actor, $user, $role);
            }

            return $user;
        });
    }

    /** @param  list<string>  $roles */
    public function addRoles(User $actor, User $user, array $roles): int
    {
        $added = 0;
        foreach ($roles as $role) {
            if (! $user->hasRole($role)) {
                (new AssignRoleAction)->execute($actor, $user, $role);
                $added++;
            }
        }

        return $added;
    }
}
