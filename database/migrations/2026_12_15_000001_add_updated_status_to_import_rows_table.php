<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The staff import marks a committed update row 'updated'; the column had no such value. */
    public function up(): void
    {
        Schema::table('import_rows', function (Blueprint $table) {
            $table->enum('status', ['new', 'update', 'duplicate', 'skipped', 'error', 'committed', 'updated'])
                ->default('new')
                ->change();
        });
    }

    public function down(): void
    {
        DB::table('import_rows')->where('status', 'updated')->update(['status' => 'committed']);

        Schema::table('import_rows', function (Blueprint $table) {
            $table->enum('status', ['new', 'update', 'duplicate', 'skipped', 'error', 'committed'])
                ->default('new')
                ->change();
        });
    }
};
