<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_id_map', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20); // v1 | primary
            $table->string('entity', 40);
            $table->string('legacy_id', 191);
            $table->unsignedBigInteger('new_id');
            $table->char('checksum', 40)->nullable();
            $table->timestamps();
            $table->unique(['source', 'entity', 'legacy_id']);
            $table->index(['entity', 'new_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_id_map');
    }
};
