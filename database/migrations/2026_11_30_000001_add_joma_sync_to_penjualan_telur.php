<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kode pelanggan di JOMA untuk setiap customer, dan catatan setiap nota penjualan telur yang sudah dikirim ke JOMA.
     */
    public function up(): void
    {
        if (Schema::hasTable('customer') && ! Schema::hasColumn('customer', 'kode_joma')) {
            Schema::table('customer', function (Blueprint $table): void {
                $table->string('kode_joma', 50)->nullable()->after('nm_customer');
            });
        }

        if (! Schema::hasTable('joma_kirim_penjualan')) {
            Schema::create('joma_kirim_penjualan', function (Blueprint $table): void {
                $table->id();
                $table->string('no_nota', 40)->unique();
                $table->string('status', 20);
                $table->string('nomor_joma', 40)->nullable();
                $table->text('pesan')->nullable();
                $table->timestamp('dikirim_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('joma_kirim_penjualan');

        if (Schema::hasTable('customer') && Schema::hasColumn('customer', 'kode_joma')) {
            Schema::table('customer', function (Blueprint $table): void {
                $table->dropColumn('kode_joma');
            });
        }
    }
};
