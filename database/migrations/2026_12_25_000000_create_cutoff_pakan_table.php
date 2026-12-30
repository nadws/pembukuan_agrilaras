<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades;

return new class extends Migration
{
    /** Saldo fisik per produk pada tanggal cut off. qty pakan dalam gr; obat dalam satuan stok (pcs). */
    public function up(): void
    {
        Facades\Schema::create('cutoff_pakan', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->unsignedInteger('id_produk');
            $table->decimal('qty_gr', 18, 4)->default(0);
            $table->decimal('harga_sak', 16, 2)->default(0);
            $table->decimal('nilai', 18, 2)->default(0);
            $table->string('admin', 100)->nullable();
            $table->timestamps();
            $table->unique(['tanggal', 'id_produk']);
        });
    }

    public function down(): void
    {
        Facades\Schema::dropIfExists('cutoff_pakan');
    }
};
