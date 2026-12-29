<?php

namespace App\Console\Commands;

use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;

class DemoSeedCommand extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Fill a local, staging or testing database with a fake school (refuses real databases)';

    public function handle(): int
    {
        // --force only skips the prompt; the seeder's own guard refuses production.
        return $this->call('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]);
    }
}
