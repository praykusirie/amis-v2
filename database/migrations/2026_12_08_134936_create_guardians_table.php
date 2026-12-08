<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('phone_e164', 20)->nullable()->index();
            $table->string('whatsapp', 30)->nullable();
            $table->string('email', 150)->nullable()->index();
            $table->enum('preferred_channel', ['sms', 'whatsapp', 'email'])->default('sms');
            $table->boolean('receive_reports')->default(true);
            $table->boolean('is_primary')->default(false);
            $table->string('address', 255)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardians');
    }
};
