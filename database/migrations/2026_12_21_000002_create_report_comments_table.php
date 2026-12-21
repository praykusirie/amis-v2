<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The whole-report (homeroom or class teacher) comment: one row per student and term, primary and secondary.
        // Every column of the unique key is NOT NULL, or MariaDB would allow duplicates.
        Schema::create('report_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->text('class_teacher_notes')->nullable();
            $table->text('auto_comment')->nullable();
            $table->foreignId('comment_rule_id')->nullable()->constrained('comment_rules')->restrictOnDelete();
            $table->text('strengths')->nullable();
            $table->text('areas_for_improvement')->nullable();
            $table->json('framework_codes')->nullable();
            // v1 lesson objective id; no foreign key until the planning module exists, so an import loses nothing.
            $table->unsignedInteger('lesson_objective_ref')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'level_term_id'], 'report_comments_cell');
            $table->index('level_term_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_comments');
    }
};
