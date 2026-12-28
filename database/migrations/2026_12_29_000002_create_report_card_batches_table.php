<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One class run. `cursor` is the last pupil id handled; `total`, `done`, `failed` are counts. A failure keeps a short code, never exception text.
        // The zip is built in the last step into private storage and expires; `zip_files` and `zip_drafts` say what it holds.
        Schema::create('report_card_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->enum('scope', ['class', 'section'])->default('class');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['queued', 'running', 'done', 'failed', 'cancelled'])->default('queued');
            $table->string('failure_code', 30)->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedBigInteger('cursor')->default(0);
            $table->string('zip_path', 255)->nullable();
            $table->unsignedInteger('zip_files')->default(0);
            $table->unsignedInteger('zip_drafts')->default(0);
            $table->dateTime('zip_expires_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->index(['class_id', 'level_term_id', 'status']);
            $table->index('zip_expires_at');
        });

        // One row per pupil of the batch: what happened to that card. A pupil whose card could not even be prepared has no report_cards row, so the outcome lives here.
        Schema::create('report_card_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('report_card_batches')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('report_card_id')->nullable()->constrained('report_cards')->nullOnDelete();
            $table->enum('state', ['pending', 'done', 'failed'])->default('pending');
            $table->string('failure_code', 30)->nullable();
            $table->boolean('unchanged')->default(false);
            $table->timestamps();
            $table->unique(['batch_id', 'student_id']);
            $table->index(['batch_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_batch_items');
        Schema::dropIfExists('report_card_batches');
    }
};
