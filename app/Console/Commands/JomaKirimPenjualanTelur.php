<?php

namespace App\Console\Commands;

use App\Services\JomaPenjualanKirim;
use Illuminate\Console\Command;

class JomaKirimPenjualanTelur extends Command
{
    protected $signature = 'joma:kirim-penjualan-telur {tgl1 : Tanggal awal (YYYY-MM-DD)} {tgl2 : Tanggal akhir (YYYY-MM-DD)} {--lokasi=alpa : Lokasi penjualan telur}';

    protected $description = 'Kirim nota penjualan telur ke JOMA sebagai faktur penjualan (yang sudah terkirim dilewati)';

    public function handle(JomaPenjualanKirim $kirim): int
    {
        $tgl1 = (string) $this->argument('tgl1');
        $tgl2 = (string) $this->argument('tgl2');

        if ($tgl2 < $tgl1) {
            $this->error('Tanggal akhir harus sama atau setelah tanggal awal.');

            return self::FAILURE;
        }

        $hasil = $kirim->kirim($tgl1, $tgl2, (string) $this->option('lokasi'));

        foreach ($hasil['detail'] as $baris) {
            $this->line($baris);
        }

        $this->info("Terkirim: {$hasil['terkirim']}, sudah pernah terkirim: {$hasil['sudah_ada']}, gagal: {$hasil['gagal']}.");

        return $hasil['gagal'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
