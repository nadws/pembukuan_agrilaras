<?php

namespace App\Console\Commands;

use App\Http\Controllers\PenjualanTelurApiController;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Cek data penjualan telur yang akan dikirim ke POMA: memakai jalur API yang sama, lalu memeriksa total tiap nota
 * dengan total di database dan menulis hasilnya ke storage/app/joma/.
 * Pemakaian: php artisan penjualan:cek-joma 2026-12-01 2026-12-07   (butuh PENJUALAN_API_TOKEN di .env)
 */
class PenjualanJomaCek extends Command
{
    protected $signature = 'penjualan:cek-joma {tgl1} {tgl2}';

    protected $description = 'Cek data penjualan telur yang dikirim ke POMA (format joma).';

    private const LOKASI_GUDANG = ['01' => 'mtd', 'BJM' => 'alpa'];

    public function handle(PenjualanTelurApiController $api): int
    {
        $token = (string) config('services.penjualan_api.token');

        if ($token === '') {
            $this->error('PENJUALAN_API_TOKEN belum diisi di .env.');

            return self::FAILURE;
        }

        $request = Request::create('/api/penjualan-telur', 'GET', [
            'tgl1' => $this->argument('tgl1'), 'tgl2' => $this->argument('tgl2'), 'format' => 'joma',
        ]);
        $request->headers->set('Authorization', 'Bearer '.$token);

        $notas = collect(json_decode($api->__invoke($request)->getContent(), true)['data']);

        $adaCatatan = 0;
        $batal = 0;
        $tidakCocok = [];
        $alasan = [];

        foreach ($notas as $nota) {
            if ($nota['batal']) {
                $batal++;

                continue;
            }

            foreach ($nota['catatan'] as $pesan) {
                $alasan[$pesan] = ($alasan[$pesan] ?? 0) + 1;
            }

            if ($nota['catatan'] !== []) {
                $adaCatatan++;

                continue;
            }

            $kirim = collect($nota['barang'])->sum(fn ($b) => $b['jumlah'] * $b['harga']);
            $lokasi = self::LOKASI_GUDANG[$nota['kode_gudang']] ?? null;
            $db = DB::table('invoice_telur')->where('no_nota', $nota['external_ref'])->where('lokasi', $lokasi)
                ->where('void', '<>', 'Y')->sum('total_rp');

            if (abs($kirim - $db) > 1) {
                $tidakCocok[] = sprintf('%s: dikirim %s, di database %s', $nota['external_ref'], number_format($kirim, 0, ',', '.'), number_format($db, 0, ',', '.'));
            }
        }

        $this->info('Nota dikirim: '.$notas->count().' (siap: '.($notas->count() - $adaCatatan - $batal).', ada catatan: '.$adaCatatan.', dibatalkan: '.$batal.')');
        $this->line('Total nota tidak cocok dengan database: '.count($tidakCocok));

        foreach ($alasan as $pesan => $jumlah) {
            $this->warn("- {$pesan} ({$jumlah} baris)");
        }

        foreach (array_slice($tidakCocok, 0, 20) as $baris) {
            $this->error('  '.$baris);
        }

        $file = storage_path('app/joma/penjualan-'.$this->argument('tgl1').'-'.$this->argument('tgl2').'.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode($notas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line('Data lengkap ditulis ke: '.$file);

        return self::SUCCESS;
    }
}
