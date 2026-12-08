<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->enum('status', ['active', 'promoted', 'repeated', 'transferred', 'graduated', 'left'])->default('active');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();

            // Enforce one active enrollment per student per academic year via a generated column.
            // NULL != NULL in a unique index, so non-active rows can be many.
            $table->tinyInteger('active_slot')->storedAs("CASE WHEN `status` = 'active' THEN 1 ELSE NULL END");
            $table->unique(['student_id', 'academic_year_id', 'active_slot'], 'enrollments_one_active_per_year');

            $table->index('class_id');
            $table->index('academic_year_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};
