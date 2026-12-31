<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

        $this->backfill();
    }

    /**
     * Frozen on purpose: this migration must keep working however the app code changes later, so it reads no config, model or
     * seeder. It only adds rows to role_settings; no role and no permission is touched.
     */
    private function backfill(): void
    {
        $ranks = [
            'super_admin' => 100, 'admin' => 90,
            'head_of_primary' => 70, 'head_of_secondary' => 70,
            'deputy_lower_secondary' => 50, 'deputy_upper_secondary' => 50,
            'parent' => 0,
        ];
        $builtIn = [
            'super_admin', 'admin', 'head_of_secondary', 'head_of_primary', 'deputy_lower_secondary', 'deputy_upper_secondary',
            'homeroom_teacher', 'assistant_teacher', 'subject_teacher', 'exam_reviewer', 'print_coordinator',
            'admission_officer', 'accountant', 'parent',
        ];
        $flagged = ['homeroom_teacher', 'assistant_teacher', 'subject_teacher'];
        $now = now();

        foreach (DB::table('roles')->orderBy('id')->get(['id', 'name']) as $role) {
            $label = ucfirst(str_replace('_', ' ', $role->name));
            $isSystem = in_array($role->name, $builtIn, true);

            DB::table('role_settings')->insert([
                'role_id' => $role->id,
                'label' => $label,
                'label_key' => mb_strtolower(trim(preg_replace('/[\s_\-]+/u', ' ', $label))),
                'rank' => $ranks[$role->name] ?? 10,
                'is_system' => $isSystem,
                'managers_may_assign' => $isSystem && in_array($role->name, $flagged, true),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('role_settings');
    }
};
