<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A rule has no score range of its own: its range is the band of this scale with the same label.
        Schema::create('comment_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_scale_id')->constrained('grade_scales')->restrictOnDelete();
            $table->string('grade_label', 5);
            $table->text('template_text');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['grade_scale_id', 'grade_label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_rules');
    }
};
