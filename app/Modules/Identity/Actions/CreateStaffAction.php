<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use App\Modules\Identity\Models\StaffProfile;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class CreateStaffAction
{
    /**
     * Create a staff user, assign role/sections, create staff profile, and send set-password email.
     *
     * @param  array<string, mixed>  $userData  name, email
     * @param  array<string, mixed>  $profileData  staff_number, phone, job_title, department, employment_type, date_joined, emergency_contact_name, emergency_contact_phone
     * @param  int[]  $sectionIds
     *
     * @throws \InvalidArgumentException
     */
    public function execute(
        User $actor,
        array $userData,
        array $profileData,
        string $roleName,
        array $sectionIds = [],
        bool $sendEmail = true,
    ): User {
        return DB::transaction(function () use ($actor, $userData, $profileData, $roleName, $sectionIds, $sendEmail) {
            $isActive = isset($userData['is_active']) ? (bool) $userData['is_active'] : true;

            $user = User::create([
                'name' => $userData['name'],
                'email' => $userData['email'],
                // Random hash — never shown or emailed; user sets own password via link.
                'password' => Hash::make(Str::random(64)),
                'is_active' => $isActive,
            ]);
            // email_verified_at is not user-submitted so forceFill past the guard.
            $user->forceFill(['email_verified_at' => now()])->save();

            (new AssignRoleAction)->execute($actor, $user, $roleName);

            if (! empty($sectionIds)) {
                (new AssignSectionAction)->execute($actor, $user, $sectionIds);
            }

            StaffProfile::create(array_merge(['user_id' => $user->id], $profileData));

            AuditService::log(
                $actor,
                'staff.created',
                User::class,
                $user->id,
                null,
                ['name' => $user->name, 'email' => $user->email, 'role' => $roleName],
            );

            if ($sendEmail) {
                $this->sendSetPasswordNotification($user);
            }

            return $user;
        });
    }

    public function sendSetPasswordNotification(User $user): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('users');
        $token = $broker->createToken($user);

        $user->notify(new ResetPassword($token));
    }
}
