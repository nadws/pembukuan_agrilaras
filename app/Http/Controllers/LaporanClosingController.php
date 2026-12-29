<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Closing penjualan telur harian untuk owner. Filter & komponen sama dengan Laporan Akhir Bulan.
 * Lokasi: alpa = BJM (lunas langsung), mtd = MTD (piutang, dilunasi di menu piutang telur).
 * Filter query mengikuti invoiceTelurQuery di LaporanAkhirBulanController agar angka sama dengan HPP.
 */
class LaporanClosingController extends Controller
{
    private const LOKASI = ['gabungan' => 'Gabungan', 'mtd' => 'MTD', 'alpa' => 'BJM'];

    /** Ceplok (id_produk 7) dijual per bungkus isi 10 pcs. */
    private const CEPLOK_ID = 7;
    private const PCS_PER_BUNGKUS = 10;

    /** Kode lokasi nota yang ikut dihitung untuk tab yang dipilih. */
    private function kodeLokasi(string $lokasi): array
    {
        return $lokasi === 'gabungan' ? ['alpa', 'mtd'] : [$lokasi];
    }

    public function index(Request $request): View
    {
        $data = $request->validate([
            'tgl1' => ['nullable', 'date_format:Y-m-d'],
            'tgl2' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tgl1'],
            'lokasi' => ['nullable', 'in:alpa,mtd,gabungan'],
        ]);

        $hari = now()->toDateString();
        $tgl1 = $data['tgl1'] ?? $hari;
        $tgl2 = $data['tgl2'] ?? $hari;
        $lokasi = $data['lokasi'] ?? 'gabungan';

        $bills = $this->bills($lokasi, $tgl1, $tgl2);
        $items = $this->items($lokasi, $tgl1, $tgl2);
        if ($lokasi === 'gabungan') {
            // Rincian rupiah per lokasi untuk setiap jenis, supaya BJM dan MTD terlihat terpisah.
            $perLokasi = collect(['alpa', 'mtd'])->mapWithKeys(fn ($l) => [$l => $this->items($l, $tgl1, $tgl2)->keyBy('id_produk_telur')]);
            $items->each(function ($row) use ($perLokasi) {
                $row->rp_alpa = (float) optional($perLokasi['alpa']->get($row->id_produk_telur))->rp;
                $row->rp_mtd = (float) optional($perLokasi['mtd']->get($row->id_produk_telur))->rp;
            });
        }
        $umum = $this->umumItems($lokasi, $tgl1, $tgl2);
        $ayam = $this->ayamItems($lokasi, $tgl1, $tgl2);
        $pelunasanAkun = $this->pelunasanPerAkun($lokasi, $tgl1, $tgl2);

        $totalRp = (float) $bills->sum('ttl_rp');
        $totalUmum = (float) $umum->sum('rp');
        $totalAyam = (float) $ayam->sum('rp');
        $rincian = $this->rincianSelisih($lokasi, $tgl1, $tgl2, $bills);
        $piutangTelur = (float) $bills->where('status', 'unpaid')->sum('ttl_rp');
        // Kanan (uang telur + dibayar tanggal lain + piutang) dikurangi kiri (telur). Umum & ayam sama di kedua sisi, jadi tidak ikut.
        $selisih = $rincian['pelunasan'] + $rincian['dibayar_lain'] + $piutangTelur - $totalRp;
        $selisihLama = (float) $rincian['lama']->sum('total');
        $selisihLebih = (float) $rincian['lebih']->sum('selisih');

        $ringkasan = [
            'total' => $totalRp,
            'jumlah_bill' => $bills->count(),
            'rata_per_bill' => $bills->count() > 0 ? $totalRp / $bills->count() : 0,
            'lunas' => (float) $bills->where('status', 'paid')->sum('ttl_rp'),
            'piutang_baru' => (float) $bills->where('status', 'unpaid')->sum('ttl_rp'),
            'pcs' => (float) $items->sum('pcs'),
            'kg' => (float) $items->sum('kg'),
            'pelunasan' => (float) $pelunasanAkun->sum('total'),
            'total_umum' => $totalUmum,
            'total_ayam' => $totalAyam,
            'total_semua' => $totalRp + $totalUmum + $totalAyam,
            'dibayar_lain' => $rincian['dibayar_lain'],
            'selisih' => $selisih,
            'selisih_lama' => $selisihLama,
            'selisih_lebih' => $selisihLebih,
            'selisih_sisa' => $selisih - $selisihLama - $selisihLebih,
            'total_bjm' => (float) $bills->where('lokasi', 'alpa')->sum('ttl_rp'),
            'total_mtd' => (float) $bills->where('lokasi', 'mtd')->sum('ttl_rp'),
        ];

        $umumAyamMasuk = $this->umumAyamMasukRows($lokasi, $tgl1, $tgl2);
        $ringkasan['belum_masuk_umum'] = $totalUmum - (float) $umumAyamMasuk->where('jenis', 'Penjualan Umum')->sum('total');
        $ringkasan['belum_masuk_ayam'] = $totalAyam - (float) $umumAyamMasuk->where('jenis', 'Penjualan Ayam')->sum('total');

        $tglLabel = $tgl1 === $tgl2
            ? Carbon::parse($tgl1)->translatedFormat('d F Y')
            : Carbon::parse($tgl1)->translatedFormat('d M Y') . ' s.d. ' . Carbon::parse($tgl2)->translatedFormat('d M Y');

        $matriks = $this->hargaMatriks($lokasi, $tgl1, $tgl2);

        return view('laporan.closing', [
            'title' => 'Laporan Closing',
            'tglLabel' => $tglLabel,
            'tgl1' => $tgl1,
            'tgl2' => $tgl2,
            'lokasi' => $lokasi,
            'lokasiOptions' => self::LOKASI,
            'ringkasan' => $ringkasan,
            'items' => $items,
            'umum' => $umum,
            'ayam' => $ayam,
            'bills' => $bills,
            'pelunasanAkun' => $pelunasanAkun,
            'matriks' => $matriks,
        ]);
    }

    /** Filter dasar: nota telur aktif (tidak void, bukan opname) di lokasi & rentang tanggal. */
    private function notaQuery(string $lokasi, string $tgl1, string $tgl2)
    {
        return DB::table('invoice_telur as i')
            ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
            ->where('i.void', 'T')->whereIn('i.lokasi', $this->kodeLokasi($lokasi))
            ->whereBetween('i.tgl', [$tgl1, $tgl2]);
    }

    private function bills(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        return $this->notaQuery($lokasi, $tgl1, $tgl2)
            ->groupBy('i.no_nota')
            ->orderByDesc('i.urutan')
            ->get([
                'i.no_nota',
                DB::raw('MAX(i.lokasi) as lokasi'),
                DB::raw('MAX(i.tgl) as tgl'),
                DB::raw('MAX(COALESCE(c.nm_customer, i.customer)) as customer'),
                DB::raw('MAX(i.tipe) as tipe'),
                DB::raw('MAX(i.status) as status'),
                DB::raw('MAX(i.cek) as cek'),
                DB::raw('SUM(i.total_rp) as ttl_rp'),
            ]);
    }

    /** Per jenis telur. Ceplok per pcs punya kg_jual 0, jadi rupiah kg hanya dari nota yang punya kg. */
    /**
     * Per jenis telur. Pcs dan kg dipisah: harga/kg hanya dari nota per kg, harga/pcs hanya dari nota per pcs.
     * Ceplok dijual per bungkus (10 pcs), kg-nya hanya estimasi, jadi tidak dihitung ke gram.
     */
    private function items(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        return $this->notaQuery($lokasi, $tgl1, $tgl2)
            ->join('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
            ->groupBy('p.id_produk_telur', 'p.nm_telur')
            ->orderBy('p.id_produk_telur')
            ->selectRaw("p.id_produk_telur, p.nm_telur,
                SUM(CASE WHEN i.tipe = 'pcs' THEN i.pcs ELSE 0 END) as pcs,
                SUM(CASE WHEN i.tipe = 'pcs' THEN i.total_rp ELSE 0 END) as rp_pcs,
                SUM(CASE WHEN i.tipe = 'kg' THEN i.kg_jual ELSE 0 END) as kg,
                SUM(CASE WHEN i.tipe = 'kg' THEN i.total_rp ELSE 0 END) as rp_kg,
                SUM(i.total_rp) as rp")
            ->get()
            ->map(function ($row) {
                $row->gram = (float) $row->kg * 1000;
                $row->harga_pcs = (float) $row->pcs > 0 ? (float) $row->rp_pcs / (float) $row->pcs : 0;
                $row->harga_kg = (float) $row->kg > 0 ? (float) $row->rp_kg / (float) $row->kg : 0;
                $row->bungkus = $row->id_produk_telur == self::CEPLOK_ID ? (float) $row->pcs / self::PCS_PER_BUNGKUS : 0;
                $row->harga_bungkus = $row->bungkus > 0 ? (float) $row->rp_pcs / $row->bungkus : 0;

                return $row;
            })
            ->filter(fn ($row) => (float) $row->rp != 0 || (float) $row->kg != 0 || (float) $row->pcs != 0)
            ->values();
    }

    /** Penjualan umum (penjualan_agl, mis. karung, pupuk) per produk. */
    private function umumItems(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        return DB::table('penjualan_agl as a')
            ->join('tb_produk as p', 'p.id_produk', '=', 'a.id_produk')
            ->where('a.void', 'T')->whereIn('a.lokasi', $this->kodeLokasi($lokasi))
            ->whereBetween('a.tgl', [$tgl1, $tgl2])
            ->groupBy('p.id_produk', 'p.nm_produk')
            ->orderByDesc(DB::raw('SUM(a.total_rp)'))
            ->get(['p.id_produk', 'p.nm_produk', DB::raw('SUM(a.qty) as qty'), DB::raw('SUM(a.total_rp) as rp')])
            ->map(fn ($r) => (object) [
                'id_produk' => $r->id_produk,
                'nama' => $r->nm_produk,
                'qty' => (float) $r->qty,
                'rp' => (float) $r->rp,
                'harga' => (float) $r->qty > 0 ? (float) $r->rp / (float) $r->qty : 0,
            ]);
    }

    /** Penjualan ayam (invoice_ayam) dalam rentang, satu baris. */
    private function ayamItems(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        $t = DB::table('invoice_ayam')->whereIn('lokasi', $this->kodeLokasi($lokasi))->whereBetween('tgl', [$tgl1, $tgl2])
            ->selectRaw('SUM(qty) as qty, SUM(qty * h_satuan) as rp')->first();

        return (float) $t->qty == 0 && (float) $t->rp == 0 ? collect() : collect([(object) [
            'nama' => 'Ayam',
            'qty' => (float) $t->qty,
            'rp' => (float) $t->rp,
            'harga' => (float) $t->qty > 0 ? (float) $t->rp / (float) $t->qty : 0,
        ]]);
    }

    /**
     * Uang masuk penjualan umum & ayam (jurnal Penjualan Umum / Penjualan Ayam, akun BANK).
     * Lokasi dari nama akun: Martadah = MTD, Banjarmasin = BJM.
     */
    private function umumAyamMasukRows(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        $kode = $this->kodeLokasi($lokasi);

        return DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as ij', 'ij.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->whereIn('j.tipe_transaksi', ['Penjualan Umum', 'Penjualan Ayam'])->where('a.tipe_akun', 'BANK')->where('ij.status', 'aktif')
            ->whereBetween('j.tanggal', [$tgl1, $tgl2])
            ->get(['j.nomor_transaksi as nota', 'j.tanggal as tgl', 'j.tipe_transaksi as jenis', 'a.kode_perkiraan', 'a.nama', DB::raw('(j.debit - j.kredit) as total')])
            ->map(function ($r) {
                $lokasi = str_contains($r->nama, 'Martadah') ? 'mtd' : (str_contains($r->nama, 'Banjarmasin') ? 'alpa' : '');

                return (object) ['nota' => $r->nota, 'tgl' => $r->tgl, 'jenis' => $r->jenis, 'kode_perkiraan' => $r->kode_perkiraan, 'nama' => $r->nama, 'total' => (float) $r->total, 'lokasi' => $lokasi];
            })
            ->filter(fn ($r) => in_array($r->lokasi, $kode, true))
            ->values();
    }

    /**
     * Semua uang masuk bank dalam rentang, per baris (nota, tanggal, akun, jumlah). Dipakai ringkasan & detail.
     * - pelunasan lewat menu piutang telur (bayar_telur -> jurnal PT)
     * - pelunasan lewat penerimaan (jurnal PL-TELUR, nota ada di deskripsi)
     * - uang diterima saat penjualan (jurnal Penjualan Telur)
     */
    private function uangMasukRows(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        $kode = $this->kodeLokasi($lokasi);
        // Nota lokasi ini sebagai EXISTS per baris, bukan daftar seluruh nota (lebih cepat).
        $notaLokasi = fn ($q, string $kolomNota) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('invoice_telur as i')
            ->whereColumn('i.no_nota', $kolomNota)->where('i.void', 'T')->whereIn('i.lokasi', $kode));

        // Dua langkah: pembayaran dalam rentang dulu (sedikit), baru jurnal-nya (hindari join tabel jurnal besar).
        $bayar = $notaLokasi(DB::table('bayar_telur as b')->whereBetween('b.tgl', [$tgl1, $tgl2]), 'b.no_nota')
            ->get(['b.no_nota', 'b.tgl', 'b.no_nota_piutang']);
        $jurnalBayar = DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as ij', 'ij.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('j.tipe_transaksi', 'Pelunasan Piutang Telur')->where('a.tipe_akun', 'BANK')->where('ij.status', 'aktif')
            ->whereIn('j.nomor_transaksi', $bayar->pluck('no_nota_piutang')->filter())
            ->get(['j.nomor_transaksi', 'a.kode_perkiraan', 'a.nama', DB::raw('(j.debit - j.kredit) as total')])
            ->groupBy('nomor_transaksi');
        $bayarTelur = $bayar->flatMap(fn ($b) => ($jurnalBayar[$b->no_nota_piutang] ?? collect())->map(fn ($j) => (object) [
            'nota' => $b->no_nota, 'tgl' => $b->tgl, 'kode_perkiraan' => $j->kode_perkiraan, 'nama' => $j->nama, 'total' => (float) $j->total, 'jenis' => 'Pelunasan piutang',
        ]))->values();

        $saatJual = $notaLokasi(DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as ij', 'ij.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('j.tipe_transaksi', 'Penjualan Telur')->where('a.tipe_akun', 'BANK')->where('ij.status', 'aktif')
            ->whereBetween('j.tanggal', [$tgl1, $tgl2]), 'j.nomor_transaksi')
            ->get(['j.nomor_transaksi as nota', 'j.tanggal as tgl', 'a.kode_perkiraan', 'a.nama', DB::raw('(j.debit - j.kredit) as total')])
            ->map(fn ($r) => (object) ['nota' => $r->nota, 'tgl' => $r->tgl, 'kode_perkiraan' => $r->kode_perkiraan, 'nama' => $r->nama, 'total' => (float) $r->total, 'jenis' => 'Uang diterima saat jual']);

        // Jalur PL-TELUR: baris bank punya nomor PL-TELUR-…, baris piutang (AREC) berisi "Pelunasan piutang <nota>".
        $plBank = DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as ij', 'ij.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('j.tipe_transaksi', 'Pelunasan Piutang Telur')->where('j.nomor_transaksi', 'like', 'PL-TELUR-%')
            ->where('a.tipe_akun', 'BANK')->where('ij.status', 'aktif')
            ->whereBetween('j.tanggal', [$tgl1, $tgl2])
            ->get(['j.nomor_transaksi', 'j.tanggal', 'a.kode_perkiraan', 'a.nama', DB::raw('(j.debit - j.kredit) as total')]);
        $notaPl = DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->whereIn('j.nomor_transaksi', $plBank->pluck('nomor_transaksi'))->where('a.tipe_akun', 'AREC')
            ->where('j.deskripsi', 'like', 'Pelunasan piutang %')
            ->get(['j.nomor_transaksi', 'j.deskripsi'])
            ->mapWithKeys(fn ($r) => [$r->nomor_transaksi => trim(substr($r->deskripsi, strlen('Pelunasan piutang ')))]);
        $notaPlLokasi = DB::table('invoice_telur')->where('void', 'T')->whereIn('lokasi', $kode)
            ->whereIn('no_nota', $notaPl->values())->distinct()->pluck('no_nota')->flip();
        $pl = $plBank->filter(fn ($r) => $notaPlLokasi->has($notaPl[$r->nomor_transaksi] ?? ''))
            ->map(fn ($r) => (object) ['nota' => $notaPl[$r->nomor_transaksi], 'tgl' => $r->tanggal, 'kode_perkiraan' => $r->kode_perkiraan, 'nama' => $r->nama, 'total' => (float) $r->total, 'jenis' => 'Pelunasan piutang (penerimaan)']);

        // Lokasi per nota hanya untuk nota yang muncul di hasil ini.
        $lokasiNota = DB::table('invoice_telur')->where('void', 'T')
            ->whereIn('no_nota', $bayarTelur->pluck('nota')->merge($saatJual->pluck('nota'))->merge($pl->pluck('nota'))->unique())
            ->distinct()->pluck('lokasi', 'no_nota');

        return $bayarTelur->concat($saatJual)->concat($pl)
            ->map(function ($r) use ($lokasiNota) {
                $r->lokasi = $lokasiNota[$r->nota] ?? '';

                return $r;
            })
            ->sortBy('tgl')->values();
    }

    /** Uang masuk per akun bank dalam rentang (ringkasan). */
    private function pelunasanPerAkun(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        return $this->uangMasukRows($lokasi, $tgl1, $tgl2)->concat($this->umumAyamMasukRows($lokasi, $tgl1, $tgl2))
            ->groupBy(fn ($r) => $r->kode_perkiraan . '|' . $r->nama)
            ->map(fn ($grup) => (object) [
                'kode_perkiraan' => $grup->first()->kode_perkiraan,
                'nama' => $grup->first()->nama,
                'total' => (float) $grup->sum('total'),
                'jumlah' => $grup->count(),
            ])
            ->filter(fn ($row) => round($row->total) != 0)
            ->sortBy('kode_perkiraan')
            ->values();
    }

    /**
     * Rincian selisih kanan-kiri dari data nota & pembayaran (bukan penyeimbang):
     * lama = bayaran nota bukan tanggal ini, lebih = nota dibayar lebih dari totalnya,
     * dibayar_lain = sisa nota hari ini yang lunas tapi dibayar tanggal lain.
     */
    private function rincianSelisih(string $lokasi, string $tgl1, string $tgl2, Collection $bills): array
    {
        $uang = $this->uangMasukRows($lokasi, $tgl1, $tgl2);
        $masuk = $uang->groupBy('nota')->map(fn ($g) => (float) $g->sum('total'));
        $noBills = $bills->pluck('no_nota')->all();

        $lama = $uang->reject(fn ($r) => in_array($r->nota, $noBills, true))->values();
        $lebih = collect();
        $dibayarLain = 0.0;
        foreach ($bills as $b) {
            $m = (float) ($masuk[$b->no_nota] ?? 0);
            $t = (float) $b->ttl_rp;
            if ($m > $t + 0.5) {
                $lebih->push((object) ['nota' => $b->no_nota, 'lokasi' => $b->lokasi, 'tgl' => $b->tgl, 'masuk' => $m, 'total' => $t, 'selisih' => $m - $t]);
            } elseif ($b->status === 'paid' && $m < $t - 0.5) {
                $dibayarLain += $t - $m;
            }
        }

        return ['lama' => $lama, 'lebih' => $lebih, 'dibayar_lain' => $dibayarLain, 'pelunasan' => (float) $uang->sum('total')];
    }

    /** Harga satuan per jenis & lokasi (matriks omset), termasuk kolom bungkus ceplok. Dipakai halaman omset dan closing. */
    private function hargaMatriks(string $lokasi, string $tgl1, string $tgl2, ?int $pelanggan = null): Collection
    {
        $harga = $this->notaQuery($lokasi, $tgl1, $tgl2)
            ->join('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
            ->when($pelanggan, fn ($q) => $q->where('i.id_customer', $pelanggan))
            ->groupBy('p.id_produk_telur', 'p.nm_telur', 'i.lokasi', 'i.tipe', 'i.rp_satuan')
            ->orderBy('p.nm_telur')->orderBy('i.tipe')->orderBy('i.lokasi')
            ->get(['p.id_produk_telur', 'p.nm_telur', 'i.lokasi', 'i.tipe', 'i.rp_satuan',
                DB::raw('COUNT(DISTINCT i.no_nota) as nota'), DB::raw('SUM(i.pcs) as pcs'),
                DB::raw('SUM(i.kg_jual) as kg'), DB::raw('SUM(i.total_rp) as rp')]);
        foreach ($harga as $r) {
            $r->lok = $r->lokasi;
        }
        // Ceplok dijual per pcs juga per bungkus (10 pcs): tambah kolom bungkus dari data pcs.
        $bungkus = $harga->filter(fn ($r) => $r->id_produk_telur == self::CEPLOK_ID && $r->tipe === 'pcs')->map(function ($r) {
            $b = clone $r;
            $b->tipe = 'bungkus';
            $b->rp_satuan = (float) $r->rp_satuan * self::PCS_PER_BUNGKUS;
            $b->pcs = (float) $r->pcs / self::PCS_PER_BUNGKUS;
            $b->kg = 0;

            return $b;
        });
        $harga = $harga->concat($bungkus)->values();
        // Harga beda di dalam produk+tipe (lintas nota/lokasi) ditandai supaya mudah dicek.
        $bedaHarga = $harga->groupBy(fn ($r) => $r->nm_telur . '|' . $r->tipe)
            ->filter(fn ($g) => $g->pluck('rp_satuan')->map(fn ($v) => round((float) $v))->unique()->count() > 1)
            ->keys()->flip();
        foreach ($harga as $r) {
            $r->beda = $bedaHarga->has($r->nm_telur . '|' . $r->tipe);
        }

        return $harga->groupBy(fn ($r) => $r->nm_telur . '|' . $r->tipe)->map(function ($g) {
            $qty = fn ($r) => $r->tipe === 'kg' ? (float) $r->kg : (float) $r->pcs;

            return (object) [
                'nama' => $g->first()->nm_telur,
                'tipe' => $g->first()->tipe,
                'lokasi' => ['alpa' => $g->where('lok', 'alpa')->values(), 'mtd' => $g->where('lok', 'mtd')->values()],
                // Baris Rp 0 (gratis/koreksi) tidak ikut rata-rata.
                'rata' => ($q = $g->where('rp_satuan', '>', 0)->sum($qty)) > 0 ? (float) $g->where('rp_satuan', '>', 0)->sum('rp') / $q : 0,
            ];
        })
        // Urut: jenis telur tetap, lalu satuan (pcs, bungkus, kg) berdampingan per jenis.
        ->sortBy(fn ($m) => sprintf('%02d%d', array_search($m->nama, ['Ceplok', 'Coklat', 'Coklat Muda', 'Pecah', 'Tipis'], true) === false ? 99 : array_search($m->nama, ['Ceplok', 'Coklat', 'Coklat Muda', 'Pecah', 'Tipis'], true), ['pcs' => 0, 'bungkus' => 1, 'kg' => 2][$m->tipe]))
        ->values();
    }

    /** Halaman omset: harga satuan per lokasi (cek harga aneh) dan kas/bank per hari. */
    public function omset(Request $request): View
    {
        $data = $request->validate([
            'tgl1' => ['nullable', 'date_format:Y-m-d'],
            'tgl2' => ['nullable', 'date_format:Y-m-d'],
            'lokasi' => ['nullable', 'in:gabungan,alpa,mtd'],
            'pelanggan' => ['nullable', 'integer'],
        ]);
        $hari = now()->toDateString();
        $tgl1 = $data['tgl1'] ?? $hari;
        $tgl2 = $data['tgl2'] ?? $hari;
        $lokasi = $data['lokasi'] ?? 'gabungan';

        $pelanggan = $data['pelanggan'] ?? null;
        $matriks = $this->hargaMatriks($lokasi, $tgl1, $tgl2, $pelanggan);

        $items = $this->items($lokasi, $tgl1, $tgl2);
        $umum = $this->umumItems($lokasi, $tgl1, $tgl2);
        $ayam = $this->ayamItems($lokasi, $tgl1, $tgl2);
        $bills = $this->bills($lokasi, $tgl1, $tgl2);
        $rincian = $this->rincianSelisih($lokasi, $tgl1, $tgl2, $bills);

        $tglLabel = $tgl1 === $tgl2
            ? Carbon::parse($tgl1)->translatedFormat('d F Y')
            : Carbon::parse($tgl1)->translatedFormat('d M Y') . ' s.d. ' . Carbon::parse($tgl2)->translatedFormat('d M Y');

        return view('laporan.closing_omset', [
            'title' => 'Omset',
            'tglLabel' => $tglLabel,
            'tgl1' => $tgl1,
            'tgl2' => $tgl2,
            'lokasi' => $lokasi,
            'lokasiOptions' => self::LOKASI,
            'pelanggan' => $pelanggan,
            'daftarPelanggan' => DB::table('invoice_telur as i')->join('customer as c', 'c.id_customer', '=', 'i.id_customer')
                ->where('i.void', 'T')->whereIn('i.lokasi', $this->kodeLokasi($lokasi))->whereBetween('i.tgl', [$tgl1, $tgl2])
                ->distinct()->orderBy('c.nm_customer')->get(['c.id_customer', 'c.nm_customer']),
            'matriks' => $matriks,
            'omset' => [
                'telur' => (float) $items->sum('rp'),
                'umum' => (float) $umum->sum('rp'),
                'ayam' => (float) $ayam->sum('rp'),
            ],
            // Akun kas telur & umum/ayam di satu tempat digabung per lokasi (BJM / MTD), tanpa jumlah baris.
            'kas' => $this->pelunasanPerAkun($lokasi, $tgl1, $tgl2)
                ->groupBy(fn ($k) => str_contains($k->nama, 'Banjarmasin') ? 'Kas BJM' : (str_contains($k->nama, 'Martadah') ? 'Kas MTD' : $k->nama))
                ->map(fn ($g) => (float) $g->sum('total')),
            'belumBayar' => $bills->where('status', 'unpaid')->groupBy('lokasi')->map(fn ($g) => (float) $g->sum('ttl_rp')),
            'dibayarLain' => $rincian['dibayar_lain'],
        ]);
    }

    /** Isi nota telur untuk modal di closing: produk dan riwayat bayar, tanpa script halaman lain. */
    public function notaTelur(Request $request): View
    {
        $data = $request->validate(['no_nota' => ['required', 'string', 'max:30']]);
        $items = DB::table('invoice_telur as i')
            ->leftJoin('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
            ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
            ->where('i.no_nota', $data['no_nota'])->where('i.void', 'T')
            ->orderBy('i.id_invoice_telur')
            ->get(['i.no_nota', 'i.tgl', 'i.lokasi', 'i.status', 'i.admin', 'i.pcs', 'i.kg_jual', 'i.rp_satuan', 'i.total_rp', 'p.nm_telur', DB::raw('COALESCE(c.nm_customer, i.customer) as nm_customer')]);
        abort_if($items->isEmpty(), 404);

        $bayar = DB::table('bayar_telur')->where('no_nota', $data['no_nota'])
            ->get(['tgl', 'no_nota_piutang', 'debit', 'kredit'])
            ->map(fn ($r) => (object) ['tgl' => $r->tgl, 'no' => $r->no_nota_piutang ?? '-', 'debit' => (float) $r->debit, 'kredit' => (float) $r->kredit]);
        // Pelunasan lewat penerimaan (PL-TELUR): nomor jurnal AREC berisi "Pelunasan piutang <nota>".
        $bayarPl = DB::table('jurnal_perkiraan as bank')
            ->join('akun_perkiraan as ab', 'ab.id_akun_perkiraan', '=', 'bank.id_akun_perkiraan')
            ->join('jurnal_perkiraan as arec', 'arec.nomor_transaksi', '=', 'bank.nomor_transaksi')
            ->join('akun_perkiraan as aa', 'aa.id_akun_perkiraan', '=', 'arec.id_akun_perkiraan')
            ->where('bank.tipe_transaksi', 'Pelunasan Piutang Telur')->where('ab.tipe_akun', 'BANK')
            ->where('aa.tipe_akun', 'AREC')->where('arec.deskripsi', 'Pelunasan piutang ' . $data['no_nota'])
            ->get(['bank.tanggal', 'bank.nomor_transaksi', 'bank.debit', 'bank.kredit'])
            ->map(fn ($r) => (object) ['tgl' => $r->tanggal, 'no' => $r->nomor_transaksi, 'debit' => (float) $r->debit, 'kredit' => (float) $r->kredit]);

        return view('laporan.closing_nota_telur', [
            'nota' => $items->first(),
            'items' => $items,
            'riwayat' => $bayar->concat($bayarPl)->sortBy('tgl')->values(),
        ]);
    }

    /** Isi nota ayam untuk modal di closing (tanpa layout, tanpa tombol edit/kembali). */
    public function notaAyam(Request $request): View
    {
        $data = $request->validate(['no_nota' => ['required', 'string', 'max:30']]);
        $items = DB::table('invoice_ayam as i')
            ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
            ->where('i.no_nota', $data['no_nota'])
            ->get(['i.no_nota', 'i.tgl', 'i.lokasi', 'i.status', 'i.admin', 'i.qty', 'i.h_satuan', DB::raw('COALESCE(c.nm_customer, i.customer) as nm_customer')]);
        abort_if($items->isEmpty(), 404);

        return view('laporan.closing_nota_ayam', ['nota' => $items->first(), 'items' => $items]);
    }

    /** Rincian nota di balik sebuah angka closing, untuk pertanggungjawaban. */
    public function detail(Request $request): View
    {
        $data = $request->validate([
            'jenis' => ['required', 'in:bills,item,akun,nota,umum,ayam,lunaslain,selisih,harga'],
            'produk' => ['nullable', 'string', 'max:100'],
            'satuan' => ['nullable', 'in:kg,pcs,bungkus'],
            'harga' => ['nullable', 'numeric'],
            'lok' => ['nullable', 'in:alpa,mtd'],
            'pelanggan' => ['nullable', 'integer'],
            'nota' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:paid,unpaid'],
            'id' => ['nullable', 'integer'],
            'kode' => ['nullable', 'string', 'max:30'],
            'customer' => ['nullable', 'string', 'max:200'],
            'lokasi' => ['required', 'in:alpa,mtd,gabungan'],
            'tgl1' => ['required', 'date_format:Y-m-d'],
            'tgl2' => ['required', 'date_format:Y-m-d', 'after_or_equal:tgl1'],
        ]);
        $lokasi = $data['lokasi'];
        $tgl1 = $data['tgl1'];
        $tgl2 = $data['tgl2'];
        $kolom = [];
        $kolom2 = [];
        $baris = collect();
        $baris2 = collect();
        // Nomor nota jadi link ke halaman nota aslinya (sama seperti HPP: BJM modal, MTD halaman terima).
        $linkTelur = fn (string $no, string $lok) => ['text' => $no, 'tipe' => 'telur', 'nota' => $no, 'lokasi' => $lok];
        $linkUmum = fn (string $no) => ['text' => $no, 'tipe' => 'umum', 'nota' => $no];
        $linkAyam = fn (string $no) => ['text' => $no, 'tipe' => 'ayam', 'nota' => $no];

        switch ($data['jenis']) {
            case 'bills':
                $judul = 'Daftar bill' . (($data['status'] ?? null) ? ' ' . ($data['status'] === 'paid' ? 'lunas' : 'piutang') : '');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Tipe', 'Status', 'Total Rp'];
                $baris = $this->bills($lokasi, $tgl1, $tgl2)
                    ->when(isset($data['status']), fn ($c) => $c->where('status', $data['status']))
                    ->map(fn ($b) => [$linkTelur($b->no_nota, $b->lokasi), $b->lokasi === 'alpa' ? 'BJM' : 'MTD', $b->tgl, $b->customer, $b->tipe, $b->status === 'paid' ? 'Lunas' : 'Piutang', (float) $b->ttl_rp]);
                break;

            case 'item':
                $produk = DB::table('telur_produk')->where('id_produk_telur', $data['id'])->value('nm_telur');
                $judul = 'Nota jenis ' . ($produk ?? '-');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Tipe', 'Pcs', 'Kg jual', 'Harga satuan', 'Total Rp'];
                $baris = $this->notaQuery($lokasi, $tgl1, $tgl2)
                    ->where('i.id_produk', $data['id'])
                    ->orderBy('i.tgl')->orderBy('i.no_nota')
                    ->get(['i.no_nota', 'i.lokasi', 'i.tgl', DB::raw('COALESCE(c.nm_customer, i.customer) as customer'), 'i.tipe', 'i.pcs', 'i.kg_jual', 'i.rp_satuan', 'i.total_rp'])
                    ->map(fn ($r) => [$linkTelur($r->no_nota, $r->lokasi), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->customer, $r->tipe, (float) $r->pcs, (float) $r->kg_jual, (float) $r->rp_satuan, (float) $r->total_rp]);
                break;

            case 'akun':
                $judul = 'Uang masuk ' . ($data['kode'] ?? '-');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Keterangan', 'Total Rp'];
                $baris = $this->uangMasukRows($lokasi, $tgl1, $tgl2)
                    ->where('kode_perkiraan', $data['kode'])
                    ->map(fn ($r) => [$linkTelur($r->nota, $r->lokasi), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->jenis, $r->total]);
                break;

            case 'harga':
                $satuan = $data['satuan'] ?? 'kg';
                $lokHarga = $data['lok'] ?? '';
                $pelangganDetail = $data['pelanggan'] ?? null;
                $judul = ($data['produk'] ?? '-') . ' ' . ['kg' => 'per kg', 'pcs' => 'per pcs', 'bungkus' => 'per bungkus (10 pcs)'][$satuan] . ' Rp ' . number_format($data['harga'] ?? 0, 0, ',', '.') . ' · ' . ['alpa' => 'BJM', 'mtd' => 'MTD'][$lokHarga];
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Tipe', 'Pcs', 'Kg jual', 'Harga satuan', 'Total Rp'];
                // Bungkus = pcs dengan harga per pcs (harga bungkus dibagi 10).
                $tipeDb = $satuan === 'bungkus' ? 'pcs' : $satuan;
                $hargaDb = $satuan === 'bungkus' ? (float) ($data['harga'] ?? 0) / self::PCS_PER_BUNGKUS : (float) ($data['harga'] ?? 0);
                $baris = DB::table('invoice_telur as i')
                    ->join('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
                    ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                    ->where('i.void', 'T')->where('p.nm_telur', $data['produk'] ?? '')->where('i.tipe', $tipeDb)
                    ->where('i.rp_satuan', $hargaDb)->where('i.lokasi', $lokHarga)
                    ->when($pelangganDetail, fn ($q) => $q->where('i.id_customer', $pelangganDetail))
                    ->whereBetween('i.tgl', [$tgl1, $tgl2])
                    ->orderBy('i.tgl')->orderBy('i.no_nota')
                    ->get(['i.no_nota', 'i.lokasi', 'i.tgl', 'i.tipe', 'i.pcs', 'i.kg_jual', 'i.rp_satuan', 'i.total_rp', DB::raw('COALESCE(c.nm_customer, i.customer) as customer')])
                    ->map(fn ($r) => [$linkTelur($r->no_nota, $r->lokasi), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->customer, $r->tipe, (float) $r->pcs, (float) $r->kg_jual, (float) $r->rp_satuan, (float) $r->total_rp]);
                break;

            case 'nota':
                $judul = 'Rincian nota ' . ($data['nota'] ?? '-');
                $kolom = ['Jenis telur', 'Tipe', 'Pcs', 'Kg jual', 'Harga satuan', 'Total Rp'];
                $baris = DB::table('invoice_telur as i')
                    ->leftJoin('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
                    ->where('i.void', 'T')->where('i.no_nota', $data['nota'])
                    ->orderBy('i.id_invoice_telur')
                    ->get(['p.nm_telur', 'i.tipe', 'i.pcs', 'i.kg_jual', 'i.rp_satuan', 'i.total_rp'])
                    ->map(fn ($r) => [$r->nm_telur, $r->tipe, (float) $r->pcs, (float) $r->kg_jual, (float) $r->rp_satuan, (float) $r->total_rp]);
                $kolom2 = ['Tanggal bayar', 'No transaksi', 'Debit Rp', 'Kredit Rp'];
                $bayarMenu = DB::table('bayar_telur')->where('no_nota', $data['nota'])
                    ->get(['tgl', 'no_nota_piutang', 'debit', 'kredit'])
                    ->map(fn ($r) => [$r->tgl, $r->no_nota_piutang ?? '-', (float) $r->debit, (float) $r->kredit]);
                // Pelunasan lewat penerimaan (PL-TELUR): nomor jurnal AREC-nya berisi "Pelunasan piutang <nota>".
                $bayarPl = DB::table('jurnal_perkiraan as bank')
                    ->join('akun_perkiraan as ab', 'ab.id_akun_perkiraan', '=', 'bank.id_akun_perkiraan')
                    ->join('jurnal_perkiraan as arec', 'arec.nomor_transaksi', '=', 'bank.nomor_transaksi')
                    ->join('akun_perkiraan as aa', 'aa.id_akun_perkiraan', '=', 'arec.id_akun_perkiraan')
                    ->where('bank.tipe_transaksi', 'Pelunasan Piutang Telur')->where('ab.tipe_akun', 'BANK')
                    ->where('aa.tipe_akun', 'AREC')->where('arec.deskripsi', 'Pelunasan piutang ' . $data['nota'])
                    ->get(['bank.tanggal', 'bank.nomor_transaksi', 'bank.debit', 'bank.kredit'])
                    ->map(fn ($r) => [$r->tanggal, $r->nomor_transaksi, (float) $r->debit, (float) $r->kredit]);
                $baris2 = $bayarMenu->concat($bayarPl)->sortBy(fn ($r) => $r[0])->values();
                break;

            case 'umum':
                $judul = 'Penjualan umum ' . (DB::table('tb_produk')->where('id_produk', $data['id'] ?? 0)->value('nm_produk') ?? '-');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Qty', 'Harga satuan', 'Total Rp'];
                $baris = DB::table('penjualan_agl as a')
                    ->leftJoin('customer as c', 'c.id_customer', '=', 'a.id_customer')
                    ->where('a.void', 'T')->whereIn('a.lokasi', $this->kodeLokasi($lokasi))
                    ->whereBetween('a.tgl', [$tgl1, $tgl2])->where('a.id_produk', $data['id'] ?? 0)
                    ->orderBy('a.tgl')->orderBy('a.urutan')
                    ->get(['a.urutan', 'a.lokasi', 'a.tgl', DB::raw("COALESCE(c.nm_customer, '-') as customer"), 'a.qty', 'a.rp_satuan', 'a.total_rp'])
                    ->map(fn ($r) => [$linkUmum($r->urutan), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->customer, (float) $r->qty, (float) $r->rp_satuan, (float) $r->total_rp]);
                break;

            case 'selisih':
                $rincian = $this->rincianSelisih($lokasi, $tgl1, $tgl2, $this->bills($lokasi, $tgl1, $tgl2));
                $judul = 'Rincian selisih kanan & kiri';
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Keterangan', 'Jumlah Rp'];
                $baris = $rincian['lama']->map(fn ($r) => [$linkTelur($r->nota, $r->lokasi), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, 'Bayar nota lama (bukan nota hari ini)', (float) $r->total])
                    ->concat($rincian['lebih']->map(fn ($r) => [$linkTelur($r->nota, $r->lokasi), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, 'Kelebihan bayar: dibayar Rp ' . number_format($r->masuk, 0, ',', '.') . ', total nota Rp ' . number_format($r->total, 0, ',', '.'), (float) $r->selisih]))
                    ->values();
                break;

            case 'lunaslain':
                $judul = 'Penjualan lunas, bayar tanggal lain';
                $kolom = ['No nota', 'Lokasi', 'Tanggal nota', 'Customer', 'Masuk hari ini Rp', 'Total nota Rp'];
                $masuk = $this->uangMasukRows($lokasi, $tgl1, $tgl2)->groupBy('nota')->map(fn ($g) => (float) $g->sum('total'));
                $baris = $this->bills($lokasi, $tgl1, $tgl2)->where('status', 'paid')
                    ->map(fn ($b) => [$linkTelur($b->no_nota, $b->lokasi), $b->lokasi === 'alpa' ? 'BJM' : 'MTD', $b->tgl, $b->customer, (float) ($masuk[$b->no_nota] ?? 0), (float) $b->ttl_rp])
                    ->filter(fn ($r) => round($r[4]) < round($r[5]))
                    ->values();
                break;

            case 'ayam':
                $judul = 'Penjualan ayam';
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Qty', 'Harga satuan', 'Total Rp'];
                $baris = DB::table('invoice_ayam as i')
                    ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                    ->whereIn('i.lokasi', $this->kodeLokasi($lokasi))->whereBetween('i.tgl', [$tgl1, $tgl2])
                    ->orderBy('i.tgl')->orderBy('i.no_nota')
                    ->get(['i.no_nota', 'i.lokasi', 'i.tgl', DB::raw('COALESCE(c.nm_customer, i.customer) as customer'), 'i.qty', 'i.h_satuan'])
                    ->map(fn ($r) => [$linkAyam($r->no_nota), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->customer, (float) $r->qty, (float) $r->h_satuan, (float) $r->qty * (float) $r->h_satuan]);
                break;
        }

        return view('laporan.closing_detail', [
            'title' => 'Detail Closing',
            'judul' => $judul,
            'kolom' => $kolom,
            'baris' => $baris,
            'kolom2' => $kolom2,
            'baris2' => $baris2,
            'lokasi' => $lokasi,
            'tgl1' => $tgl1,
            'tgl2' => $tgl2,
            'kembali' => route('laporan.closing', ['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2]),
        ]);
    }
}
