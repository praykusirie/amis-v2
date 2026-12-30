<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schemes_of_work', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('week_no');
            $table->unsignedTinyInteger('day_no')->default(0); // 0 = the whole week, 1 to 5 = Monday to Friday
            $table->date('week_start')->nullable();
            $table->date('week_end')->nullable();
            $table->enum('row_type', ['teaching', 'assessment', 'break', 'holiday'])->default('teaching');
            $table->string('topic', 255)->nullable();
            $table->string('subtopic', 255)->nullable();
            $table->text('objective')->nullable();
            $table->text('activities')->nullable();
            $table->text('resources')->nullable();
            $table->text('assessment_notes')->nullable();
            $table->text('reflection')->nullable();
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['term_id', 'class_id', 'subject_id', 'week_no', 'day_no'], 'schemes_one_row_per_slot');
            $table->index(['class_id', 'subject_id']);
            $table->index(['status', 'term_id']);
            $table->index(['owner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schemes_of_work');
    }
};
