<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades;

return new class extends Migration
{
    /** Saldo sistem sebelum cut off, untuk melihat selisih setelah disimpan. */
    public function up(): void
    {
        Facades\Schema::table('cutoff_pakan', function (Blueprint $table) {
            $table->decimal('sistem_qty', 18, 4)->default(0)->after('id_produk');
            $table->decimal('sistem_rp', 18, 2)->default(0)->after('sistem_qty');
        });
    }

    public function down(): void
    {
        Facades\Schema::table('cutoff_pakan', function (Blueprint $table) {
            $table->dropColumn(['sistem_qty', 'sistem_rp']);
        });
    }
};
