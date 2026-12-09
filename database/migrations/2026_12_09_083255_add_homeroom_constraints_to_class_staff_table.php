<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_staff', function (Blueprint $table) {
            // Virtual columns: non-null only for homeroom rows; NULL for assistants.
            // A UNIQUE index on a nullable column ignores NULLs in MariaDB/MySQL,
            // so this enforces at-most-one homeroom per class and per user at DB level.
            $table->bigInteger('homeroom_class_slot')
                ->nullable()
                ->virtualAs("IF(`role` = 'homeroom', `class_id`, NULL)")
                ->after('role');

            $table->bigInteger('homeroom_user_slot')
                ->nullable()
                ->virtualAs("IF(`role` = 'homeroom', `user_id`, NULL)")
                ->after('homeroom_class_slot');

            $table->unique('homeroom_class_slot', 'class_staff_one_homeroom_per_class');
            $table->unique('homeroom_user_slot', 'class_staff_one_homeroom_per_user');
        });
    }

    public function down(): void
    {
        Schema::table('class_staff', function (Blueprint $table) {
            $table->dropUnique('class_staff_one_homeroom_per_class');
            $table->dropUnique('class_staff_one_homeroom_per_user');
            $table->dropColumn(['homeroom_class_slot', 'homeroom_user_slot']);
        });
    }
};
