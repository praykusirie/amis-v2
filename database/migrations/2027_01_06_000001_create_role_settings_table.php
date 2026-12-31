<?php

use App\Modules\Identity\Support\RoleSettingsBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row of manager-ladder settings per role (spatie's roles table is left alone). A database that already has roles gets a
 * row for each of them here; a new database gets them from the seeder, because the roles do not exist yet when this runs.
 * No role's permissions are touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->unique()->constrained('roles')->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('label_key', 80)->unique();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('rank')->default(10);
            $table->boolean('is_system')->default(false);
            $table->boolean('managers_may_assign')->default(false);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('rank');
        });

        RoleSettingsBackfill::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('role_settings');
    }
};
