<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Early Years competencies a scheme version rates. The track is the scheme (Skill-3 or Skill-4),
        // reached through the version, so one name in both tracks is two rows. A change is a new version.
        Schema::create('scheme_skill_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort');
            $table->timestamps();

            $table->unique(['scheme_version_id', 'name'], 'scheme_skill_categories_unique');
        });

        Schema::create('scheme_skill_competencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('scheme_skill_categories')->restrictOnDelete();
            // The import key, exactly as in the primary sheet; the report label is the printed text.
            $table->string('legacy_name', 150);
            $table->string('report_label', 150);
            // The sheet's row order: the printed report places its ticks by this position.
            $table->unsignedSmallInteger('sort');
            $table->timestamps();

            $table->unique(['scheme_version_id', 'legacy_name'], 'scheme_skill_competencies_unique');
            $table->index(['scheme_version_id', 'category_id', 'sort'], 'scheme_skill_competencies_order');
        });

        // One row per cell, with no class on it: a child who moves keeps the rating. The option is null once cleared.
        Schema::create('skill_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('competency_id')->constrained('scheme_skill_competencies')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('rating_option_id')->nullable()->constrained('rating_scale_options')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'competency_id', 'level_term_id'], 'skill_ratings_cell');
            $table->index(['level_term_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skill_ratings');
        Schema::dropIfExists('scheme_skill_competencies');
        Schema::dropIfExists('scheme_skill_categories');
    }
};
