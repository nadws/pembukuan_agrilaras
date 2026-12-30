<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades;

return new class extends Migration
{
    /** Nilai rupiah baris stok sebelum dinilai ulang cut off, untuk dikembalikan saat cut off dibatalkan. */
    public function up(): void
    {
        Facades\Schema::create('cutoff_pakan_nilai_awal', function (Blueprint $table) {
            $table->date('tanggal');
            $table->unsignedBigInteger('id_stok_telur');
            $table->decimal('total_rp', 18, 4);
            $table->primary(['tanggal', 'id_stok_telur']);
        });
    }

    public function down(): void
    {
        Facades\Schema::dropIfExists('cutoff_pakan_nilai_awal');
    }
};
