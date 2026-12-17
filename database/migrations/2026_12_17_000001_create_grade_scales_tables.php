<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rows are never updated: an edit inserts the next version.
        Schema::create('grade_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('version');
            $table->timestamps();

            $table->unique(['section_id', 'name', 'version']);
        });

        // Lower bound only: a band runs up to the next band, so there are no gaps or overlaps.
        Schema::create('grade_scale_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_scale_id')->constrained('grade_scales')->restrictOnDelete();
            $table->string('label', 5);
            $table->decimal('min_score', 5, 2);
            $table->string('descriptor', 100)->nullable();
            $table->timestamps();

            $table->unique(['grade_scale_id', 'label']);
            $table->unique(['grade_scale_id', 'min_score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_scale_bands');
        Schema::dropIfExists('grade_scales');
    }
};
