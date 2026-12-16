<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Kirim nota penjualan telur ke JOMA sebagai faktur penjualan. Satu nota satu faktur. Nota yang sudah berhasil
 * dikirim tidak dikirim lagi, dan semua hasil (berhasil atau gagal beserta alasannya) dicatat di joma_kirim_penjualan.
 */
class JomaPenjualanKirim
{
    /**
     * @return array{terkirim: int, sudah_ada: int, gagal: int, detail: list<string>}
     */
    public function kirim(string $tgl1, string $tgl2, string $lokasi = 'alpa'): array
    {
        $hasil = ['terkirim' => 0, 'sudah_ada' => 0, 'gagal' => 0, 'detail' => []];

        $notas = $this->ambilNota($tgl1, $tgl2, $lokasi);

        foreach ($notas as $noNota => $rows) {
            $sudahTerkirim = DB::table('joma_kirim_penjualan')->where('no_nota', $noNota)->where('status', 'terkirim')->exists();

            if ($sudahTerkirim) {
                $hasil['sudah_ada']++;

                continue;
            }

            $satu = $this->kirimSatu((string) $noNota, $rows);

            DB::table('joma_kirim_penjualan')->updateOrInsert(['no_nota' => $noNota], [
                'status' => $satu['status'],
                'nomor_joma' => $satu['nomor'],
                'pesan' => $satu['pesan'],
                'dikirim_at' => $satu['status'] === 'terkirim' ? now() : null,
                'updated_at' => now(),
                'created_at' => now(),
            ]);

            if ($satu['status'] === 'terkirim') {
                $hasil['terkirim']++;
                $hasil['detail'][] = "{$noNota} terkirim sebagai {$satu['nomor']}.";
            } else {
                $hasil['gagal']++;
                $hasil['detail'][] = "{$noNota} GAGAL: {$satu['pesan']}";
            }
        }

        return $hasil;
    }

    /**
     * @return Collection<string, Collection<int, object>>
     */
    private function ambilNota(string $tgl1, string $tgl2, string $lokasi): Collection
    {
        return DB::table('invoice_telur as i')
            ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
            ->leftJoin('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
            ->where('i.lokasi', $lokasi)
            ->whereBetween('i.tgl', [$tgl1, $tgl2])
            ->orderBy('i.urutan')
            ->orderBy('i.id_invoice_telur')
            ->get([
                'i.id_invoice_telur', 'i.no_nota', 'i.tgl', 'i.tipe', 'i.id_customer', 'c.nm_customer', 'c.kode_customer', 'p.kode_produk',
                'i.id_produk', 'p.nm_telur', 'i.pcs', 'i.kg_jual', 'i.rp_satuan', 'i.total_rp',
            ])
            ->groupBy('no_nota');
    }

    /**
     * @return array{status: string, nomor: ?string, pesan: ?string}
     */
    private function kirimSatu(string $noNota, Collection $rows): array
    {
        $pertama = $rows->first();

        $kodePelanggan = (string) $pertama->kode_customer;

        if (blank($kodePelanggan)) {
            return $this->gagal("Pelanggan {$pertama->nm_customer} belum punya kode pelanggan di pembukuan.");
        }

        // Kode dikirim apa adanya dari pembukuan: JOMA yang mencocokkannya lewat Pengaturan API (per perusahaan).
        // Kg dikirim dalam kg dan pcs dalam butir, sesuai cara penjualan dicatat di sini.
        $barang = $rows->map(fn ($row) => [
            'kode_barang' => (string) $row->kode_produk,
            'satuan' => $row->tipe === 'kg' ? 'Kg' : 'Pcs',
            'jumlah' => round($row->tipe === 'kg' ? (float) $row->kg_jual : (float) $row->pcs, 4),
            'harga' => round((float) $row->rp_satuan, 4),
        ])->values()->all();

        try {
            $respons = Http::withToken((string) config('services.joma_api.token'))
                ->acceptJson()
                ->timeout(30)
                ->post(rtrim((string) config('services.joma_api.url'), '/').'/api/v1/penjualan', [
                    'external_ref' => $noNota,
                    'tanggal' => (string) $pertama->tgl,
                    'kode_pelanggan' => $kodePelanggan,
                    'keterangan' => 'Penjualan telur '.$noNota,
                    'barang' => $barang,
                ]);
        } catch (ConnectionException $e) {
            return $this->gagal('JOMA tidak bisa dihubungi: '.$e->getMessage());
        }

        if ($respons->successful()) {
            return ['status' => 'terkirim', 'nomor' => (string) $respons->json('nomor'), 'pesan' => null];
        }

        if ($respons->status() === 422) {
            $errors = collect($respons->json('errors') ?? [])->flatten()->implode(' ');

            return $this->gagal($errors !== '' ? $errors : 'Data ditolak JOMA.');
        }

        return $this->gagal("JOMA menjawab {$respons->status()}. Cek token dan alamat JOMA.");
    }

    /**
     * @return array{status: string, nomor: ?string, pesan: string}
     */
    private function gagal(string $pesan): array
    {
        return ['status' => 'gagal', 'nomor' => null, 'pesan' => $pesan];
    }
}
