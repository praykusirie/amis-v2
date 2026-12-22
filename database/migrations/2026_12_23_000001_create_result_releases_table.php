<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per level term and section. Parents see a section's results only when status is released and withdrawn_at is empty.
        Schema::create('result_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->enum('status', ['freezing', 'released', 'failed'])->default('freezing');
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('released_at')->nullable();
            $table->unsignedInteger('pupils_total')->default(0);
            $table->unsignedInteger('pupils_done')->default(0);
            $table->unsignedInteger('snapshots_written')->default(0);
            $table->unsignedInteger('skipped_not_calculable')->default(0);
            $table->dateTime('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdraw_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['level_term_id', 'section_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_releases');
    }
};
