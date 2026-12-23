<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per correction: it points at the new snapshot version it created. The old and new marks live here (staff history), never in the audit log.
        Schema::create('result_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('result_snapshot_id')->unique()->constrained('result_snapshots')->restrictOnDelete();
            $table->string('reason', 500);
            $table->json('changes');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_corrections');
    }
};
