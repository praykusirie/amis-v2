<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateAdminCommand extends Command
{
    protected $signature = 'app:create-admin
                            {--name= : Full name}
                            {--email= : Email address}';

    protected $description = 'Create an admin user interactively';

    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address'))));

        $nameValidator = Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:255']]);

        if ($nameValidator->fails()) {
            $this->error('Name is required and may not exceed 255 characters.');

            return self::FAILURE;
        }

        $emailValidator = Validator::make(['email' => $email], ['email' => ['required', 'email']]);

        if ($emailValidator->fails()) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error("A user with email '{$email}' already exists.");

            return self::FAILURE;
        }

        $password = $this->secret('Password');
        $confirm = $this->secret('Confirm password');

        if ($password !== $confirm) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        $passwordValidator = Validator::make(['password' => $password], [
            'password' => ['required', Password::defaults()],
        ]);

        if ($passwordValidator->fails()) {
            foreach ($passwordValidator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $user->markEmailAsVerified();

        // Assign super_admin role, creating it if roles haven't been seeded yet.
        $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user->assignRole($role);

        AuditService::log(
            null,
            'role.assigned',
            User::class,
            $user->id,
            ['roles' => []],
            ['roles' => ['super_admin']],
        );

        $this->info("Admin user '{$email}' created successfully with the super_admin role.");

        return self::SUCCESS;
    }
}
