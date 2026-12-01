<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class UnlockLoginCommand extends Command
{
    protected $signature = 'app:unlock-login
                            {email : The email address to unlock}
                            {--ip= : Also clear the per-email|ip throttle for this email}';

    protected $description = 'Clear login rate-limit locks for an email address';

    public function handle(): int
    {
        $email = $this->argument('email');
        $emailKey = Str::transliterate(Str::lower($email));

        RateLimiter::clear($emailKey);
        $this->info("Per-email account lockout cleared for {$email}.");

        if ($ip = $this->option('ip')) {
            $throttleKey = Str::transliterate(Str::lower($email).'|'.$ip);
            RateLimiter::clear($throttleKey);
            $this->info("Per-IP throttle cleared for {$email} from {$ip}.");
        }

        return self::SUCCESS;
    }
}
