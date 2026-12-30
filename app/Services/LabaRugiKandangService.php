<?php

namespace App\Services;

use App\Models\LaporanLayerModel;
use Illuminate\Support\Facades\DB;

/**
 * Kalkulator laporan laba rugi per kandang.
 *
 * Dipakai oleh halaman Laporan > Laba rugi kandang dan panel laba rugi
 * pada dashboard, sehingga keduanya selalu menghasilkan angka yang sama.
 */
class LabaRugiKandangService
{
    /**
     * @param  string|null  $tgl1  tanggal awal periode (Y-m-d)
     * @param  string|null  $tgl2  tanggal akhir periode (Y-m-d)
     * @return array<string, mixed> data view laporan laba rugi kandang
     */
    public function hitung($tgl1 = null, $tgl2 = null): array
    {
        $tgl1 = $tgl1 ?: '2020-01-01';
        $tgl2 = $tgl2 ?: date('Y-m-t');

        /*
         * Tampilkan hanya kandang yang memiliki pemakaian produk pada
         * periode laporan. Kandang baru tanpa data periode tidak perlu
         * menjadi kolom kosong di laporan laba rugi.
         */
        $kandang = DB::table('kandang as k')
            ->whereExists(function ($query) use ($tgl1, $tgl2) {
                $query->select(DB::raw(1))
                    ->from('stok_produk_perencanaan as spp')
                    ->whereColumn('spp.id_kandang', 'k.id_kandang')
                    ->whereBetween('spp.tgl', [$tgl1, $tgl2]);
            })
            ->select('k.*')
            ->orderBy('k.nm_kandang', 'ASC')
            ->get();

        $totalTelur = DB::table('stok_telur')
            ->select(
                'id_kandang',
                DB::raw('COUNT(id_stok_telur) as count_bagi'),
                DB::raw('SUM(pcs) as kuml_pcs'),
                DB::raw('SUM(kg) as kuml_kg')
            )
            ->where('pcs', '!=', 0)
            ->whereBetween('tgl', [$tgl1, $tgl2])
            ->groupBy('id_kandang')
            ->get()
            ->keyBy('id_kandang');

        $populasi = DB::table('populasi as a')

            ->select(
                'a.id_kandang',
                DB::raw('SUM(a.mati) as mati'),
                DB::raw('SUM(a.jual) as jual'),
                DB::raw('SUM(a.afkir) as afkir')
            )
            ->whereBetween('a.tgl', [$tgl1, $tgl2])
            ->groupBy('a.id_kandang')
            ->get()
            ->keyBy('id_kandang');
        $populasiKumulatif = DB::table('populasi')
            ->whereDate('tgl', '<=', $tgl2)
            ->whereIn('id_kandang', $kandang->pluck('id_kandang'))
            ->groupBy('id_kandang')
            ->select('id_kandang')
            ->selectRaw('SUM(COALESCE(mati, 0) + COALESCE(jual, 0) + COALESCE(afkir, 0)) as keluar')
            ->pluck('keluar', 'id_kandang');
        $rata_rata_telur = LaporanLayerModel::rataRataTelurtgl($tgl1, $tgl2);
        $total_jual_telur_bulan = LaporanLayerModel::rataRataTelurtgl2($tgl1, $tgl2, '111');
        $total_jual_ayam_bulan = LaporanLayerModel::rataRataTelurtgl2($tgl1, $tgl2, '112');
        $total_beban_rak = LaporanLayerModel::rataRataTelurtgl2($tgl1, $tgl2, '122');

        $biaya_pakan = DB::table('jurnal_accurate')
            ->select(
                'nm_departemen',
                DB::raw('SUM(jurnal_accurate.debit) as ttl_rp')
            )
            ->where('jurnal_accurate.kode', '5101-04')
            ->whereBetween('jurnal_accurate.tgl', [$tgl1, $tgl2])
            ->groupBy('jurnal_accurate.nm_departemen')
            ->get()
            ->keyBy('nm_departemen');
        $biaya_vitamin = DB::table('jurnal_accurate')
            ->select(
                'nm_departemen',
                DB::raw('SUM(jurnal_accurate.debit) as ttl_rp')
            )
            ->where('jurnal_accurate.kode', '5101-03')
            ->whereBetween('jurnal_accurate.tgl', [$tgl1, $tgl2])
            ->groupBy('jurnal_accurate.nm_departemen')
            ->get()
            ->keyBy('nm_departemen');

        $biaya_ayam = DB::table('penjualan_barang_accurate as a')
            ->select(
                DB::raw('SUM(a.total_rp) as ttl_rp'),
                DB::raw('SUM(a.kuantitas) as qty'),
            )
            ->where('a.satuan', 'ekor')
            ->whereBetween('a.tanggal', [$tgl1, $tgl2])
            ->first();
        // Pemakaian vaksin terbaru dicatat sebagai produk pada
        // stok_produk_perencanaan (kategori vaksin), sehingga harus dihitung
        // dari sana agar periode September dan kandangnya ikut muncul.
        $vaksin = DB::table('stok_produk_perencanaan as s')
            ->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->select(
                's.id_kandang',
                DB::raw('SUM(COALESCE(s.total_rp, 0) + COALESCE(s.biaya_dll, 0)) as ttl_rp')
            )
            ->whereRaw('LOWER(p.kategori) = ?', ['vaksin'])
            ->whereBetween('s.tgl', [$tgl1, $tgl2])
            ->whereIn('s.id_kandang', $kandang->pluck('id_kandang'))
            ->groupBy('s.id_kandang')
            ->get()->keyBy('id_kandang');

        $biaya_operasional = LaporanLayerModel::biayaOperasional2($tgl1, $tgl2);
        $total_populasi = DB::table('kandang')
            ->select(DB::raw('SUM(stok_awal) as stok_awal'))
            ->whereIn('id_kandang', $kandang->pluck('id_kandang'))
            ->first();

        /*
         * Kandang baru bisa belum memiliki transaksi pada periode laporan.
         * Lengkapi semua collection agar view selalu menerima nilai nol.
         */
        foreach ($kandang as $item) {
            $idKandang = $item->id_kandang;
            $namaKandang = $item->nm_kandang;

            if (! $totalTelur->has($idKandang)) {
                $totalTelur->put($idKandang, (object) [
                    'id_kandang' => $idKandang,
                    'count_bagi' => 0,
                    'kuml_pcs' => 0,
                    'kuml_kg' => 0,
                ]);
            }

            if (! $populasi->has($idKandang)) {
                $populasi->put($idKandang, (object) [
                    'id_kandang' => $idKandang,
                    'mati' => 0,
                    'jual' => 0,
                    'afkir' => 0,
                ]);
            }

            if (! $vaksin->has($idKandang)) {
                $vaksin->put($idKandang, (object) [
                    'id_kandang' => $idKandang,
                    'ttl_rp' => 0,
                ]);
            }

            if (! $biaya_pakan->has($namaKandang)) {
                $biaya_pakan->put($namaKandang, (object) [
                    'nm_departemen' => $namaKandang,
                    'ttl_rp' => 0,
                ]);
            }

            if (! $biaya_vitamin->has($namaKandang)) {
                $biaya_vitamin->put($namaKandang, (object) [
                    'nm_departemen' => $namaKandang,
                    'ttl_rp' => 0,
                ]);
            }
        }

        $kgJualTelur = (float) ($rata_rata_telur->kg_jual ?? 0);
        $hargaRataTelur = $kgJualTelur > 0
            ? (float) ($rata_rata_telur->ttl_rp ?? 0) / $kgJualTelur
            : 0;

        $qtyAyam = (float) ($biaya_ayam->qty ?? 0);
        $hargaRataAyam = $qtyAyam > 0
            ? (float) ($biaya_ayam->ttl_rp ?? 0) / $qtyAyam
            : 0;

        $stokAwalTotal = (float) ($total_populasi->stok_awal ?? 0);
        $biayaOperasionalTotal = (float) ($biaya_operasional->debit ?? 0);

        /*
         * Nilai rupiah laporan kandang harus berasal dari sumber yang sama dengan
         * laporan laba rugi. Jurnal belum menyimpan id_kandang, sehingga total
         * jurnal dibagikan ke kandang berdasarkan aktivitas operasionalnya.
         */
        $nilaiJurnal = DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('i.status', 'aktif')
            ->where('a.aktif', true)
            ->whereBetween('j.tanggal', [$tgl1, $tgl2])
            ->whereIn('a.tipe_akun', ['REVE', 'COGS', 'EXPS', 'OINC', 'OEXP'])
            ->groupBy('a.kode_perkiraan', 'a.tipe_akun', 'a.nama')
            ->select('a.kode_perkiraan', 'a.tipe_akun', 'a.nama')
            ->selectRaw('SUM(j.debit) AS debit, SUM(j.kredit) AS kredit')
            ->get();

        $nilaiKode = $nilaiJurnal->mapWithKeys(fn ($row) => [
            $row->kode_perkiraan => in_array($row->tipe_akun, ['REVE', 'OINC'], true)
                ? (float) $row->kredit - (float) $row->debit
                : (float) $row->debit - (float) $row->kredit,
        ]);
        $totalPendapatanJurnal = (float) $nilaiJurnal
            ->whereIn('tipe_akun', ['REVE', 'OINC'])
            ->sum(fn ($row) => (float) $row->kredit - (float) $row->debit);
        $totalPendapatanLainJurnal = (float) $nilaiJurnal
            ->where('tipe_akun', 'OINC')
            ->sum(fn ($row) => (float) $row->kredit - (float) $row->debit);
        $totalBiayaJurnal = (float) $nilaiJurnal
            ->whereIn('tipe_akun', ['COGS', 'EXPS', 'OEXP'])
            ->sum(fn ($row) => (float) $row->debit - (float) $row->kredit);

        // Penyusutan (600040) tidak masuk biaya operasional, tampil sebagai baris sendiri.
        // Penyusutan bangunan = 600040-01. Sisanya (peralatan 600040-03, kendaraan -02, inventaris -04, mesin -05, dan induk 600040) = biaya penyusutan.
        $penyusutanBangunan = (float) ($nilaiKode['600040-01'] ?? 0);
        $penyusutanLain = (float) $nilaiKode
            ->filter(fn ($nilai, $kode) => str_starts_with((string) $kode, '600040') && $kode !== '600040-01')
            ->sum();

        $pemakaianProduk = DB::table('stok_produk_perencanaan as s')
            ->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->whereBetween('s.tgl', [$tgl1, $tgl2])
            ->whereIn('s.id_kandang', $kandang->pluck('id_kandang'))
            ->groupBy('s.id_kandang', 'p.kategori')
            ->select('s.id_kandang', 'p.kategori')
            ->selectRaw('SUM(s.total_rp) AS total_rp')
            ->get();

        $idsKandang = $kandang->pluck('id_kandang')->map(fn ($id) => (int) $id)->all();
        $bagi = function (float $total, array $bobot) use ($idsKandang): array {
            $hasil = array_fill_keys($idsKandang, 0.0);
            $jumlahBobot = array_sum($bobot);
            $pembagi = $jumlahBobot != 0.0 ? $bobot : array_fill_keys($idsKandang, 1.0);
            $jumlahPembagi = array_sum($pembagi);
            $sisa = $total;

            foreach ($idsKandang as $index => $id) {
                $nilai = $index === array_key_last($idsKandang)
                    ? $sisa
                    : ($jumlahPembagi > 0 ? $total * (($pembagi[$id] ?? 0) / $jumlahPembagi) : 0);
                $hasil[$id] = $nilai;
                $sisa -= $nilai;
            }

            return $hasil;
        };

        $bobotTelur = $bobotAyam = $bobotPakan = $bobotVitamin = $bobotRak = $bobotUmum = [];
        foreach ($kandang as $item) {
            $id = (int) $item->id_kandang;
            $telur = (float) ($totalTelur[$id]->kuml_kg ?? 0) - ((float) ($totalTelur[$id]->kuml_pcs ?? 0) / 180);
            $bobotTelur[$id] = max(0, $telur);
            $bobotAyam[$id] = (float) ($populasi[$id]->jual ?? 0) + (float) ($populasi[$id]->afkir ?? 0);
            $bobotPakan[$id] = (float) optional($pemakaianProduk->first(fn ($row) => (int) $row->id_kandang === $id && strtolower((string) $row->kategori) === 'pakan'))->total_rp;
            // Vitamin = obat_pakan/air/ayam saja (akun 5101-03). Vaksin punya
            // akun sendiri dan nilainya sudah per kandang, jangan ikut bobot.
            $bobotVitamin[$id] = (float) $pemakaianProduk->filter(fn ($row) => (int) $row->id_kandang === $id && in_array(strtolower((string) $row->kategori), ['obat_pakan', 'obat_air', 'obat_ayam'], true))->sum('total_rp');
            $bobotRak[$id] = (float) ($totalTelur[$id]->kuml_pcs ?? 0);
            $bobotUmum[$id] = (float) $item->stok_awal;
        }

        $totalPerKategori = [
            'jual_telur' => (float) ($nilaiKode['400001'] ?? 0),
            'jual_ayam' => (float) ($nilaiKode['400002'] ?? 0),
            'jual_umum' => (float) ($nilaiKode['400003'] ?? 0),
            'pakan' => (float) ($nilaiKode['5101-04'] ?? 0),
            'vitamin' => (float) ($nilaiKode['5101-03'] ?? 0),
            // Biaya vaksin memiliki relasi kandang langsung pada
            // tb_vaksin_perencanaan, sehingga totalnya wajib mengikuti
            // rincian per kandang (bukan dibagi dari total jurnal umum).
            'vaksin' => (float) $vaksin->sum('ttl_rp'),
            'rak' => (float) ($nilaiKode['5101-01'] ?? 0),
        ];
        // Penjualan umum (REVE) bukan pendapatan kandang. Hanya pendapatan
        // di luar usaha (OINC) yang menjadi pengurang biaya operasional.
        $totalPerKategori['pendapatan_lain'] = $totalPendapatanLainJurnal;
        $totalPerKategori['operasional'] = $totalBiayaJurnal
            - $totalPerKategori['pakan']
            - $totalPerKategori['vitamin']
            - $totalPerKategori['vaksin']
            - $totalPerKategori['rak']
            - $totalPerKategori['pendapatan_lain']
            - $penyusutanLain
            - $penyusutanBangunan;
        $biayaOperasionalTotal = $totalPerKategori['operasional'];

        $nilaiKandang = [
            'jual_telur' => $bagi($totalPerKategori['jual_telur'], $bobotTelur),
            'jual_ayam' => $bagi($totalPerKategori['jual_ayam'], $bobotAyam),
            'pendapatan_lain' => $bagi($totalPerKategori['pendapatan_lain'], $bobotUmum),
            'pakan' => $bagi($totalPerKategori['pakan'], $bobotPakan),
            'vitamin' => $bagi($totalPerKategori['vitamin'], $bobotVitamin),
            'vaksin' => [],
            'rak' => $bagi($totalPerKategori['rak'], $bobotRak),
            'operasional' => $bagi($totalPerKategori['operasional'], $bobotUmum),
            'penyusutan_lain' => $bagi($penyusutanLain, $bobotUmum),
            'penyusutan_bangunan' => $bagi($penyusutanBangunan, $bobotUmum),
        ];

        // Gunakan total dari jurnal_perkiraan agar biaya pakan, vitamin
        // sama dengan laporan laba rugi. Nilainya dibagi ke kandang menurut
        // proporsi pemakaian produk pada periode yang dipilih.
        // VAKSIN: langsung pakai cost per kandang dari tb_vaksin_perencanaan (sudah per kandang)
        foreach ($kandang as $item) {
            $id = (int) $item->id_kandang;
            $biaya_pakan->put($item->nm_kandang, (object) [
                'nm_departemen' => $item->nm_kandang,
                'ttl_rp' => (float) ($nilaiKandang['pakan'][$id] ?? 0),
            ]);
            $biaya_vitamin->put($item->nm_kandang, (object) [
                'nm_departemen' => $item->nm_kandang,
                'ttl_rp' => (float) ($nilaiKandang['vitamin'][$id] ?? 0),
            ]);
            // Vaksin sudah per kandang di tb_vaksin_perencanaan, jangan dibagi rata
            $nilaiKandang['vaksin'][$id] = (float) ($vaksin[$id]->ttl_rp ?? 0);
        }

        // Panel "dari mana angka ini" per sel kandang: sumber, cara bagi, dan rincian data mentahnya.
        $rp = fn ($n) => number_format((float) $n, 0, ',', '.');
        $tglFmt = fn ($t) => date('d/m/Y', strtotime($t));
        $idsIn = $kandang->pluck('id_kandang');

        $rowsStok = DB::table('stok_produk_perencanaan as s')
            ->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->whereBetween('s.tgl', [$tgl1, $tgl2])
            ->whereIn('s.id_kandang', $idsIn)
            ->whereRaw('LOWER(p.kategori) IN (?, ?, ?, ?, ?)', ['pakan', 'obat_pakan', 'obat_air', 'obat_ayam', 'vaksin'])
            ->select('s.id_kandang', 's.tgl', 'p.nm_produk', 'p.kategori', 's.total_rp', 's.biaya_dll')
            ->orderBy('s.tgl')
            ->get()
            ->groupBy('id_kandang');
        $rowsTelur = DB::table('stok_telur')
            ->whereBetween('tgl', [$tgl1, $tgl2])
            ->where('pcs', '!=', 0)
            ->whereIn('id_kandang', $idsIn)
            ->select('id_kandang', 'tgl', 'pcs', 'kg')
            ->orderBy('tgl')
            ->get()
            ->groupBy('id_kandang');
        $rowsPopulasi = DB::table('populasi')
            ->whereBetween('tgl', [$tgl1, $tgl2])
            ->whereIn('id_kandang', $idsIn)
            ->select('id_kandang', 'tgl', 'mati', 'jual', 'afkir')
            ->orderBy('tgl')
            ->get()
            ->groupBy('id_kandang');
        $akunBiaya = $nilaiJurnal
            ->whereIn('tipe_akun', ['COGS', 'EXPS', 'OEXP'])
            // Penyusutan (600040) tidak termasuk operasional; dikurangkan sebagai baris sendiri di bawah.
            ->reject(fn ($r) => str_starts_with((string) $r->kode_perkiraan, '600040'))
            ->map(fn ($r) => ['tgl' => '', 'ket' => $r->kode_perkiraan.' '.$r->nama, 'dasar' => '', 'nilai' => $rp((float) $r->debit - (float) $r->kredit)])
            ->values()
            ->all();

        // Dasar bagi semua kandang, dan total jurnal yang dibagi per pos.
        $sumBobot = [
            'jual_telur' => array_sum($bobotTelur), 'jual_ayam' => array_sum($bobotAyam), 'pakan' => array_sum($bobotPakan),
            'vitamin' => array_sum($bobotVitamin), 'rak' => array_sum($bobotRak), 'operasional' => array_sum($bobotUmum),
        ];
        $totalRp = [
            'jual_telur' => $totalPerKategori['jual_telur'], 'jual_ayam' => $totalPerKategori['jual_ayam'],
            'pakan' => $totalPerKategori['pakan'], 'vitamin' => $totalPerKategori['vitamin'],
            'rak' => $totalPerKategori['rak'], 'operasional' => $totalPerKategori['operasional'],
        ];
        // Rp per baris = dasar baris ÷ total dasar semua kandang × total jurnal pos.
        $itemBagi = function (string $row, array $items) use ($sumBobot, $totalRp, $rp): array {
            return array_map(function ($it) use ($row, $sumBobot, $totalRp, $rp) {
                $angka = $sumBobot[$row] != 0 ? $totalRp[$row] * $it['raw'] / $sumBobot[$row] : 0.0;

                return ['tgl' => $it['tgl'], 'ket' => $it['ket'], 'dasar' => $it['txt'], 'nilai' => $rp($angka), 'angka' => $angka];
            }, $items);
        };
        // Tutup rincian dengan selisih pembulatan agar jumlahnya sama dengan hasil kandang.
        $tutup = function (array $items, float $hasil) use ($rp): array {
            $selisih = $hasil - array_sum(array_column($items, 'angka'));
            if (abs($selisih) >= 0.5) {
                $items[] = ['tgl' => '', 'ket' => 'Selisih pembulatan', 'dasar' => '', 'nilai' => $rp($selisih)];
            }
            $items[] = ['tgl' => '', 'ket' => 'Jumlah = hasil kandang ini', 'dasar' => '', 'nilai' => $rp($hasil)];

            return $items;
        };

        $sumber = [];
        foreach ($idsKandang as $id) {
            $namaK = $kandang->firstWhere('id_kandang', $id)->nm_kandang ?? $id;
            $telur = $rowsTelur[$id] ?? collect();
            $pop = $rowsPopulasi[$id] ?? collect();
            $stok = $rowsStok[$id] ?? collect();
            $katItems = fn (array $list) => $stok->filter(fn ($r) => in_array(strtolower((string) $r->kategori), $list, true))
                ->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => $r->nm_produk, 'raw' => (float) $r->total_rp, 'txt' => 'pemakaian '.$rp($r->total_rp)])
                ->values()->all();
            $telurKg = $telur->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'Stok telur', 'raw' => (float) $r->kg - (float) $r->pcs / 180, 'txt' => 'kg '.$rp($r->kg).' − pcs '.$rp($r->pcs).' ÷ 180'])->values()->all();
            $telurPcs = $telur->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'Stok telur', 'raw' => (float) $r->pcs, 'txt' => 'pcs '.$rp($r->pcs)])->values()->all();

            $rincian = [
                'jual_telur' => $tutup($itemBagi('jual_telur', $telurKg), (float) ($nilaiKandang['jual_telur'][$id] ?? 0)),
                'jual_ayam' => $tutup($itemBagi('jual_ayam', $pop->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'Populasi', 'raw' => (float) $r->jual + (float) $r->afkir, 'txt' => 'jual '.$rp($r->jual).' + afkir '.$rp($r->afkir)])->values()->all()), (float) ($nilaiKandang['jual_ayam'][$id] ?? 0)),
                'pakan' => $tutup($itemBagi('pakan', $katItems(['pakan'])), (float) ($nilaiKandang['pakan'][$id] ?? 0)),
                'vitamin' => $tutup($itemBagi('vitamin', $katItems(['obat_pakan', 'obat_air', 'obat_ayam'])), (float) ($nilaiKandang['vitamin'][$id] ?? 0)),
                'vaksin' => $stok->filter(fn ($r) => strtolower((string) $r->kategori) === 'vaksin')
                    ->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => $r->nm_produk, 'dasar' => 'langsung dari stok', 'nilai' => $rp((float) $r->total_rp + (float) $r->biaya_dll)])->values()->all(),
                'rak' => $tutup($itemBagi('rak', $telurPcs), (float) ($nilaiKandang['rak'][$id] ?? 0)),
                'operasional' => array_merge(
                    [['tgl' => '', 'ket' => 'Komposisi semua kandang:', 'dasar' => '', 'nilai' => '']],
                    $akunBiaya,
                    [
                        ['tgl' => '', 'ket' => '− Pakan (lihat baris Pakan)', 'dasar' => '', 'nilai' => '− '.$rp($totalPerKategori['pakan'])],
                        ['tgl' => '', 'ket' => '− Vitamin (lihat baris Vitamin)', 'dasar' => '', 'nilai' => '− '.$rp($totalPerKategori['vitamin'])],
                        ['tgl' => '', 'ket' => '− Vaksin (dari stok, lihat baris Vaksin)', 'dasar' => '', 'nilai' => '− '.$rp($totalPerKategori['vaksin'])],
                        ['tgl' => '', 'ket' => '− Rak telur (lihat baris Rak telur)', 'dasar' => '', 'nilai' => '− '.$rp($totalPerKategori['rak'])],
                        ['tgl' => '', 'ket' => '− Pendapatan lain (OINC)', 'dasar' => '', 'nilai' => '− '.$rp($totalPerKategori['pendapatan_lain'])],
                        ['tgl' => '', 'ket' => '− Penyusutan (lihat baris Biaya penyusutan dan Biaya penyusutan bangunan)', 'dasar' => '', 'nilai' => '− '.$rp($penyusutanLain + $penyusutanBangunan)],
                        ['tgl' => '', 'ket' => 'Biaya operasional semua kandang', 'dasar' => '', 'nilai' => $rp($totalPerKategori['operasional'])],
                        ['tgl' => '', 'ket' => 'Bagian kandang ini', 'dasar' => 'stok awal '.$rp($bobotUmum[$id]).' ÷ total stok awal '.$rp($sumBobot['operasional']), 'nilai' => $rp($nilaiKandang['operasional'][$id] ?? 0)],
                    ]
                ),
            ];

            $info = [
                'jual_telur' => ['dari' => 'Jurnal 400001 (penjualan telur): Rp '.$rp($nilaiKode['400001'] ?? 0), 'bobot' => 'kg − pcs ÷ 180 dari stok telur', 'total' => $rp($bobotTelur[$id] ?? 0)],
                'jual_ayam' => ['dari' => 'Jurnal 400002 (penjualan ayam): Rp '.$rp($nilaiKode['400002'] ?? 0), 'bobot' => 'jual + afkir dari populasi', 'total' => $rp($bobotAyam[$id] ?? 0)],
                'pakan' => ['dari' => 'Jurnal 5101-04 (pakan): Rp '.$rp($nilaiKode['5101-04'] ?? 0), 'bobot' => 'pemakaian pakan dari stok produk', 'total' => $rp($bobotPakan[$id] ?? 0)],
                'vitamin' => ['dari' => 'Jurnal 5101-03 (vitamin): Rp '.$rp($nilaiKode['5101-03'] ?? 0), 'bobot' => 'pemakaian obat dari stok produk', 'total' => $rp($bobotVitamin[$id] ?? 0)],
                'vaksin' => ['dari' => 'Stok produk kategori vaksin, langsung per kandang (tidak lewat jurnal). Baris tanpa kandang tidak ikut.', 'bobot' => '', 'total' => '-'],
                'rak' => ['dari' => 'Jurnal 5101-01 (rak telur): Rp '.$rp($nilaiKode['5101-01'] ?? 0), 'bobot' => 'pcs telur dari stok telur', 'total' => $rp($bobotRak[$id] ?? 0)],
                'operasional' => ['dari' => 'Jurnal biaya lain (COGS+EXPS+OEXP) Rp '.$rp($totalBiayaJurnal).' − pakan − vitamin − vaksin − rak − pendapatan lain (OINC) Rp '.$rp($totalPerKategori['pendapatan_lain']).' = Rp '.$rp($totalPerKategori['operasional']), 'bobot' => 'stok awal ayam kandang', 'total' => $rp($bobotUmum[$id] ?? 0)],
            ];
            $cara = 'Rp tiap baris = dasar baris ÷ total dasar semua kandang × total jurnal';
            foreach ($info as $row => $i) {
                $sumber[$row][$id] = [
                    'judul' => ucwords(str_replace('_', ' ', $row)).' — '.$namaK,
                    'dari' => $i['dari'],
                    'cara' => $row === 'vaksin' ? 'Langsung dari stok kandang ini, tidak dibagi' : $cara,
                    'bobot' => $i['bobot'] === '' ? '' : $i['bobot'].' (kandang ini: '.$i['total'].')',
                    'hasil' => $rp($nilaiKandang[$row][$id] ?? 0),
                    'rincian' => $rincian[$row],
                ];
            }
        }

        // Sumber untuk baris lain (ayam awal, populasi, mati, culling, total, laba) + kolom Total.
        $namaOf = fn ($id) => $kandang->firstWhere('id_kandang', $id)->nm_kandang ?? $id;
        $awalOf = fn ($id) => (float) ($kandang->firstWhere('id_kandang', $id)->stok_awal ?? 0);
        $rowsKeluar = DB::table('populasi')
            ->whereDate('tgl', '<=', $tgl2)
            ->whereIn('id_kandang', $idsIn)
            ->select('id_kandang', 'tgl', 'mati', 'jual', 'afkir')
            ->orderBy('tgl')
            ->get()
            ->groupBy('id_kandang');
        $rowsUmum = DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('i.status', 'aktif')
            ->where('a.aktif', true)
            ->where('a.kode_perkiraan', '400003')
            ->whereBetween('j.tanggal', [$tgl1, $tgl2])
            ->select('j.tanggal', 'j.nomor_transaksi', 'j.deskripsi', 'j.debit', 'j.kredit')
            ->orderBy('j.tanggal')
            ->get();
        $umum = (float) $rowsUmum->sum(fn ($r) => (float) $r->kredit - (float) $r->debit);

        $hitung = [];
        $rincianK = [];
        foreach ($idsKandang as $id) {
            $pop = $rowsPopulasi[$id] ?? collect();
            $keluar = $rowsKeluar[$id] ?? collect();
            $telur = $rowsTelur[$id] ?? collect();
            $awal = $awalOf($id);

            $hitung['stok_awal'][$id] = $awal;
            $rincianK['stok_awal'][$id] = [['tgl' => '', 'ket' => 'Stok awal di data kandang', 'nilai' => $rp($awal)]];

            $keluarTotal = $keluar->sum(fn ($r) => (float) $r->mati + (float) $r->jual + (float) $r->afkir);
            $hitung['populasi_sekarang'][$id] = max(0, $awal - $keluarTotal);
            $rincianK['populasi_sekarang'][$id] = array_merge(
                [['tgl' => '', 'ket' => 'Stok awal', 'nilai' => $rp($awal)]],
                $keluar->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'mati '.$rp($r->mati).', jual '.$rp($r->jual).', afkir '.$rp($r->afkir), 'nilai' => '− '.$rp((float) $r->mati + (float) $r->jual + (float) $r->afkir)])->values()->all(),
                [['tgl' => '', 'ket' => 'Sisa populasi', 'nilai' => $rp($hitung['populasi_sekarang'][$id])]]
            );

            $hitung['total_telur'][$id] = isset($totalTelur[$id]) && $totalTelur[$id]->kuml_pcs
                ? (float) $totalTelur[$id]->kuml_kg - (float) $totalTelur[$id]->kuml_pcs / 180
                : 0;
            $rincianK['total_telur'][$id] = $telur->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'pcs '.$rp($r->pcs).', kg '.$rp($r->kg), 'nilai' => $rp((float) $r->kg - (float) $r->pcs / 180)])->values()->all();

            $hitung['mati'][$id] = $pop->sum(fn ($r) => (float) $r->mati);
            $rincianK['mati'][$id] = $pop->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'mati', 'nilai' => $rp($r->mati)])->values()->all();
            $hitung['culling'][$id] = $pop->sum(fn ($r) => (float) $r->jual + (float) $r->afkir);
            $rincianK['culling'][$id] = $pop->map(fn ($r) => ['tgl' => $tglFmt($r->tgl), 'ket' => 'jual '.$rp($r->jual).', afkir '.$rp($r->afkir), 'nilai' => $rp((float) $r->jual + (float) $r->afkir)])->values()->all();

            $jt = (float) ($nilaiKandang['jual_telur'][$id] ?? 0);
            $ja = (float) ($nilaiKandang['jual_ayam'][$id] ?? 0);
            $hitung['total_pendapatan'][$id] = $jt + $ja;
            $rincianK['total_pendapatan'][$id] = [
                ['tgl' => '', 'ket' => 'Jual telur', 'nilai' => $rp($jt)],
                ['tgl' => '', 'ket' => 'Jual ayam', 'nilai' => $rp($ja)],
            ];

            $komp = [
                'Pakan' => (float) ($nilaiKandang['pakan'][$id] ?? 0),
                'Vitamin' => (float) ($nilaiKandang['vitamin'][$id] ?? 0),
                'Vaksin' => (float) ($nilaiKandang['vaksin'][$id] ?? 0),
                'Rak telur' => (float) ($nilaiKandang['rak'][$id] ?? 0),
                'Biaya operasional' => (float) ($nilaiKandang['operasional'][$id] ?? 0),
            ];
            $hitung['total_biaya'][$id] = array_sum($komp);
            $rincianK['total_biaya'][$id] = collect($komp)->map(fn ($v, $k) => ['tgl' => '', 'ket' => $k, 'nilai' => $rp($v)])->values()->all();

            $hitung['laba'][$id] = $hitung['total_pendapatan'][$id] - $hitung['total_biaya'][$id];
            $rincianK['laba'][$id] = [
                ['tgl' => '', 'ket' => 'Total pendapatan', 'nilai' => $rp($hitung['total_pendapatan'][$id])],
                ['tgl' => '', 'ket' => 'Total biaya', 'nilai' => '− '.$rp($hitung['total_biaya'][$id])],
            ];
        }

        $metaBaris = [
            'stok_awal' => ['dari' => 'Data kandang: kolom stok awal (ayam masuk awal)', 'cara' => 'Langsung dari data kandang'],
            'populasi_sekarang' => ['dari' => 'Stok awal − (mati + jual + afkir) dari tabel populasi, sampai tanggal akhir', 'cara' => 'Stok awal − total keluar (minimal 0)'],
            'total_telur' => ['dari' => 'Tabel stok telur periode: kg dan pcs (pcs ≠ 0)', 'cara' => 'kg − pcs ÷ 180, per kandang'],
            'mati' => ['dari' => 'Tabel populasi periode, kolom mati', 'cara' => 'Langsung per kandang'],
            'culling' => ['dari' => 'Tabel populasi periode, kolom jual + afkir', 'cara' => 'Langsung per kandang'],
            'jual_telur' => ['dari' => 'Jurnal 400001 (penjualan telur)', 'cara' => 'Dibagi sesuai porsi kandang'],
            'jual_ayam' => ['dari' => 'Jurnal 400002 (penjualan ayam)', 'cara' => 'Dibagi sesuai porsi kandang'],
            'jual_umum' => ['dari' => 'Jurnal 400003 (penjualan umum), tidak dibagi ke kandang', 'cara' => 'Langsung dari jurnal'],
            'total_pendapatan' => ['dari' => 'Jual telur + jual ayam', 'cara' => 'Dijumlah dari baris jual telur dan jual ayam'],
            'pakan' => ['dari' => 'Jurnal 5101-04 (pakan)', 'cara' => 'Dibagi sesuai porsi kandang'],
            'vitamin' => ['dari' => 'Jurnal 5101-03 (vitamin)', 'cara' => 'Dibagi sesuai porsi kandang'],
            'vaksin' => ['dari' => 'Stok produk kategori vaksin per kandang', 'cara' => 'Langsung per kandang'],
            'rak' => ['dari' => 'Jurnal 5101-01 (rak telur)', 'cara' => 'Dibagi sesuai porsi kandang'],
            'operasional' => ['dari' => 'Jurnal biaya lain − pakan − vitamin − vaksin − rak − pendapatan lain', 'cara' => 'Dibagi sesuai porsi stok awal'],
            'total_biaya' => ['dari' => 'Pakan + vitamin + vaksin + rak telur + biaya operasional', 'cara' => 'Dijumlah dari baris biaya'],
            'laba' => ['dari' => 'Total pendapatan − total biaya', 'cara' => 'Dihitung dari dua baris di atas'],
        ];
        $labelBaris = [
            'stok_awal' => 'Ayam awal', 'populasi_sekarang' => 'Populasi sekarang', 'total_telur' => 'Total telur',
            'mati' => 'Mati', 'culling' => 'Culling', 'jual_telur' => 'Jual telur', 'jual_ayam' => 'Jual ayam',
            'jual_umum' => 'Penjualan umum', 'total_pendapatan' => 'Total pendapatan', 'pakan' => 'Pakan',
            'vitamin' => 'Vitamin', 'vaksin' => 'Vaksin', 'rak' => 'Rak telur', 'operasional' => 'Biaya operasional',
            'total_biaya' => 'Total biaya', 'laba' => 'Pendapatan - biaya',
        ];

        foreach ($hitung as $row => $per) {
            foreach ($idsKandang as $id) {
                $sumber[$row][$id] = [
                    'judul' => $labelBaris[$row].' — '.$namaOf($id),
                    'dari' => $metaBaris[$row]['dari'],
                    'cara' => $metaBaris[$row]['cara'],
                    'bobot' => '',
                    'hasil' => $rp($per[$id] ?? 0),
                    'rincian' => $rincianK[$row][$id] ?? [],
                ];
            }
        }

        // Kolom Total (semua kandang) untuk setiap baris.
        $sumber['jual_umum']['all'] = [
            'judul' => $labelBaris['jual_umum'].' — semua kandang',
            'dari' => $metaBaris['jual_umum']['dari'],
            'cara' => $metaBaris['jual_umum']['cara'],
            'bobot' => '',
            'hasil' => $rp($umum),
            'rincian' => $rowsUmum->map(fn ($r) => ['tgl' => $tglFmt($r->tanggal), 'ket' => trim($r->nomor_transaksi.' '.$r->deskripsi), 'nilai' => $rp((float) $r->kredit - (float) $r->debit)])->values()->all(),
        ];
        foreach ($labelBaris as $row => $lbl) {
            if ($row === 'jual_umum') {
                continue;
            }
            $per = $hitung[$row] ?? ($nilaiKandang[$row] ?? []);
            $total = 0.0;
            $rincianAll = [];
            foreach ($idsKandang as $id) {
                $v = (float) ($per[$id] ?? 0);
                $total += $v;
                $rincianAll[] = ['tgl' => '', 'ket' => $namaOf($id), 'nilai' => $rp($v)];
            }
            if (in_array($row, ['total_pendapatan', 'laba'], true)) {
                $total += $umum;
                $rincianAll[] = ['tgl' => '', 'ket' => 'Penjualan umum', 'nilai' => $rp($umum)];
            }
            $sumber[$row]['all'] = [
                'judul' => $lbl.' — semua kandang',
                'dari' => $metaBaris[$row]['dari'],
                'cara' => 'Jumlah semua kandang',
                'bobot' => '',
                'hasil' => $rp($total),
                'rincian' => $rincianAll,
            ];
        }

        return compact(
            'sumber',
            'kandang',
            'totalTelur',
            'tgl1',
            'tgl2',
            'rata_rata_telur',
            'total_jual_telur_bulan',
            'total_jual_ayam_bulan',
            'total_beban_rak',
            'populasi',
            'populasiKumulatif',
            'biaya_pakan',
            'biaya_vitamin',
            'vaksin',
            'biaya_operasional',
            'total_populasi',
            'biaya_ayam',
            'hargaRataTelur',
            'hargaRataAyam',
            'stokAwalTotal',
            'biayaOperasionalTotal', 'nilaiKandang', 'totalPerKategori', 'totalPendapatanJurnal', 'totalBiayaJurnal'
        );
    }
    /**
     * Laba rugi per kandang tanpa filter tanggal awal. Setiap kandang dihitung
     * dari pakan pertamanya sampai $tgl2 (sama seperti laporan layer), lalu
     * kolom-kolomnya digabung. Status 'aktif' hanya menghitung kandang yang
     * belum selesai, sehingga kandang selesai tidak ikut dihitung.
     */
    public function hitungSemuaKandang(?string $tgl2 = null, string $status = 'semua'): array
    {
        $tgl2 = $tgl2 ?: date('Y-m-d');

        $semua = DB::table('kandang as k')
            ->joinSub(
                DB::table('tb_pakan_perencanaan')
                    ->select('id_kandang', DB::raw('MIN(tgl) as mulai'))
                    ->groupBy('id_kandang'),
                'p',
                'p.id_kandang',
                '=',
                'k.id_kandang'
            )
            ->whereDate('p.mulai', '<=', $tgl2)
            ->select('k.*', 'p.mulai')
            ->orderBy('k.nm_kandang', 'ASC')
            ->get();

        if ($semua->isEmpty()) {
            return $this->hitung(null, $tgl2) + ['kandang' => $semua, 'tgl1' => null, 'tgl2' => $tgl2];
        }

        $daftar = $status === 'aktif'
            ? $semua->where('selesai', '!=', 'Y')->values()
            : $semua;

        $awal = $semua->min('mulai');
        $umumRef = null;
        $gabung = [];

        foreach ($daftar as $k) {
            $r = $this->hitung($k->mulai, $tgl2);

            if ($umumRef === null && $k->mulai === $awal) {
                $umumRef = [
                    'totalPerKategori' => $r['totalPerKategori'],
                    'sumber' => array_map(fn ($s) => ['all' => $s['all'] ?? null], $r['sumber']),
                ];
            }

            foreach ($r as $var => $val) {
                if (in_array($var, ['kandang', 'tgl1', 'tgl2'], true)) {
                    continue;
                }
                if ($val instanceof \Illuminate\Support\Collection) {
                    $val = $val->all();
                }
                if (! is_array($val)) {
                    continue;
                }
                $gabung[$var] = array_replace_recursive($gabung[$var] ?? [], $this->ambilKandang($val, $k, 2));
            }

            unset($r, $val);
            gc_collect_cycles();
        }

        // Penjualan umum (tidak dibagi ke kandang) dihitung dari kandang paling awal
        // di seluruh daftar, walau kandang itu sendiri tidak ditampilkan.
        if ($umumRef === null) {
            $r = $this->hitung($awal, $tgl2);
            $umumRef = [
                'totalPerKategori' => $r['totalPerKategori'],
                'sumber' => array_map(fn ($s) => ['all' => $s['all'] ?? null], $r['sumber']),
            ];
            unset($r);
            gc_collect_cycles();
        }

        $umum = (float) ($umumRef['totalPerKategori']['jual_umum'] ?? 0);
        $rp = fn ($n) => number_format((float) $n, 0, ',', '.');
        $sumber = $gabung['sumber'] ?? [];

        foreach ($sumber as $row => $isi) {
            $dasar = $umumRef['sumber'][$row]['all'] ?? null;
            if ($dasar === null) {
                continue;
            }
            if (! isset($gabung['nilaiKandang'][$row])) {
                $sumber[$row]['all'] = $dasar;
                continue;
            }

            $total = 0.0;
            $rincian = [];
            foreach ($daftar as $k) {
                $v = (float) ($gabung['nilaiKandang'][$row][$k->id_kandang] ?? 0);
                $total += $v;
                $rincian[] = ['tgl' => '', 'ket' => $k->nm_kandang, 'nilai' => $rp($v)];
            }
            if (in_array($row, ['total_pendapatan', 'laba'], true)) {
                $total += $umum;
                $rincian[] = ['tgl' => '', 'ket' => 'Penjualan umum', 'nilai' => $rp($umum)];
            }
            $sumber[$row]['all'] = [
                'judul' => $dasar['judul'],
                'dari' => $dasar['dari'],
                'cara' => 'Jumlah semua kandang',
                'bobot' => '',
                'hasil' => $rp($total),
                'rincian' => $rincian,
            ];
        }

        $gabung['sumber'] = $sumber;
        $gabung['kandang'] = $daftar;
        $gabung['tgl1'] = $awal;
        $gabung['tgl2'] = $tgl2;
        $gabung['totalPerKategori'] = $umumRef['totalPerKategori'] ?? [];

        return $gabung;
    }

    /**
     * Ambil hanya isi yang berkaitan dengan satu kandang (kunci id atau nama).
     */
    private function ambilKandang(array $nilai, object $k, int $kedalaman): array
    {
        $hasil = [];
        foreach ($nilai as $kunci => $item) {
            if ((string) $kunci === (string) $k->id_kandang || (string) $kunci === (string) $k->nm_kandang) {
                $hasil[$kunci] = $item;
            } elseif (is_array($item) && $kedalaman > 1) {
                $sub = $this->ambilKandang($item, $k, $kedalaman - 1);
                if ($sub !== []) {
                    $hasil[$kunci] = $sub;
                }
            }
        }

        return $hasil;
    }
}