<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A card may be made only for a (level term, section) with a row here set to "open". No row means closed. `reason` is the admin's own text
        // (it can hold anything typed), so it is shown to admins only and never copied into an audit row.
        Schema::create('report_card_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_term_id')->constrained('level_terms')->restrictOnDelete();
            $table->foreignId('section_id')->constrained('sections')->restrictOnDelete();
            $table->enum('mode', ['open', 'closed'])->default('closed');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['level_term_id', 'section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_terms');
    }
};
