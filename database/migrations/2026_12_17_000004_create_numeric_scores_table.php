<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per cell. Every unique-key column is NOT NULL, or MariaDB would allow duplicates.
        Schema::create('numeric_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('scheme_component_id')->constrained('scheme_components')->restrictOnDelete();
            // Decimal so migrated legacy marks fit; typed marks are whole numbers.
            $table->decimal('value', 5, 2)->nullable();
            $table->enum('status', ['entered', 'absent', 'not_entered']);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'subject_id', 'level_term_id', 'scheme_component_id'], 'numeric_scores_cell');
            $table->index(['level_term_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('numeric_scores');
    }
};
