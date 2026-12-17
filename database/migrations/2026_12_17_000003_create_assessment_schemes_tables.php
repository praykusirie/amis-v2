<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->string('name', 50);
            $table->string('result_type', 30);
            $table->timestamps();

            $table->unique(['section_id', 'name']);
        });

        Schema::create('scheme_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_scheme_id')->constrained('assessment_schemes')->restrictOnDelete();
            $table->unsignedSmallInteger('version');
            $table->foreignId('grade_scale_id')->nullable()->constrained('grade_scales')->restrictOnDelete();
            $table->foreignId('rating_scale_id')->nullable()->constrained('rating_scales')->restrictOnDelete();
            $table->string('missing_policy', 10)->nullable();
            $table->json('rounding_steps');
            $table->string('window_rule', 30);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['assessment_scheme_id', 'version']);
        });

        Schema::create('scheme_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->string('key', 30);
            $table->string('label', 50);
            $table->string('group_key', 30)->nullable();
            // Weight of the part: rows of one group carry the same group weight.
            $table->decimal('weight', 5, 2)->nullable();
            $table->unsignedTinyInteger('sort');
            $table->string('opens_window', 20)->nullable();
            $table->timestamps();

            $table->unique(['scheme_version_id', 'key']);
        });

        Schema::create('scheme_report_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->unsignedTinyInteger('sort');
            $table->timestamps();

            $table->unique(['scheme_version_id', 'subject_id']);
        });

        Schema::create('level_term_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('year_group_id')->constrained('year_groups')->restrictOnDelete();
            $table->enum('entry_kind', ['numeric', 'cpa', 'skill']);
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            // Set when the first mark is entered (3.2). A locked link never changes.
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['level_term_id', 'year_group_id', 'entry_kind'], 'lts_unique_entry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_term_schemes');
        Schema::dropIfExists('scheme_report_subjects');
        Schema::dropIfExists('scheme_components');
        Schema::dropIfExists('scheme_versions');
        Schema::dropIfExists('assessment_schemes');
    }
};
