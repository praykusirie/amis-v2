<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examination_excuse_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('window_id')->constrained('examination_windows')->restrictOnDelete();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['teacher_id', 'window_id'], 'exam_excuses_teacher_window');
        });

        // Unique: one excuse admits one paper.
        Schema::table('examination_submissions', function (Blueprint $table) {
            $table->foreignId('excuse_request_id')->nullable()->unique()->after('window_id')->constrained('examination_excuse_requests')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('examination_submissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('excuse_request_id');
        });
        Schema::dropIfExists('examination_excuse_requests');
    }
};
