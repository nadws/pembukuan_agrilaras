<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cut off stok pakan dan vitamin/obat per tanggal.
 * Saldo fisik jadi saldo awal; selisih ke neraca dijurnal sehari setelah tanggal cut off.
 */
class CutOffPakanService
{
    public const KATEGORI = ['pakan', 'obat_pakan', 'obat_air', 'obat_ayam', 'vitamin'];
    public const AKUN = ['pakan' => '110403', 'obat' => '110404'];
    public const TIPE = 'Cut Off Persediaan Pakan';

    public function __construct(private HargaPakanService $harga, private KartuStokPakanService $kartu)
    {
    }

    /**
     * $fisik = [id_produk => ['qty' => float, 'harga' => float]]. qty pakan dalam gr, harga pakan per sak;
     * obat qty dalam satuan stok dan harga per satuan. Produk yang tidak ada di $fisik dianggap habis (0).
     */
    public function hitung(string $tgl, array $fisik): object
    {
        $produk = DB::table('tb_produk_perencanaan')->whereIn('kategori', self::KATEGORI)
            ->orderBy('nm_produk')->get(['id_produk', 'nm_produk', 'kategori']);

        $baris = [];
        $nilaiFisik = ['pakan' => 0.0, 'obat' => 0.0];
        foreach ($produk as $p) {
            $grup = $this->grup($p->kategori);
            $saldo = $this->harga->saldo($p->id_produk, $tgl);
            $isi = $fisik[$p->id_produk] ?? ['qty' => 0, 'harga' => 0];
            $qty = round((float) $isi['qty'], 4);
            $harga = round((float) $isi['harga'], 2);
            $nilai = round($qty * $harga / $this->pembagi($grup), 2);
            $nilaiFisik[$grup] += $nilai;
            $baris[] = (object) [
                'id_produk' => $p->id_produk, 'nm_produk' => $p->nm_produk, 'grup' => $grup,
                'sistem_qty' => $saldo->gr, 'sistem_rp' => $saldo->rp,
                'fisik_qty' => $qty, 'harga' => $harga, 'nilai' => $nilai,
            ];
        }

        $hasil = ['baris' => $baris, 'neraca' => [], 'belum' => [], 'nilai' => $nilaiFisik, 'koreksi' => []];
        foreach (self::AKUN as $grup => $akun) {
            $hasil['neraca'][$grup] = $this->neraca($akun, $tgl);
            $hasil['belum'][$grup] = $grup === 'pakan' ? $this->belumPakan($tgl) : $this->belumObat($tgl);
            // Koreksi = neraca - belum datang - fisik. Di jurnal: positif = persediaan berkurang.
            $hasil['koreksi'][$grup] = round($hasil['neraca'][$grup] - $hasil['belum'][$grup] - $nilaiFisik[$grup], 2);
        }

        return (object) $hasil;
    }

    /** Simpan cut off dan jurnal koreksinya (bertanggal sehari sesudah tanggal cut off). */
    public function simpan(string $tgl, array $fisik, array $akunLawan, string $admin): void
    {
        $this->pastikanTanggal($tgl);
        $tanpaHarga = collect($fisik)->filter(fn ($isi) => (float) $isi['qty'] > 0 && (float) $isi['harga'] <= 0)->keys();
        if ($tanpaHarga->isNotEmpty()) {
            $nama = DB::table('tb_produk_perencanaan')->whereIn('id_produk', $tanpaHarga)->pluck('nm_produk')->implode(', ');
            throw ValidationException::withMessages(['harga' => 'Harga belum diisi untuk: '.$nama.'.']);
        }
        $hitung = $this->hitung($tgl, $fisik);

        DB::transaction(function () use ($tgl, $fisik, $hitung, $akunLawan, $admin) {
            $now = now();
            $rows = [];
            foreach ($hitung->baris as $b) {
                $rows[] = ['tanggal' => $tgl, 'id_produk' => $b->id_produk, 'sistem_qty' => $b->sistem_qty, 'sistem_rp' => $b->sistem_rp, 'qty_gr' => $b->fisik_qty,
                    'harga_sak' => $b->harga, 'nilai' => $b->nilai, 'admin' => $admin, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('cutoff_pakan')->insert($rows);

            foreach (self::AKUN as $grup => $kode) {
                $koreksi = $hitung->koreksi[$grup];
                if (abs($koreksi) < 0.01) {
                    continue;
                }
                $lawan = $akunLawan[$grup] ?? null;
                if (! $lawan) {
                    throw ValidationException::withMessages(['akun' => 'Akun lawan untuk '.$kode.' belum dipilih.']);
                }
                $this->jurnal($tgl, $grup, $kode, $koreksi, (int) $lawan);
            }
            $this->revaluasi($tgl, true);
        });
    }

    /** Ringkasan yang tersimpan untuk ditampilkan dan dijelaskan ke owner. */
    public function ringkasan(string $tgl): ?array
    {
        $baris = DB::table('cutoff_pakan')->where('tanggal', $tgl)->get(['id_produk', 'nilai', 'admin', 'created_at']);
        if ($baris->isEmpty()) {
            return null;
        }
        $grupProduk = DB::table('tb_produk_perencanaan')->whereIn('id_produk', $baris->pluck('id_produk'))->pluck('kategori', 'id_produk');
        $jurnal = DB::table('jurnal_perkiraan as j')->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('j.nomor_transaksi', $this->nomor($tgl))->where('j.tipe_transaksi', self::TIPE)
            ->get(['j.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama', 'j.debit', 'j.kredit', 'j.tanggal']);

        $akun = [];
        foreach (self::AKUN as $grup => $kode) {
            $nilai = round((float) $baris->filter(fn ($b) => $this->grup($grupProduk[$b->id_produk] ?? 'pakan') === $grup)->sum('nilai'), 2);
            $neraca = $this->neraca($kode, $tgl);
            $belum = $grup === 'pakan' ? $this->belumPakan($tgl) : $this->belumObat($tgl);
            $lawan = $jurnal->where('kode_perkiraan', '!=', $kode)->first();
            $akun[$grup] = [
                'kode' => $kode, 'neraca' => $neraca, 'belum' => $belum, 'nilai' => $nilai,
                'koreksi' => round($neraca - $belum - $nilai, 2),
                'lawan' => $lawan ? $lawan->kode_perkiraan.' '.$lawan->nama : null,
            ];
        }

        return ['tanggal' => $tgl, 'admin' => $baris->first()->admin, 'disimpan' => $baris->first()->created_at,
            'jurnal' => $this->nomor($tgl), 'tanggal_jurnal' => Carbon::parse($tgl)->addDay()->toDateString(), 'akun' => $akun];
    }

    /** Hapus cut off terakhir dan jurnalnya, selama belum ada cut off lain sesudahnya. */
    public function batal(string $tgl): void
    {
        $terakhir = DB::table('cutoff_pakan')->max('tanggal');
        if ($terakhir !== $tgl) {
            throw ValidationException::withMessages(['tanggal' => 'Hanya cut off terakhir yang bisa dibatalkan.']);
        }
        DB::transaction(function () use ($tgl) {
            DB::table('cutoff_pakan')->where('tanggal', $tgl)->delete();
            $nomor = $this->nomor($tgl);
            $batch = DB::table('jurnal_perkiraan')->where('nomor_transaksi', $nomor)->where('tipe_transaksi', self::TIPE)->pluck('id_impor_jurnal_perkiraan')->unique();
            DB::table('jurnal_perkiraan')->where('nomor_transaksi', $nomor)->where('tipe_transaksi', self::TIPE)->delete();
            DB::table('impor_jurnal_perkiraan')->whereIn('id_impor_jurnal_perkiraan', $batch)
                ->whereNotIn('id_impor_jurnal_perkiraan', DB::table('jurnal_perkiraan')->select('id_impor_jurnal_perkiraan'))->delete();
            $this->pulihkanNilaiAwal($tgl);
        });
    }

    /**
     * Nilai ulang pemakaian dan penerimaan pakan/obat sesudah $tgl, urut tanggal lalu id.
     * Pemakaian dihitung dengan rumus yang sama seperti simpan perencanaan; penerimaan FP
     * ikut ongkir sesuai jurnal bila sudah ada cut off. Jurnal pemakaian harian ditulis ulang.
     */
    public function revaluasi(string $tgl, bool $cadangkan = false): array
    {
        $harga = app(HargaPakanService::class);

        // Penerimaan dulu, karena harga pemakaian bergantung pada nilainya.
        $ongkir = $harga->sudahCutOff();
        $terima = DB::table('stok_produk_perencanaan as s')
            ->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->where('s.tgl', '>', $tgl)->where('s.pcs', '>', 0)->where('s.no_nota', 'like', 'FP-%')
            ->where('p.kategori', 'pakan')
            ->get(['s.id_stok_telur', 's.id_pakan', 's.no_nota', 's.pcs']);
        foreach ($terima as $r) {
            $faktur = DB::table('faktur_pembelian as f')->join('faktur_pembelian_detail as d', 'd.faktur_pembelian_id', '=', 'f.id')
                ->where('f.no_faktur', $r->no_nota)->where('f.jenis_faktur', 'pakan')
                ->get(['d.pakan_id', 'd.qty', 'd.subtotal']);
            $baris = $faktur->where('pakan_id', $r->id_pakan);
            $totalItem = (float) $faktur->sum('subtotal');
            $qty = (float) $baris->sum('qty');
            if ($qty <= 0 || $totalItem <= 0) {
                continue;
            }
            $rasio = $ongkir ? 1 + ($harga->biayaTambahanFaktur($r->no_nota, $totalItem) ?? 0) / $totalItem : 1;
            $nilai = round((float) $r->pcs * (float) $baris->sum('subtotal') * $rasio / ($qty * HargaPakanService::GRAM_PER_ZAK), 2);
            $this->ubahNilai($tgl, $r->id_stok_telur, $nilai, $cadangkan);
        }

        // Opname (tanpa kandang) punya jurnal sendiri, jadi tidak ikut dinilai ulang.
        $pemakaian = DB::table('stok_produk_perencanaan as s')
            ->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->where('s.tgl', '>', $tgl)->where('s.pcs', 0)->where('s.pcs_kredit', '>', 0)
            ->where('s.id_kandang', '>', 0)->whereIn('p.kategori', self::KATEGORI)
            ->orderBy('s.tgl')->orderBy('s.id_stok_telur')
            ->get(['s.id_stok_telur', 's.id_pakan', 's.tgl', 's.id_kandang', 's.pcs_kredit']);
        foreach ($pemakaian->groupBy(fn ($r) => $r->tgl.'|'.$r->id_pakan) as $sehari) {
            // Satu harga per produk per hari: pemakaian hari itu belum dinilai, jadi tidak ikut saldo.
            $kecuali = $sehari->pluck('id_stok_telur')->all();
            foreach ($sehari as $r) {
                $nilai = $harga->nilaiPakai((int) $r->id_pakan, $r->tgl, (float) $r->pcs_kredit, $kecuali);
                $this->ubahNilai($tgl, $r->id_stok_telur, $nilai, $cadangkan);
            }
        }
        $hari = $pemakaian->unique(fn ($r) => $r->tgl.'|'.$r->id_kandang);
        foreach ($hari as $r) {
            app(LaporanPerencanaanService::class)->syncJurnal($r->tgl, (int) $r->id_kandang);
        }

        return ['pemakaian' => $pemakaian->count(), 'penerimaan' => $terima->count(), 'hari' => $hari->count()];
    }

    /** Ubah nilai baris stok; nilai lama disimpan sekali per cut off sebelum diubah. */
    private function ubahNilai(string $tgl, int $idStok, float $nilai, bool $cadangkan): void
    {
        if ($cadangkan) {
            $lama = DB::table('stok_produk_perencanaan')->where('id_stok_telur', $idStok)->value('total_rp');
            DB::table('cutoff_pakan_nilai_awal')->insertOrIgnore(['tanggal' => $tgl, 'id_stok_telur' => $idStok, 'total_rp' => $lama]);
        }
        DB::table('stok_produk_perencanaan')->where('id_stok_telur', $idStok)->update(['total_rp' => $nilai]);
    }

    /** Kembalikan nilai baris stok dari cadangan, lalu tulis ulang jurnal pemakaian harian yang terpengaruh. */
    private function pulihkanNilaiAwal(string $tgl): void
    {
        $cadangan = DB::table('cutoff_pakan_nilai_awal as c')->join('stok_produk_perencanaan as s', 's.id_stok_telur', '=', 'c.id_stok_telur')
            ->where('c.tanggal', $tgl)->get(['c.id_stok_telur', 'c.total_rp', 's.tgl', 's.id_kandang', 's.pcs_kredit']);
        $hari = [];
        foreach ($cadangan as $r) {
            DB::table('stok_produk_perencanaan')->where('id_stok_telur', $r->id_stok_telur)->update(['total_rp' => $r->total_rp]);
            if ((int) $r->id_kandang > 0 && (float) $r->pcs_kredit > 0) {
                $hari[$r->tgl.'|'.$r->id_kandang] = [$r->tgl, (int) $r->id_kandang];
            }
        }
        DB::table('cutoff_pakan_nilai_awal')->where('tanggal', $tgl)->delete();
        foreach ($hari as [$tglHari, $kandang]) {
            app(LaporanPerencanaanService::class)->syncJurnal($tglHari, $kandang);
        }
    }

    private function jurnal(string $tgl, string $grup, string $kode, float $koreksi, int $lawan): void
    {
        $persediaan = DB::table('akun_perkiraan')->where('kode_perkiraan', $kode)->where('aktif', 1)->first();
        $akunLawan = DB::table('akun_perkiraan')->where('id_akun_perkiraan', $lawan)->where('aktif', 1)->first();
        if (! $persediaan || ! $akunLawan) {
            throw ValidationException::withMessages(['akun' => 'Akun persediaan atau akun lawan tidak aktif.']);
        }
        $tanggalJurnal = Carbon::parse($tgl)->addDay()->toDateString();
        $nilai = abs($koreksi);
        $kurangi = $koreksi > 0; // persediaan berkurang = kredit persediaan, debit lawan
        $nomor = $this->nomor($tgl);
        $deskripsi = 'Cut off persediaan '.$grup.' per '.$tgl;
        $batch = DB::table('impor_jurnal_perkiraan')->insertGetId(['nama_file' => self::TIPE.' '.$nomor,
            'hash_file' => hash('sha256', self::TIPE.'|'.$nomor.'|'.Str::uuid()), 'periode_awal' => $tanggalJurnal,
            'periode_akhir' => $tanggalJurnal, 'jumlah_transaksi' => 1, 'jumlah_detail' => 2, 'total_debit' => $nilai,
            'total_kredit' => $nilai, 'status' => 'aktif', 'diimpor_oleh' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        $baris = [
            ['id_akun_perkiraan' => $kurangi ? $akunLawan->id_akun_perkiraan : $persediaan->id_akun_perkiraan, 'debit' => $nilai, 'kredit' => 0, 'urutan_detail' => 1],
            ['id_akun_perkiraan' => $kurangi ? $persediaan->id_akun_perkiraan : $akunLawan->id_akun_perkiraan, 'debit' => 0, 'kredit' => $nilai, 'urutan_detail' => 2],
        ];
        foreach ($baris as $b) {
            DB::table('jurnal_perkiraan')->insert($b + ['id_impor_jurnal_perkiraan' => $batch, 'tanggal' => $tanggalJurnal,
                'nomor_transaksi' => $nomor, 'tipe_transaksi' => self::TIPE, 'deskripsi' => $deskripsi, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function pastikanTanggal(string $tgl): void
    {
        if (Carbon::parse($tgl)->gt(Carbon::today())) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal cut off tidak boleh sesudah hari ini.']);
        }
        if (DB::table('cutoff_pakan')->where('tanggal', '>=', $tgl)->exists()) {
            throw ValidationException::withMessages(['tanggal' => 'Sudah ada cut off di tanggal itu atau sesudahnya.']);
        }
    }

    private function nomor(string $tgl): string
    {
        return 'CUT-'.Carbon::parse($tgl)->format('Ymd');
    }

    private function grup(string $kategori): string
    {
        return $kategori === 'pakan' ? 'pakan' : 'obat';
    }

    private function pembagi(string $grup): int
    {
        return $grup === 'pakan' ? HargaPakanService::GRAM_PER_ZAK : 1;
    }

    private function neraca(string $kode, string $tgl): float
    {
        return round((float) DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('a.kode_perkiraan', $kode)->where('i.status', 'aktif')->where('j.tanggal', '<=', $tgl)
            ->sum(DB::raw('j.debit - j.kredit')), 2);
    }

    /** Faktur pakan yang belum diterima gudang, nilainya ikut ongkir sesuai jurnal. */
    private function belumPakan(string $tgl): float
    {
        return round((float) $this->kartu->belumDatang(null, $tgl)->sum('sisa_rp'), 2);
    }

    /** Faktur vitamin/obat yang belum diterima gudang, dinilai dari harga baris faktur. */
    private function belumObat(string $tgl): float
    {
        $baris = DB::table('faktur_pembelian as f')
            ->join('faktur_pembelian_detail as d', 'd.faktur_pembelian_id', '=', 'f.id')
            ->where('f.jenis_faktur', 'vitamin')->where('f.tanggal_faktur', '<=', $tgl)
            ->groupBy('f.no_faktur', 'd.pakan_id')
            ->get(['f.no_faktur', 'd.pakan_id', DB::raw('SUM(d.qty) as pesan'), DB::raw('SUM(d.subtotal) as rp')]);

        $total = 0.0;
        foreach ($baris as $b) {
            $terima = (float) DB::table('stok_produk_perencanaan')->where('no_nota', $b->no_faktur)
                ->where('id_pakan', $b->pakan_id)->where('tgl', '<=', $tgl)->sum('pcs');
            $sisa = max(0, (float) $b->pesan - $terima);
            if ((float) $b->pesan > 0) {
                $total += $sisa * (float) $b->rp / (float) $b->pesan;
            }
        }

        return round($total, 2);
    }
}
