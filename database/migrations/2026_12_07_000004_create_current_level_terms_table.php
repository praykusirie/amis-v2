<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Exactly 2 rows (primary, secondary). PK on level guarantees one current
        // term per level at the database level. Never INSERT/DELETE after seeding.
        Schema::create('current_level_terms', function (Blueprint $table) {
            $table->enum('level', ['primary', 'secondary']);
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();

            $table->primary('level');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('current_level_terms');
    }
};
