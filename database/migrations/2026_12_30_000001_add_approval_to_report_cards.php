<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 4d: approval and publishing are states of one card VERSION row. `superseded` = an older version replaced when a newer one is published.
        // `stale_at` = something that feeds the card changed after approval (a correction, a newer version): the row needs re-approval.
        // `last_reason` = the latest unpublish or withdraw reason (10+ characters); personal data, hidden from JSON, never in the audit (length only).
        Schema::table('report_cards', function (Blueprint $table) {
            $table->enum('status', ['draft', 'approved', 'published', 'sent', 'superseded'])->default('draft')->change();
            $table->foreignId('approved_by')->nullable()->after('generated_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->foreignId('published_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable()->after('published_by');
            $table->foreignId('reversed_by')->nullable()->after('published_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable()->after('reversed_by');
            $table->timestamp('stale_at')->nullable()->after('reversed_at');
            $table->string('last_reason', 500)->nullable()->after('stale_at');
            $table->index(['level_term_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('report_cards', function (Blueprint $table) {
            $table->dropIndex(['level_term_id', 'status']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('published_by');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['approved_at', 'published_at', 'reversed_at', 'stale_at', 'last_reason']);
        });
    }
};
