<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Seeded EMPTY: the owner sends the confirmed Mathematics names first.
        Schema::create('framework_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Optional: nobody is required to write one. Two states only (draft, submitted).
        Schema::create('lesson_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('scheme_row_id')->nullable()->constrained('schemes_of_work')->nullOnDelete();
            $table->unsignedTinyInteger('week_no');
            $table->unsignedTinyInteger('day_no')->default(0);
            $table->unsignedTinyInteger('lesson_no')->default(1);
            $table->string('topic', 255)->nullable();
            $table->unsignedSmallInteger('timing_minutes')->nullable();
            $table->text('activities_whole')->nullable();
            $table->text('activities_group')->nullable();
            $table->text('activities_individual')->nullable();
            $table->text('resources')->nullable();
            $table->text('evidence')->nullable();
            $table->text('differentiation')->nullable();
            $table->text('homework_extension')->nullable();
            $table->enum('status', ['draft', 'submitted'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['term_id', 'class_id', 'subject_id', 'week_no', 'day_no', 'lesson_no'], 'lesson_plans_one_per_slot');
            $table->index(['scheme_row_id', 'status']);
            $table->index(['owner_id', 'status']);
        });

        Schema::create('lesson_plan_objectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_plan_id')->constrained()->cascadeOnDelete();
            $table->enum('kind', ['objective', 'success_criteria']);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('text', 1000);
            $table->index(['lesson_plan_id', 'kind', 'sort']);
        });

        Schema::create('lesson_plan_framework_codes', function (Blueprint $table) {
            $table->foreignId('lesson_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('framework_code_id')->constrained()->restrictOnDelete();
            $table->primary(['lesson_plan_id', 'framework_code_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_plan_framework_codes');
        Schema::dropIfExists('lesson_plan_objectives');
        Schema::dropIfExists('lesson_plans');
        Schema::dropIfExists('framework_codes');
    }
};
