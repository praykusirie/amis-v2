<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_group_id')->constrained('year_groups')->restrictOnDelete();
            $table->string('stream', 10)->nullable();
            $table->string('stream_key', 10)->storedAs("COALESCE(stream, '')");
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['year_group_id', 'stream_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
