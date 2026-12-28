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
    private const LOKASI = ['alpa' => 'BJM', 'mtd' => 'MTD', 'gabungan' => 'Gabungan'];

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
        $lokasi = $data['lokasi'] ?? 'alpa';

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
        $pelunasanAkun = $this->pelunasanPerAkun($lokasi, $tgl1, $tgl2);
        $piutangOrang = $this->piutangPerOrang($lokasi, $tgl1, $tgl2);

        $totalRp = (float) $bills->sum('ttl_rp');
        $ringkasan = [
            'total' => $totalRp,
            'jumlah_bill' => $bills->count(),
            'rata_per_bill' => $bills->count() > 0 ? $totalRp / $bills->count() : 0,
            'lunas' => (float) $bills->where('status', 'paid')->sum('ttl_rp'),
            'piutang_baru' => (float) $bills->where('status', 'unpaid')->sum('ttl_rp'),
            'pcs' => (float) $items->sum('pcs'),
            'kg' => (float) $items->sum('kg'),
            'pelunasan' => (float) $pelunasanAkun->sum('total'),
            'piutang_akhir' => (float) $piutangOrang->sum('sisa'),
            'total_bjm' => (float) $bills->where('lokasi', 'alpa')->sum('ttl_rp'),
            'total_mtd' => (float) $bills->where('lokasi', 'mtd')->sum('ttl_rp'),
        ];

        $tglLabel = $tgl1 === $tgl2
            ? Carbon::parse($tgl1)->translatedFormat('d F Y')
            : Carbon::parse($tgl1)->translatedFormat('d M Y') . ' s.d. ' . Carbon::parse($tgl2)->translatedFormat('d M Y');

        return view('laporan.closing', [
            'title' => 'Laporan Closing',
            'tglLabel' => $tglLabel,
            'tgl1' => $tgl1,
            'tgl2' => $tgl2,
            'lokasi' => $lokasi,
            'lokasiOptions' => self::LOKASI,
            'ringkasan' => $ringkasan,
            'items' => $items,
            'bills' => $bills,
            'pelunasanAkun' => $pelunasanAkun,
            'piutangOrang' => $piutangOrang,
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
        return $this->uangMasukRows($lokasi, $tgl1, $tgl2)
            ->groupBy(fn ($r) => $r->kode_perkiraan . '|' . $r->nama)
            ->map(fn ($grup) => (object) [
                'kode_perkiraan' => $grup->first()->kode_perkiraan,
                'nama' => $grup->first()->nama,
                'total' => (float) $grup->sum('total'),
            ])
            ->filter(fn ($row) => round($row->total) != 0)
            ->sortBy('kode_perkiraan')
            ->values();
    }

    /**
     * Piutang per orang (hanya nota status unpaid di lokasi).
     * Sisa = saldo awal + penjualan dalam rentang - pelunasan dalam rentang.
     */
    private function piutangPerOrang(string $lokasi, string $tgl1, string $tgl2): Collection
    {
        $notas = DB::table('invoice_telur as i')
            ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
            ->where('i.void', 'T')->whereIn('i.lokasi', $this->kodeLokasi($lokasi))->where('i.status', 'unpaid')
            ->where('i.tgl', '<=', $tgl2)
            ->groupBy('i.no_nota', 'i.id_customer')
            ->get([
                'i.no_nota',
                DB::raw('MAX(i.tgl) as tgl'),
                DB::raw('MAX(i.id_customer) as id_customer'),
                DB::raw('MAX(COALESCE(c.nm_customer, i.customer)) as customer'),
                DB::raw('SUM(i.total_rp) as ttl_rp'),
            ]);

        $bayar = DB::table('bayar_telur')
            ->whereIn('no_nota', $notas->pluck('no_nota'))
            ->where('tgl', '<=', $tgl2)
            ->groupBy('no_nota', 'tgl')
            ->get(['no_nota', 'tgl', DB::raw('SUM(debit - kredit) as dibayar')])
            ->groupBy('no_nota');

        return $notas->groupBy(fn ($n) => (string) ($n->id_customer ?? $n->customer))
            ->map(function ($grup) use ($bayar, $tgl1) {
                $awal = $penjualan = $pelunasan = 0.0;
                foreach ($grup as $nota) {
                    $bayarNota = $bayar->get($nota->no_nota, collect());
                    $bayarSebelum = (float) $bayarNota->where('tgl', '<', $tgl1)->sum('dibayar');
                    $bayarRentang = (float) $bayarNota->where('tgl', '>=', $tgl1)->sum('dibayar');

                    if ($nota->tgl < $tgl1) {
                        $awal += (float) $nota->ttl_rp - $bayarSebelum;
                    } else {
                        $penjualan += (float) $nota->ttl_rp;
                    }
                    $pelunasan += $bayarRentang;
                }

                return (object) [
                    'id_customer' => $grup->first()->id_customer,
                    'customer' => $grup->first()->customer,
                    'awal' => $awal,
                    'penjualan' => $penjualan,
                    'pelunasan' => $pelunasan,
                    'sisa' => $awal + $penjualan - $pelunasan,
                ];
            })
            ->filter(fn ($row) => round($row->sisa) != 0 || round($row->penjualan) != 0 || round($row->pelunasan) != 0)
            ->sortByDesc('sisa')
            ->values();
    }

    /** Rincian nota di balik sebuah angka closing, untuk pertanggungjawaban. */
    public function detail(Request $request): View
    {
        $data = $request->validate([
            'jenis' => ['required', 'in:bills,item,akun,orang,nota'],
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
        // No nota jadi link ke rincian nota.
        $linkNota = fn (string $no) => ['text' => $no, 'url' => route('laporan.closing.detail', ['jenis' => 'nota', 'nota' => $no, 'lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2])];

        switch ($data['jenis']) {
            case 'bills':
                $judul = 'Daftar bill' . (($data['status'] ?? null) ? ' ' . ($data['status'] === 'paid' ? 'lunas' : 'piutang') : '');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Tipe', 'Status', 'Total Rp'];
                $baris = $this->bills($lokasi, $tgl1, $tgl2)
                    ->when(isset($data['status']), fn ($c) => $c->where('status', $data['status']))
                    ->map(fn ($b) => [$linkNota($b->no_nota), $b->lokasi === 'alpa' ? 'BJM' : 'MTD', $b->tgl, $b->customer, $b->tipe, $b->status === 'paid' ? 'Lunas' : 'Piutang', (float) $b->ttl_rp]);
                break;

            case 'item':
                $produk = DB::table('telur_produk')->where('id_produk_telur', $data['id'])->value('nm_telur');
                $judul = 'Nota jenis ' . ($produk ?? '-');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Customer', 'Tipe', 'Pcs', 'Kg jual', 'Harga satuan', 'Total Rp'];
                $baris = $this->notaQuery($lokasi, $tgl1, $tgl2)
                    ->where('i.id_produk', $data['id'])
                    ->orderBy('i.tgl')->orderBy('i.no_nota')
                    ->get(['i.no_nota', 'i.lokasi', 'i.tgl', DB::raw('COALESCE(c.nm_customer, i.customer) as customer'), 'i.tipe', 'i.pcs', 'i.kg_jual', 'i.rp_satuan', 'i.total_rp'])
                    ->map(fn ($r) => [$linkNota($r->no_nota), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->customer, $r->tipe, (float) $r->pcs, (float) $r->kg_jual, (float) $r->rp_satuan, (float) $r->total_rp]);
                break;

            case 'akun':
                $judul = 'Uang masuk ' . ($data['kode'] ?? '-');
                $kolom = ['No nota', 'Lokasi', 'Tanggal', 'Keterangan', 'Total Rp'];
                $baris = $this->uangMasukRows($lokasi, $tgl1, $tgl2)
                    ->where('kode_perkiraan', $data['kode'])
                    ->map(fn ($r) => [$linkNota($r->nota), $r->lokasi === 'alpa' ? 'BJM' : 'MTD', $r->tgl, $r->jenis, $r->total]);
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

            case 'orang':
                $nama = $data['customer'] ?? '-';
                $judul = 'Piutang ' . $nama;
                $kolom = ['No nota', 'Lokasi', 'Tgl nota', 'Total nota Rp', 'Dibayar s.d. akhir Rp', 'Sisa Rp'];
                $notas = DB::table('invoice_telur as i')
                    ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                    ->where('i.void', 'T')->whereIn('i.lokasi', $this->kodeLokasi($lokasi))->where('i.status', 'unpaid')
                    ->where('i.tgl', '<=', $tgl2)
                    ->when(isset($data['id']), fn ($q) => $q->where('i.id_customer', $data['id']), fn ($q) => $q->whereRaw('COALESCE(c.nm_customer, i.customer) = ?', [$nama]))
                    ->groupBy('i.no_nota', 'i.lokasi', 'i.tgl')
                    ->orderBy('i.tgl')
                    ->get(['i.no_nota', 'i.lokasi', 'i.tgl', DB::raw('SUM(i.total_rp) as ttl_rp')]);
                $bayar = DB::table('bayar_telur')->whereIn('no_nota', $notas->pluck('no_nota'))->where('tgl', '<=', $tgl2)
                    ->groupBy('no_nota')->select('no_nota', DB::raw('SUM(debit - kredit) as dibayar'))->pluck('dibayar', 'no_nota');
                $baris = $notas->map(function ($n) use ($bayar, $linkNota) {
                    $dibayar = (float) ($bayar[$n->no_nota] ?? 0);
                    return [$linkNota($n->no_nota), $n->lokasi === 'alpa' ? 'BJM' : 'MTD', $n->tgl, (float) $n->ttl_rp, $dibayar, (float) $n->ttl_rp - $dibayar];
                });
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
