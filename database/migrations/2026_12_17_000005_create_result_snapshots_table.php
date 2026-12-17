<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Frozen results. Never updated: a correction is the next snapshot_version.
        Schema::create('result_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->unsignedSmallInteger('snapshot_version');
            $table->foreignId('scheme_version_id')->constrained('scheme_versions')->restrictOnDelete();
            $table->string('result_type', 30);
            $table->json('payload');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'subject_id', 'level_term_id', 'snapshot_version'], 'result_snapshots_version');
            $table->index(['level_term_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_snapshots');
    }
};
