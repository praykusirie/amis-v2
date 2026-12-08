<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('admission_number', 50)->unique();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('preferred_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->enum('gender', ['M', 'F']);
            $table->string('nationality', 100);
            $table->string('house', 50)->nullable();
            $table->string('photo_path')->nullable();
            $table->enum('status', ['active', 'left'])->default('active');
            $table->datetime('left_at')->nullable();
            $table->text('left_reason')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['last_name', 'first_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
