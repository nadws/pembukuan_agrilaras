<?php

namespace App\Http\Controllers;

use App\Exports\PopulasiAyamExport;
use App\Exports\PopulasiUmurExport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaporanPopulasiAyamController extends Controller
{
    private const KELUAR = 'COALESCE(mati,0) + COALESCE(jual,0) + COALESCE(afkir,0)';

    public function index(Request $request): View
    {
        Carbon::setLocale("id");
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $years = range(now()->year - 5, now()->year + 1);
        $start = $end = null;
        $periode = [];
        $rows = [];
        $total = [];

        if ($request->filled('bulan_dari')) {
            $data = $request->validate([
                'bulan_dari' => ['required', 'integer', 'between:1,12'],
                'tahun_dari' => ['required', 'integer', 'between:2000,2100'],
                'bulan_sampai' => ['required', 'integer', 'between:1,12'],
                'tahun_sampai' => ['required', 'integer', 'between:2000,2100'],
            ]);
            $start = Carbon::create($data['tahun_dari'], $data['bulan_dari'], 1)->startOfMonth();
            $end = Carbon::create($data['tahun_sampai'], $data['bulan_sampai'], 1)->startOfMonth();
            if ($start->gt($end)) {
                throw ValidationException::withMessages(['bulan_sampai' => 'Periode akhir harus setelah periode awal.']);
            }
            if ($start->diffInMonths($end) > 23) {
                throw ValidationException::withMessages(['bulan_sampai' => 'Maksimal laporan 24 bulan.']);
            }
            [$periode, $rows, $total] = $this->matriks($start, $end);
        }

        return view('laporan.populasi_ayam', [
            'title' => 'Laporan Populasi Ayam per Kandang',
            'months' => $months,
            'years' => $years,
            'start' => $start,
            'end' => $end,
            'periode' => $periode,
            'rows' => $rows,
            'total' => $total,
        ]);
    }

    /** Kelompok umur (minggu) sesuai template kepala akunting. Umur = minggu penuh sejak chick in, dihitung di akhir bulan. */
    private const UMUR = [['0 - 17', 0, 17], ['18 - 25', 18, 25], ['26 - 35', 26, 35], ['36 - 60', 36, 60], ['61 - 80', 61, 80], ['81 - 100', 81, 100], ['101 +', 101, PHP_INT_MAX]];

    public function umur(Request $request): View
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $years = range(now()->year - 5, now()->year + 1);
        $start = $end = null;
        $periode = [];
        $ringkasan = [];
        $request->validate(['id_kandang' => ['nullable', 'integer']]);

        if ($request->filled('bulan_dari')) {
            $data = $request->validate([
                'bulan_dari' => ['required', 'integer', 'between:1,12'],
                'tahun_dari' => ['required', 'integer', 'between:2000,2100'],
                'bulan_sampai' => ['required', 'integer', 'between:1,12'],
                'tahun_sampai' => ['required', 'integer', 'between:2000,2100'],
            ]);
            $start = Carbon::create($data['tahun_dari'], $data['bulan_dari'], 1)->startOfMonth();
            $end = Carbon::create($data['tahun_sampai'], $data['bulan_sampai'], 1)->startOfMonth();
            if ($start->gt($end) || $start->diffInMonths($end) > 23) {
                throw ValidationException::withMessages(['bulan_sampai' => 'Periode tidak valid (maksimal 24 bulan).']);
            }

            [$periode, $rows] = $this->matriks($start, $end);
            $rows = $this->filterKandang($rows, $request->input('id_kandang'));
            $ringkasan = $this->ringkasanUmur($periode, $rows, $start);
        }

        return view('laporan.populasi_umur', [
            'title' => 'Laporan Umur Ayam per Kandang',
            'months' => $months,
            'years' => $years,
            'start' => $start,
            'end' => $end,
            'periode' => $periode,
            'umur' => self::UMUR,
            'ringkasan' => $ringkasan,
            'kandangs' => DB::table('kandang')->orderBy('nm_kandang')->get(['id_kandang', 'nm_kandang']),
            'idKandang' => $request->input('id_kandang'),
        ]);
    }

    public function umurExport(Request $request): BinaryFileResponse
    {
        $data = $request->validate([
            'bulan_dari' => ['required', 'integer', 'between:1,12'],
            'tahun_dari' => ['required', 'integer', 'between:2000,2100'],
            'bulan_sampai' => ['required', 'integer', 'between:1,12'],
            'tahun_sampai' => ['required', 'integer', 'between:2000,2100'],
        ]);
        $start = Carbon::create($data['tahun_dari'], $data['bulan_dari'], 1)->startOfMonth();
        $end = Carbon::create($data['tahun_sampai'], $data['bulan_sampai'], 1)->startOfMonth();
        if ($start->gt($end) || $start->diffInMonths($end) > 23) {
            throw ValidationException::withMessages(['bulan_sampai' => 'Periode tidak valid (maksimal 24 bulan).']);
        }

        [$periode, $rows] = $this->matriks($start, $end);
        $rows = $this->filterKandang($rows, $request->input('id_kandang'));

        return Excel::download(
            new PopulasiUmurExport($periode, $this->ringkasanUmur($periode, $rows, $start), self::UMUR),
            "umur-ayam-{$start->format('Y-m')}-sampai-{$end->format('Y-m')}.xlsx"
        );
    }

    private function filterKandang(array $rows, $idKandang): array
    {
        if (! $idKandang) {
            return $rows;
        }

        return array_values(array_filter($rows, fn ($r) => (int) $r['kandang']->id_kandang === (int) $idKandang));
    }

    /** $ringkasan[jenis][bulan][kelompok umur] = jumlah ayam semua kandang; $ringkasan['awal'][0][kelompok umur] = populasi awal. */
    private function ringkasanUmur(array $periode, array $rows, Carbon $start): array
    {
        $ringkasan = ['awal' => [array_fill(0, count(self::UMUR), 0)]];
        foreach ($rows as $row) {
            if ($row['awal'] === null) {
                continue;
            }
            $b = $this->kelompokUmur(intdiv(Carbon::parse($row['kandang']->chick_in)->diffInDays($start->copy()->subDay()->endOfDay(), false), 7));
            if ($b !== null) {
                $ringkasan['awal'][0][$b] += $row['awal'];
            }
        }
        foreach (['sisa', 'mati', 'jual', 'afkir'] as $jenis) {
            $ringkasan[$jenis] = array_fill(0, count($periode), array_fill(0, count(self::UMUR), 0));
        }
        foreach ($rows as $row) {
            $k = $row['kandang'];
            foreach ($row['sel'] as $i => $sel) {
                if (! $sel || ! $k->chick_in) {
                    continue;
                }
                $umur = intdiv(Carbon::parse($k->chick_in)->diffInDays($periode[$i]->copy()->endOfMonth(), false), 7);
                $b = $this->kelompokUmur($umur);
                if ($b === null) {
                    continue;
                }
                foreach (['sisa' => 'nilai', 'mati' => 'mati', 'jual' => 'jual', 'afkir' => 'afkir'] as $jenis => $key) {
                    $ringkasan[$jenis][$i][$b] += $sel[$key];
                }
            }
        }

        // pindah = ayam masuk/keluar kelompok karena bertambah umur (atau chick in di bulan itu); sisa = sisa sebelumnya − keluar + pindah.
        $ringkasan['pindah'] = [];
        foreach (array_keys($periode) as $i) {
            foreach (array_keys(self::UMUR) as $b) {
                $prev = $i === 0 ? $ringkasan['awal'][0][$b] : $ringkasan['sisa'][$i - 1][$b];
                $keluar = $ringkasan['mati'][$i][$b] + $ringkasan['jual'][$i][$b] + $ringkasan['afkir'][$i][$b];
                $ringkasan['pindah'][$i][$b] = $ringkasan['sisa'][$i][$b] - ($prev - $keluar);
            }
        }

        return $ringkasan;
    }

    private function kelompokUmur(int $umur): ?int
    {
        foreach (self::UMUR as $b => [, $lo, $hi]) {
            if ($umur >= $lo && $umur <= $hi) {
                return $b;
            }
        }

        return null;
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = $request->validate([
            'bulan_dari' => ['required', 'integer', 'between:1,12'],
            'tahun_dari' => ['required', 'integer', 'between:2000,2100'],
            'bulan_sampai' => ['required', 'integer', 'between:1,12'],
            'tahun_sampai' => ['required', 'integer', 'between:2000,2100'],
        ]);
        $start = Carbon::create($data['tahun_dari'], $data['bulan_dari'], 1)->startOfMonth();
        $end = Carbon::create($data['tahun_sampai'], $data['bulan_sampai'], 1)->startOfMonth();
        if ($start->gt($end) || $start->diffInMonths($end) > 23) {
            throw ValidationException::withMessages(['bulan_sampai' => 'Periode tidak valid (maksimal 24 bulan).']);
        }

        [$periode, $rows, $total] = $this->matriks($start, $end);

        return Excel::download(
            new PopulasiAyamExport($periode, $rows, $total),
            "populasi-ayam-{$start->format('Y-m')}-sampai-{$end->format('Y-m')}.xlsx"
        );
    }

    public function detail(Request $request, int $kandang): View
    {
        Carbon::setLocale("id");
        $k = DB::table('kandang')->where('id_kandang', $kandang)->first();
        abort_unless($k, 404);
        $bulan = $request->validate(['bulan' => ['required', 'date_format:Y-m']])['bulan'];

        $awal = Carbon::createFromFormat('Y-m-d', $bulan . '-01')->startOfDay();
        $akhir = $awal->copy()->endOfMonth()->startOfDay();
        $hariIni = now()->startOfDay();
        $chickIn = $k->chick_in ? Carbon::parse($k->chick_in)->startOfDay() : null;

        $sisaAwal = (int) $k->stok_awal - (int) DB::table('populasi')
            ->where('id_kandang', $kandang)->where('tgl', '<', $awal->toDateString())
            ->selectRaw('COALESCE(SUM(' . self::KELUAR . '),0) as t')->value('t');
        $labelAwal = $chickIn && $chickIn->gte($awal)
            ? 'Chick in ' . $chickIn->format('d/m/Y') . ' (stok awal kandang)'
            : 'Sisa akhir ' . $awal->copy()->subDay()->translatedFormat('F Y');

        $input = DB::table('populasi')
            ->where('id_kandang', $kandang)
            ->whereBetween('tgl', [$awal->toDateString(), $akhir->toDateString()])
            ->groupBy('tgl')
            ->selectRaw("tgl, SUM(COALESCE(mati,0)) as mati, SUM(COALESCE(jual,0)) as jual, SUM(COALESCE(afkir,0)) as afkir, GROUP_CONCAT(DISTINCT admin SEPARATOR ', ') as admin")
            ->get()->keyBy('tgl');

        $dari = $chickIn && $chickIn->gt($awal) ? $chickIn : $awal;
        $sampai = $akhir->lt($hariIni) ? $akhir : $hariIni;
        $harian = [];
        $sisa = $sisaAwal;
        for ($d = $dari->copy(); $d->lte($sampai); $d->addDay()) {
            $r = $input->get($d->toDateString());
            if ($r) {
                $sisa -= $r->mati + $r->jual + $r->afkir;
            }
            $harian[] = ['tgl' => $d->copy(), 'row' => $r, 'sisa' => $sisa];
        }
        // Input di luar rentang hari (mis. sebelum chick in) tetap dihitung supaya sisa akhir sama dengan tabel utama.
        foreach ($input as $tgl => $r) {
            if ($tgl < $dari->toDateString() || $tgl > $sampai->toDateString()) {
                $sisa -= $r->mati + $r->jual + $r->afkir;
            }
        }

        return view('laporan.populasi_ayam_detail', [
            'title' => 'Rincian Populasi ' . $k->nm_kandang,
            'kandang' => $k,
            'awal' => $awal,
            'labelAwal' => $labelAwal,
            'sisaAwal' => $sisaAwal,
            'sisaAkhir' => $sisa,
            'harian' => $harian,
            'jml' => [
                'mati' => (int) $input->sum('mati'),
                'jual' => (int) $input->sum('jual'),
                'afkir' => (int) $input->sum('afkir'),
            ],
            'kembali' => $request->only(['bulan_dari', 'tahun_dari', 'bulan_sampai', 'tahun_sampai']),
        ]);
    }

    /**
     * Populasi = stok_awal kandang − kumulatif (mati+jual+afkir) s.d. akhir bulan.
     * Kandang selesai tampil sampai bulan input populasi terakhirnya (chick_out di master tidak selalu sesuai).
     */
    private function matriks(Carbon $start, Carbon $end): array
    {
        $hariIni = now()->startOfDay();
        $periode = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $periode[] = $m->copy();
        }
        $endOfRange = $end->copy()->endOfMonth()->toDateString();

        $sebelum = DB::table('populasi')->where('tgl', '<', $start->toDateString())
            ->groupBy('id_kandang')->selectRaw('id_kandang, SUM(' . self::KELUAR . ') as t')
            ->pluck('t', 'id_kandang');
        $bulanan = DB::table('populasi')->whereBetween('tgl', [$start->toDateString(), $endOfRange])
            ->groupBy('id_kandang', DB::raw("DATE_FORMAT(tgl,'%Y-%m')"))
            ->selectRaw("id_kandang, DATE_FORMAT(tgl,'%Y-%m') as ym, SUM(" . self::KELUAR . ') as t, SUM(COALESCE(mati,0)) as mati, SUM(COALESCE(jual,0)) as jual, SUM(COALESCE(afkir,0)) as afkir')
            ->get()->groupBy('id_kandang')->map(fn ($g) => $g->keyBy('ym'));
        $inputTerakhir = DB::table('populasi')->groupBy('id_kandang')
            ->selectRaw('id_kandang, MAX(tgl) as t')->pluck('t', 'id_kandang');

        $rows = [];
        $total = ['sisa' => array_fill(0, count($periode), null), 'keluar' => array_fill(0, count($periode), null), 'mati' => array_fill(0, count($periode), null), 'jual' => array_fill(0, count($periode), null), 'afkir' => array_fill(0, count($periode), null)];
        foreach (DB::table('kandang')->orderBy('nm_kandang')->get() as $k) {
            $sisa = (int) $k->stok_awal - (int) ($sebelum[$k->id_kandang] ?? 0);
            // Populasi awal = sisa sebelum bulan pertama; kosong kalau chick in terjadi di dalam periode.
            $awalSisa = $k->chick_in && $k->chick_in < $start->toDateString() ? $sisa : null;
            $terakhir = $inputTerakhir[$k->id_kandang] ?? null;
            $selesai = $k->selesai === 'Y';
            $sel = [];
            foreach ($periode as $i => $p) {
                $ym = $p->format('Y-m');
                $eom = $p->copy()->endOfMonth()->startOfDay();
                $m = $bulanan[$k->id_kandang][$ym] ?? null;
                $sisa -= (int) ($m->t ?? 0);

                $belumChickIn = ! $k->chick_in || $k->chick_in > $eom->toDateString();
                $sudahTutup = $selesai && (! $terakhir || $terakhir < $p->toDateString());
                if ($belumChickIn || $sudahTutup || $p->gt($hariIni)) {
                    $sel[] = null;
                    continue;
                }

                $sel[] = ['nilai' => $sisa, 'ym' => $ym, 'mati' => (int) ($m->mati ?? 0), 'jual' => (int) ($m->jual ?? 0), 'afkir' => (int) ($m->afkir ?? 0)];
                $total['sisa'][$i] = ($total['sisa'][$i] ?? 0) + $sisa;
                foreach (['mati', 'jual', 'afkir'] as $jenis) {
                    $total[$jenis][$i] = ($total[$jenis][$i] ?? 0) + $sel[count($sel) - 1][$jenis];
                }
                $keluar = $m ? (int) $m->mati + (int) $m->jual + (int) $m->afkir : 0;
                $total['keluar'][$i] = ($total['keluar'][$i] ?? 0) + $keluar;
            }
            if (collect($sel)->filter()->isEmpty()) {
                continue;
            }
            $rows[] = [
                'kandang' => $k,
                'awal' => $awalSisa,
                'sel' => $sel,
                'tutup' => $selesai && $terakhir ? Carbon::parse($terakhir) : null,
            ];
        }

        return [$periode, $rows, $total];
    }
}
