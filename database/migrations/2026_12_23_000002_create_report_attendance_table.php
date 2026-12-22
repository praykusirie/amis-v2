<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Term day totals for report cards. Both numbers are nullable: an imported legacy row (slice 13d) may hold only one, and a blank is not a zero.
        // Each field has its own source; a sync only ever writes a field whose source is 'auto'. updated_by is nullable for imported rows.
        Schema::create('report_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->unsignedSmallInteger('days_of_school')->nullable();
            $table->unsignedSmallInteger('days_absent')->nullable();
            $table->enum('days_of_school_source', ['auto', 'manual', 'legacy'])->default('auto');
            $table->enum('days_absent_source', ['auto', 'manual', 'legacy'])->default('auto');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'term_id']);
            $table->index('term_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_attendance');
    }
};
