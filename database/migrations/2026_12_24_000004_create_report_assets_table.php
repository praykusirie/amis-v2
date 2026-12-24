<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Logos, stamp and signature images printed on report cards. `slot` is the unique place an image fills ('logo', 'signature:12'), so a re-upload replaces the row.
        // The file lives on the private disk under a generated name; sha256 goes into a card's data_hash so a changed image makes the card stale.
        Schema::create('report_assets', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->string('slot', 60)->unique();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('mime', 20);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('kind');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_assets');
    }
};
