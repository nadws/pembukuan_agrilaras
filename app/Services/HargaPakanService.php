<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Nilai rupiah pakan. File ini harus sama persis di pembukuan_agrilaras dan kandang,
 * karena kedua program menulis ke stok dan jurnal yang sama.
 *
 * Sebelum cut off: harga = rata-rata semua pembelian sejak 2023 (rumus lama).
 * Sesudah cut off: harga = nilai sisa / qty sisa, sehingga qty 0 pasti Rp 0.
 */
class HargaPakanService
{
    public const GRAM_PER_ZAK = 50000;

    /** Saldo awal pakan yang berlaku pada tanggal itu, atau null bila belum ada cut off. */
    public function cutOff(int $idPakan, string $tgl): ?object
    {
        if (! $this->adaTabel()) {
            return null;
        }
        $tanggal = DB::table('cutoff_pakan')->where('tanggal', '<=', $tgl)->max('tanggal');
        if (! $tanggal) {
            return null;
        }

        // Pakan yang tidak tercatat saat cut off berarti saldo awalnya nol.
        return DB::table('cutoff_pakan')->where('tanggal', $tanggal)->where('id_produk', $idPakan)->first()
            ?? (object) ['tanggal' => $tanggal, 'qty_gr' => 0, 'harga_sak' => 0, 'nilai' => 0];
    }

    /** Qty dan rupiah sampai akhir tanggal itu. $kecuali = id_stok_telur yang tidak ikut dihitung. */
    public function saldo(int $idPakan, string $tgl, array $kecuali = []): object
    {
        $cutOff = $this->cutOff($idPakan, $tgl);
        $mutasi = DB::table('stok_produk_perencanaan')
            ->where('id_pakan', $idPakan)->where('tgl', '<=', $tgl)
            ->when($cutOff, fn ($query) => $query->where('tgl', '>', $cutOff->tanggal))
            ->when($kecuali, fn ($query) => $query->whereNotIn('id_stok_telur', $kecuali))
            ->selectRaw("COALESCE(SUM(pcs - pcs_kredit), 0) as gr,
                COALESCE(SUM(CASE WHEN pcs > 0 THEN total_rp + CASE WHEN no_nota LIKE 'FP-%' THEN 0 ELSE biaya_dll END ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN pcs_kredit > 0 THEN total_rp ELSE 0 END), 0) as rp")
            ->first();

        return (object) [
            'gr' => round((float) ($cutOff->qty_gr ?? 0) + (float) $mutasi->gr, 4),
            'rp' => round((float) ($cutOff->nilai ?? 0) + (float) $mutasi->rp, 2),
            'cutOff' => $cutOff,
        ];
    }

    /** Harga per gram pada tanggal itu. 0 bila pakan belum pernah dibeli. */
    public function harga(int $idPakan, string $tgl, array $kecuali = []): float
    {
        $saldo = $this->saldo($idPakan, $tgl, $kecuali);
        if (! $saldo->cutOff) {
            return $this->hargaLama($idPakan, $tgl);
        }

        return $saldo->gr > 0 && $saldo->rp > 0 ? $saldo->rp / $saldo->gr : $this->hargaBeliTerakhir($idPakan, $tgl);
    }

    /** Rupiah pemakaian yang dicatat di stok dan dijurnal. */
    public function nilaiPakai(int $idPakan, string $tgl, float $gr, array $kecuali = []): float
    {
        $harga = $this->harga($idPakan, $tgl, $kecuali);
        if ($harga <= 0) {
            throw ValidationException::withMessages(['perencanaan' => 'Harga pembelian tidak tersedia: '
                .DB::table('tb_produk_perencanaan')->where('id_produk', $idPakan)->value('nm_produk').'.']);
        }

        return round($gr * $harga, 2);
    }

    /** Harga per gram dari penerimaan terakhir, termasuk ongkir fakturnya. */
    public function hargaBeliTerakhir(int $idPakan, string $tgl): float
    {
        $beli = DB::table('stok_produk_perencanaan')
            ->where('id_pakan', $idPakan)->where('tgl', '<=', $tgl)
            ->where('pcs', '>', 0)->where('total_rp', '>', 0)->where('h_opname', 'T')
            ->orderByDesc('tgl')->orderByDesc('id_stok_telur')->first();
        if (! $beli) {
            $cutOff = $this->cutOff($idPakan, $tgl);

            return (float) ($cutOff->harga_sak ?? 0) / $this->pembagiHarga($idPakan);
        }
        $faktur = DB::table('faktur_pembelian as f')->join('faktur_pembelian_detail as d', 'd.faktur_pembelian_id', '=', 'f.id')
            ->where('f.no_faktur', $beli->no_nota)->where('f.jenis_faktur', 'pakan')->get(['d.pakan_id', 'd.qty', 'd.subtotal']);
        $baris = $faktur->where('pakan_id', $idPakan);
        $total = (float) $faktur->sum('subtotal');
        if ($total > 0 && $baris->sum('qty') > 0) {
            $rasio = 1 + ($this->biayaTambahanFaktur($beli->no_nota, $total) ?? 0) / $total;

            return (float) $baris->sum('subtotal') * $rasio / ((float) $baris->sum('qty') * self::GRAM_PER_ZAK);
        }

        return ((float) $beli->total_rp + (float) $beli->biaya_dll) / (float) $beli->pcs;
    }

    /**
     * Ongkir, admin, dan PPh faktur pakan = yang dijurnal ke Persediaan Pakan dikurangi harga barang.
     * Diambil dari jurnal agar nilai stok selalu sama dengan neraca. Null bila belum ada jurnal.
     */
    public function biayaTambahanFaktur(string $noFaktur, float $totalItem): ?float
    {
        $debit = DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('i.status', 'aktif')->where('a.kode_perkiraan', '110403')
            ->where('j.nomor_transaksi', $noFaktur)->where('j.tipe_transaksi', 'Faktur Pembelian Pakan')
            ->selectRaw('SUM(j.debit) - SUM(j.kredit) as nilai')->value('nilai');

        return $debit === null ? null : round((float) $debit - $totalItem, 2);
    }

    /** Ongkir baru masuk nilai stok setelah ada cut off, agar angka sebelum itu tidak berubah. */
    public function sudahCutOff(): bool
    {
        return $this->tanggalTutup() !== null;
    }

    /** Setelah cut off, stok pakan bertanggal lama tidak boleh berubah lagi. */
    public function pastikanTerbuka(string ...$tanggal): void
    {
        $tutup = $this->tanggalTutup();
        foreach ($tanggal as $tgl) {
            if ($tutup && date('Y-m-d', strtotime($tgl)) <= $tutup) {
                throw ValidationException::withMessages(['tanggal' => 'Stok pakan sampai '.date('d-m-Y', strtotime($tutup)).' sudah cut off dan tidak bisa diubah.']);
            }
        }
    }

    /** harga_sak pakan per sak (dibagi 50.000 gr); obat sudah per satuan stok. */
    private function pembagiHarga(int $idPakan): int
    {
        $kategori = DB::table('tb_produk_perencanaan')->where('id_produk', $idPakan)->value('kategori');

        return $kategori === 'pakan' ? self::GRAM_PER_ZAK : 1;
    }

    private function hargaLama(int $idPakan, string $tgl): float
    {
        $beli = DB::table('stok_produk_perencanaan')
            ->where('id_pakan', $idPakan)->where('pcs', '>', 0)->where('admin', '<>', 'import')->where('h_opname', 'T')
            ->whereBetween('tgl', ['2023-01-01', $tgl])
            ->selectRaw('SUM(pcs) as gr, SUM(total_rp) as rp')->first();

        return (float) $beli->gr > 0 ? (float) $beli->rp / (float) $beli->gr : 0;
    }

    private function tanggalTutup(): ?string
    {
        return $this->adaTabel() ? DB::table('cutoff_pakan')->max('tanggal') : null;
    }

    private function adaTabel(): bool
    {
        static $ada = null;

        return $ada ??= Schema::hasTable('cutoff_pakan');
    }
}
