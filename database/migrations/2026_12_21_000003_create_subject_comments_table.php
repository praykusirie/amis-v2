<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per student, subject and term. Secondary only; the Action refuses primary classes.
        Schema::create('subject_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->text('strengths')->nullable();
            $table->text('areas_for_improvement')->nullable();
            $table->text('auto_comment')->nullable();
            $table->foreignId('comment_rule_id')->nullable()->constrained('comment_rules')->restrictOnDelete();
            $table->json('framework_codes')->nullable();
            $table->unsignedInteger('lesson_objective_ref')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'subject_id', 'level_term_id'], 'subject_comments_cell');
            $table->index(['level_term_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_comments');
    }
};
