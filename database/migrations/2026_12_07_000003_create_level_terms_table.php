<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('level_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->enum('level', ['primary', 'secondary']);
            $table->enum('status', ['open', 'closed'])->default('open');
            $table->boolean('is_locked')->default(false);
            $table->boolean('results_released')->default(false);
            $table->boolean('allow_edit')->default(false);
            $table->dateTime('unlock_until')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['term_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_terms');
    }
};
