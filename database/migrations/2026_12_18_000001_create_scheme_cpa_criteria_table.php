<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The CPA criteria a scheme version rates, three per subject. A change is a new version.
        Schema::create('scheme_cpa_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort');
            $table->timestamps();

            $table->unique(['scheme_version_id', 'subject_id', 'name'], 'scheme_cpa_criteria_unique');
        });

        // Where a CPA subject is offered: data, so "no Music in Years 1 and 2" needs no code.
        Schema::create('scheme_subject_year_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('year_group_id')->constrained('year_groups')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['scheme_version_id', 'subject_id', 'year_group_id'], 'scheme_subject_year_groups_unique');
        });

        // One row per cell. The option is null once cleared: the row stays, nothing is deleted.
        Schema::create('cpa_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('criterion_id')->constrained('scheme_cpa_criteria')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('rating_option_id')->nullable()->constrained('rating_scale_options')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'criterion_id', 'level_term_id'], 'cpa_ratings_cell');
            $table->index(['level_term_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpa_ratings');
        Schema::dropIfExists('scheme_subject_year_groups');
        Schema::dropIfExists('scheme_cpa_criteria');
    }
};
