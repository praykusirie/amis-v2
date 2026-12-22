<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A cleared register (or one pupil's row), kept 90 days so it can be restored. The payload holds ids, statuses and notes only, no names.
        // This is not the Phase 12 recycle bin; it archives attendance only.
        Schema::create('daily_attendance_trash', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->date('attendance_date');
            $table->foreignId('term_id')->constrained('terms')->restrictOnDelete();
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cleared_at');
            $table->dateTime('purge_after');
            $table->dateTime('restored_at')->nullable();
            $table->foreignId('restored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('payload');
            $table->timestamps();
            $table->index(['class_id', 'attendance_date']);
            $table->index('purge_after');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_attendance_trash');
    }
};
