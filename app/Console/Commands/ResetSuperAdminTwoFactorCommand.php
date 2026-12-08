<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Console\Command;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

class ResetSuperAdminTwoFactorCommand extends Command
{
    protected $signature = 'app:reset-super-admin-2fa
                            {email : Email address of the locked-out super_admin}';

    protected $description = <<<'TXT'
        Reset two-factor authentication for a locked-out super_admin.

        Recovery steps:
          1. SSH into the server (or run locally).
          2. php artisan app:reset-super-admin-2fa admin@example.com
          3. The user can now log in and re-enable 2FA via Settings › Two-Factor.

        This command is audited. Only use it for genuine lock-outs.
        TXT;

    public function handle(DisableTwoFactorAuthentication $disable): int
    {
        $email = $this->argument('email');

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email '{$email}'.");

            return self::FAILURE;
        }

        if (! $user->hasRole('super_admin')) {
            $this->error("User '{$email}' is not a super_admin. This command is restricted to super_admin accounts.");

            return self::FAILURE;
        }

        if (! $user->two_factor_secret) {
            $this->info("User '{$email}' does not have 2FA enabled. Nothing to reset.");

            return self::SUCCESS;
        }

        $this->warn("This will clear 2FA for super_admin '{$email}' and create an audit log entry.");

        if (! $this->confirm('Proceed?')) {
            $this->line('Aborted.');

            return self::FAILURE;
        }

        $disable($user);

        AuditService::log(null, 'staff.two_factor_reset', User::class, $user->id, null, ['method' => 'artisan']);

        $this->info("2FA has been reset for '{$email}'. The user may now log in and re-enable 2FA.");

        return self::SUCCESS;
    }
}
