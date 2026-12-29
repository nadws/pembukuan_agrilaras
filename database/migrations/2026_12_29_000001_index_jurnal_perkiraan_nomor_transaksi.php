<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Dipakai query rincian nota telur (PL-TELUR) di laporan closing, yang join jurnal_perkiraan per nomor_transaksi.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jurnal_perkiraan', function (Blueprint $table) {
            $table->index(['nomor_transaksi', 'id_akun_perkiraan'], 'jurnal_perkiraan_nomor_transaksi_akun_index');
        });
    }

    public function down(): void
    {
        Schema::table('jurnal_perkiraan', function (Blueprint $table) {
            $table->dropIndex('jurnal_perkiraan_nomor_transaksi_akun_index');
        });
    }
};
