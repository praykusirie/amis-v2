<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->string('name', 50);
            $table->boolean('separate_stream')->default(false);
            $table->unsignedTinyInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['section_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_groups');
    }
};
