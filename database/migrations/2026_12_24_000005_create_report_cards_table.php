<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per card VERSION of a pupil and level term. `payload` is everything the card printed (names, marks, comments): personal data, never logged, never in audit rows.
        // `data_hash` covers the payload, the template version, every asset sha256 and the settings printed, so a new version exists only when something printed changed.
        // `provisional` = rendered from live results of an unreleased section (DRAFT watermark); such a card is never approvable. Approval and publishing are 4d.
        Schema::create('report_cards', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('template_id')->constrained('report_templates')->restrictOnDelete();
            $table->unsignedSmallInteger('template_version');
            $table->unsignedSmallInteger('version');
            $table->enum('status', ['draft', 'approved', 'published', 'sent'])->default('draft');
            $table->boolean('provisional')->default(false);
            $table->enum('render_state', ['queued', 'rendering', 'ready', 'failed'])->default('queued');
            $table->string('failure_code', 30)->nullable();
            $table->json('payload');
            $table->char('data_hash', 64);
            $table->date('printed_on');
            $table->string('pdf_path', 255)->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'level_term_id', 'version']);
            $table->index('level_term_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_cards');
    }
};
