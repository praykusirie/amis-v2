<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homework_posts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('posted_by')->constrained('users')->restrictOnDelete();
            $table->enum('kind', ['homework', 'worksheet'])->default('homework');
            $table->string('title', 200);
            $table->text('instructions')->nullable();
            $table->date('due_date')->nullable();
            $table->enum('status', ['active', 'withdrawn'])->default('active');
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('withdraw_reason')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['class_id', 'subject_id', 'status', 'due_date'], 'homework_class_subject_status_due');
            $table->index('term_id');
            $table->index('posted_by');
        });

        Schema::create('homework_attachments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('homework_post_id')->constrained('homework_posts')->cascadeOnDelete();
            $table->string('stored_path', 255);
            $table->string('display_name', 150);
            $table->string('ext', 8);
            $table->string('mime', 120);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamp('detached_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['homework_post_id', 'detached_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homework_attachments');
        Schema::dropIfExists('homework_posts');
    }
};
