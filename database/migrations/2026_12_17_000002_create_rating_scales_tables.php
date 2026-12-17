<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rating_scales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('version');
            $table->timestamps();

            $table->unique(['section_id', 'name', 'version']);
        });

        Schema::create('rating_scale_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rating_scale_id')->constrained('rating_scales')->restrictOnDelete();
            $table->string('label', 50);
            $table->string('description')->nullable();
            // Printed legend text only (Skill-4 percentages). Never converts marks to ratings.
            $table->string('legend', 50)->nullable();
            $table->unsignedTinyInteger('sort');
            $table->timestamps();

            $table->unique(['rating_scale_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rating_scale_options');
        Schema::dropIfExists('rating_scales');
    }
};
