<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examination_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->enum('status', ['open', 'closed'])->default('open');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['section_id', 'term_id', 'closes_at'], 'exam_windows_section_term_closes');
        });

        Schema::create('examination_submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('window_id')->nullable()->constrained('examination_windows')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->enum('document_type', ['exam', 'worksheet']);
            $table->string('title', 255);
            $table->string('file_path', 255);
            $table->string('original_filename', 255);
            $table->string('file_mime', 120);
            $table->unsignedInteger('file_size');
            $table->unsignedInteger('copies_required')->default(1);
            $table->text('printing_instructions')->nullable();
            $table->date('needed_by');
            $table->enum('status', ['submitted', 'approved', 'rejected', 'printed']);
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('reviewer_comment')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('printed_at')->nullable();
            $table->foreignId('revision_of')->nullable()->unique()->constrained('examination_submissions')->restrictOnDelete();
            $table->string('print_batch', 40)->nullable();
            $table->unsignedInteger('copies_printed')->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'needed_by']);
            $table->index('submitted_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_submissions');
        Schema::dropIfExists('examination_windows');
    }
};
