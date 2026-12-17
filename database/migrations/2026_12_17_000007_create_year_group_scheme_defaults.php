<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which scheme (not version) a year group uses. A term link pins the version.
        Schema::create('year_group_scheme_defaults', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_group_id')->constrained('year_groups')->cascadeOnDelete();
            $table->enum('entry_kind', ['numeric', 'cpa', 'skill']);
            $table->foreignId('assessment_scheme_id')->constrained('assessment_schemes')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['year_group_id', 'entry_kind'], 'ygsd_unique_entry');
        });

        // Links made by hand before this existed count as manual, so nothing moves them.
        Schema::table('level_term_schemes', function (Blueprint $table) {
            $table->enum('source', ['default', 'manual'])->default('manual');
        });
    }

    public function down(): void
    {
        Schema::table('level_term_schemes', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::dropIfExists('year_group_scheme_defaults');
    }
};
