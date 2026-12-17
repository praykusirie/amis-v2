<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Primary only. Null means Monthly, the first period.
        Schema::table('level_terms', function (Blueprint $table) {
            $table->enum('current_assessment', ['monthly', 'midterm', 'endterm'])->nullable()->after('unlock_until');
        });
    }

    public function down(): void
    {
        Schema::table('level_terms', function (Blueprint $table) {
            $table->dropColumn('current_assessment');
        });
    }
};
