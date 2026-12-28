<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * TEST SITE ONLY: one fake super admin, so the owner can sign in on a server that has no terminal.
 * The password is random and kept nowhere; the owner sets one through "Forgot password".
 * Not part of DatabaseSeeder; deploy/post-deploy.sh calls it by name.
 */
class StagingAdminSeeder extends Seeder
{
    public const EMAIL = 'admin@example.test';

    public function run(): void
    {
        if (! app()->environment('staging')) {
            throw new RuntimeException('StagingAdminSeeder runs only when APP_ENV=staging.');
        }

        if (User::where('email', self::EMAIL)->exists()) {
            return;
        }

        // All or nothing: a half-made account would be skipped by the next run.
        DB::transaction(function (): void {
            $user = User::create(['name' => 'Test Administrator', 'email' => self::EMAIL, 'password' => Str::password(40), 'is_active' => true]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

            AuditService::log(null, 'role.assigned', User::class, $user->id, ['roles' => []], ['roles' => ['super_admin']]);
        });
    }
}
