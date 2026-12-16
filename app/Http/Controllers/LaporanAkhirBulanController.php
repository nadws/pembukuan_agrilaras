<?php

namespace App\Http\Controllers;

use App\Exports\LaporanBulananExport;
use App\Exports\LaporanTelurAkhirBulanExport;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class LaporanAkhirBulanController extends Controller
{
    private const WITHDRAWAL_ACCOUNT_CODES = ['110103', '110105', '110107', '110108', '110109', '110110', '110111'];

    public function exportTelurExcel(Request $request)
    {
        // Pakai data halaman yang sama supaya angka Excel identik dengan layar.
        $data = $this->index($request)->getData();

        return Excel::download(
            new LaporanTelurAkhirBulanExport($data),
            'ringkasan-telur-hpp-'.$data['currentCutoff']->format('Y-m-d').'.xlsx',
        );
    }

    /** HPP telur per bulan, satu sheet per bulan. Memakai data halaman yang sama dengan layar. */
    public function exportTelurBulanan(Request $request)
    {
        $data = $request->validate([
            'tahun_dari' => ['required', 'integer', 'between:2000,2100'],
            'tahun_sampai' => ['required', 'integer', 'between:2000,2100', 'gte:tahun_dari'],
        ]);

        $batas = now()->startOfDay();
        $sheets = [];
        foreach (CarbonPeriod::create(Carbon::create($data['tahun_dari'], 1, 1), '1 month', Carbon::create($data['tahun_sampai'], 12, 1)) as $awalBulan) {
            if ($awalBulan->gt($batas)) {
                break;
            }
            $tgl2 = $awalBulan->copy()->endOfMonth()->min($batas);
            $halaman = $this->index(Request::create('', 'GET', [
                'tgl1' => $awalBulan->toDateString(),
                'tgl2' => $tgl2->toDateString(),
            ]))->getData();
            $sheets[] = new LaporanTelurAkhirBulanExport($halaman, $awalBulan->translatedFormat('M Y'));
        }

        return Excel::download(new LaporanBulananExport($sheets), "hpp-telur-bulanan-{$data['tahun_dari']}-{$data['tahun_sampai']}.xlsx");
    }

    public function index(Request $request): View
    {
        $data = $request->validate([
            'tgl1' => ['nullable', 'date_format:Y-m-d'],
            'tgl2' => ['nullable', 'date_format:Y-m-d'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'tipe' => ['nullable', 'array'],
            'tipe.*' => ['string', 'in:faktur_penjualan,penerimaan_penjualan,transfer_penjualan,jurnal_umum,lainnya'],
            'semua_tipe' => ['nullable', 'boolean'],
            'akun' => ['nullable', 'array'],
            'akun.*' => ['integer'],
            'tipe_penjualan' => ['nullable', 'array'],
            'tipe_penjualan.*' => ['string', 'in:faktur_penjualan,penerimaan_penjualan,transfer_penjualan,jurnal_umum,lainnya'],
            'semua_tipe_penjualan' => ['nullable', 'boolean'],
            'akun_penjualan' => ['nullable', 'array'],
            'akun_penjualan.*' => ['integer'],
        ]);

        [$startDate, $currentCutoff] = $this->reportPeriod($data);
        $previousCutoff = $startDate->copy()->subDay()->endOfDay();

        $transactionTypeOptions = $this->transactionTypeGroups();

        // 1. Piutang summary
        $accounts = DB::table('akun_perkiraan as a')
            ->where('a.aktif', true)
            ->where('a.nama', 'like', '%Piutang%')
            ->whereExists(fn($query) => $query->selectRaw('1')->from('jurnal_perkiraan as j')
                ->whereColumn('j.id_akun_perkiraan', 'a.id_akun_perkiraan'))
            ->orderBy('a.kode_perkiraan')
            ->get(['a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama']);

        $rows = $accounts->map(function ($account) use ($previousCutoff, $currentCutoff) {
            $previous = $this->balance((int) $account->id_akun_perkiraan, $previousCutoff);
            $current = $this->balance((int) $account->id_akun_perkiraan, $currentCutoff);

            return [
                'type' => $account->kode_perkiraan,
                'label' => $account->nama,
                'previous' => $previous,
                'current' => $current,
                'change' => $current - $previous,
            ];
        })->values();

        // Accounts list for modals
        $withdrawalAccountCodes = self::WITHDRAWAL_ACCOUNT_CODES;
        // Preset sesuai laporan Accurate: kas/bank penjualan, akun pendapatan,
        // serta akun biaya/pendapatan yang muncul pada laporan uang penjualan.
        $penjualanDefaultAccountCodes = ['110103', '110105', '110107', '110108', '110109', '400001', '400002', '400003', '720001', '710001', '110110', '110111', '600011-01', '710010', '710002-01', '710002-03', '720002-01', '720002-03', '720003-01', '720003-03'];

        $availableAccounts = DB::table('akun_perkiraan as a')
            ->where('a.aktif', true)
            ->orderBy('a.kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']);

        $defaultAccountIds = $availableAccounts->whereIn('kode_perkiraan', $withdrawalAccountCodes)->pluck('id_akun_perkiraan')->map(fn($id) => (int) $id)->all();
        $defaultPenjualanAccountIds = $availableAccounts->whereIn('kode_perkiraan', $penjualanDefaultAccountCodes)->pluck('id_akun_perkiraan')->map(fn($id) => (int) $id)->all();
        $userId = auth()->id();

        // 2. Laporan Penarikan Uang (load from saved setting if no query params)
        $savedPenarikan = $this->getSavedSetting('penarikan', ['faktur_penjualan', 'penerimaan_penjualan'], $defaultAccountIds, $userId);
        $hasPenarikanInput = $request->has('tipe') || $request->has('akun') || $request->has('semua_tipe');

        if ($hasPenarikanInput) {
            $allTransactionTypes = (bool) ($data['semua_tipe'] ?? false);
            $selectedTransactionTypes = collect($allTransactionTypes ? [] : ($data['tipe'] ?? ['faktur_penjualan', 'penerimaan_penjualan']))->filter(fn($type) => isset($transactionTypeOptions[$type]))->values()->all();
            $selectedAccountIds = array_key_exists('akun', $data)
                ? collect($data['akun'] ?? [])->map(fn($id) => (int) $id)->intersect($availableAccounts->pluck('id_akun_perkiraan'))->values()->all()
                : $defaultAccountIds;

            $this->saveSetting('penarikan', $selectedTransactionTypes, $allTransactionTypes, $selectedAccountIds, $userId);
        } else {
            $allTransactionTypes = $savedPenarikan['semua_tipe'];
            $selectedTransactionTypes = $savedPenarikan['types'];
            $selectedAccountIds = collect($savedPenarikan['accounts'])->map(fn($id) => (int) $id)->intersect($availableAccounts->pluck('id_akun_perkiraan'))->values()->all();
        }

        $selectedTypeCodes = collect($selectedTransactionTypes)->flatMap(fn($type) => $transactionTypeOptions[$type]['codes'])->unique()->values()->all();
        $kodeAkun = $this->kodeAkunSetting();
        $transferKeys = $this->internalTransferKeys($startDate, $currentCutoff, $kodeAkun);
        // Mode Kode Akun: semua tipe, tanpa kata; jurnal antar akun kas/bank + akun bukan pendapatan diabaikan.
        $withdrawalRows = $kodeAkun['aktif']
            ? $this->queryLedgerTable($startDate, $currentCutoff, [], $kodeAkun['kasbank'], 'penarikan_kode_akun', $transferKeys)
            : $this->queryLedgerTable($startDate, $currentCutoff, $selectedTypeCodes, $selectedAccountIds, 'penarikan');
        $withdrawalDebit = (float) $withdrawalRows->sum('debit');
        $withdrawalCredit = (float) $withdrawalRows->sum('kredit');
        $withdrawalTotal = $withdrawalDebit - $withdrawalCredit;

        // Laporan Bank Cost mengikuti filter Accurate: tiga akun biaya bank,
        // tanpa transaksi transfer/penerimaan/saldo dan tanpa akun utang usaha.
        $bankCostRows = $this->queryBankCost($startDate, $currentCutoff);
        $bankCostDebit = (float) $bankCostRows->sum('debit');
        $bankCostCredit = (float) $bankCostRows->sum('kredit');
        $bankCostTotal = (float) $bankCostRows->sum('total');
        $bankProjectRows = $this->queryBankProject($startDate, $currentCutoff);
        $bankProjectDebit = (float) $bankProjectRows->sum('debit');
        $bankProjectCredit = (float) $bankProjectRows->sum('kredit');
        $bankProjectTotal = (float) $bankProjectRows->sum('total');

        // 3. Laporan Uang Penjualan (load from saved setting if no query params)
        $savedPenjualan = $this->getSavedSetting('penjualan', ['faktur_penjualan', 'penerimaan_penjualan'], $defaultPenjualanAccountIds, $userId);
        $hasPenjualanInput = $request->has('tipe_penjualan') || $request->has('akun_penjualan') || $request->has('semua_tipe_penjualan');

        if ($hasPenjualanInput) {
            $allPenjualanTypes = (bool) ($data['semua_tipe_penjualan'] ?? false);
            $selectedPenjualanTypes = collect($allPenjualanTypes ? [] : ($data['tipe_penjualan'] ?? ['faktur_penjualan', 'penerimaan_penjualan']))->filter(fn($type) => isset($transactionTypeOptions[$type]))->values()->all();
            $selectedPenjualanAccountIds = array_key_exists('akun_penjualan', $data)
                ? collect($data['akun_penjualan'] ?? [])->map(fn($id) => (int) $id)->intersect($availableAccounts->pluck('id_akun_perkiraan'))->values()->all()
                : $defaultPenjualanAccountIds;

            $this->saveSetting('penjualan', $selectedPenjualanTypes, $allPenjualanTypes, $selectedPenjualanAccountIds, $userId);
        } else {
            $allPenjualanTypes = $savedPenjualan['semua_tipe'];
            $selectedPenjualanTypes = $savedPenjualan['types'];
            $selectedPenjualanAccountIds = collect($savedPenjualan['accounts'])->map(fn($id) => (int) $id)->intersect($availableAccounts->pluck('id_akun_perkiraan'))->values()->all();
        }

        $selectedPenjualanTypeCodes = collect($selectedPenjualanTypes)->flatMap(fn($type) => $transactionTypeOptions[$type]['codes'])->unique()->values()->all();
        $kodeAkunPenjualan = $this->kodeAkunPenjualanSetting($selectedPenjualanAccountIds);
        $penjualanRows = $kodeAkunPenjualan['aktif']
            ? $this->queryLedgerTable($startDate, $currentCutoff, [], $kodeAkunPenjualan['akun'], 'penjualan_kode_akun', $transferKeys)
            : $this->queryLedgerTable($startDate, $currentCutoff, $selectedPenjualanTypeCodes, $selectedPenjualanAccountIds, 'penjualan');
        // Urutan tampilan mengikuti laporan Accurate, bukan urutan kode akun.
        $penjualanOrder = [
            '110107', // BCA penjualan telur
            '710002-01', // Pendapatan bunga bank BCA penjualan telur
            '720002-01', // Biaya adm bank BCA penjualan telur
            '720003-01', // Biaya pajak bunga bank BCA penjualan telur
            '110105', // Bank Mandiri penjualan umum
            '710002-03', // Pendapatan bunga bank Mandiri penjualan umum
            '720002-03', // Biaya adm bank Mandiri penjualan umum
            '720003-03', // Biaya pajak bunga bank Mandiri penjualan umum
            '600011-01', // Biaya listrik
            '110108', // Kas penjualan telur - Banjarmasin
            '110109', // Kas penjualan telur - Martadah
            '110110', // Kas penjualan umum & ayam - Banjarmasin
            '110111', // Kas penjualan umum & ayam - Martadah
            '710010', // Pendapatan diluar usaha lainnya
            '400002', // Penjualan ayam
            '400001', // Penjualan telur
            '400003', // Penjualan umum
        ];
        $penjualanRows = $penjualanRows->sortBy(fn ($row) => array_search((string) $row->kode_perkiraan, $penjualanOrder, true) ?? PHP_INT_MAX)->values();
        $penjualanDebit = (float) $penjualanRows->sum('debit');
        $penjualanCredit = (float) $penjualanRows->sum('kredit');
        $penjualanTotal = $penjualanDebit - $penjualanCredit;

        return view('laporan.akhir_bulan', [
            'title' => 'Laporan Akhir Bulan',
            'startDate' => $startDate,
            'previousCutoff' => $previousCutoff,
            'currentCutoff' => $currentCutoff,
            'rows' => $rows,
            'previousTotal' => (float) $rows->sum('previous'),
            'currentTotal' => (float) $rows->sum('current'),
            'piutangBulanNota' => $this->piutangPerBulanNota($currentCutoff),
            'piutangBulanNotaCutoff' => $currentCutoff,
            'piutangBulanNotaAwal' => $this->piutangPerBulanNota($previousCutoff),
            'piutangBulanNotaAwalCutoff' => $previousCutoff,

            // Penarikan Uang
            'withdrawalRows' => $withdrawalRows,
            'withdrawalDebit' => $withdrawalDebit,
            'withdrawalCredit' => $withdrawalCredit,
            'withdrawalTotal' => $withdrawalTotal,
            'bankCostRows' => $bankCostRows,
            'bankCostDebit' => $bankCostDebit,
            'bankCostCredit' => $bankCostCredit,
            'bankCostTotal' => $bankCostTotal,
            'bankProjectRows' => $bankProjectRows,
            'bankProjectDebit' => $bankProjectDebit,
            'bankProjectCredit' => $bankProjectCredit,
            'bankProjectTotal' => $bankProjectTotal,
            'selectedTransactionTypes' => $selectedTransactionTypes,
            'allTransactionTypes' => $allTransactionTypes,
            'selectedAccountIds' => $selectedAccountIds,

            // Uang Penjualan
            'penjualanRows' => $penjualanRows,
            'penjualanDebit' => $penjualanDebit,
            'penjualanCredit' => $penjualanCredit,
            'penjualanTotal' => $penjualanTotal,
            'selectedPenjualanTypes' => $selectedPenjualanTypes,
            'allPenjualanTypes' => $allPenjualanTypes,
            'selectedPenjualanAccountIds' => $selectedPenjualanAccountIds,

            // Shared options
            'transactionTypeOptions' => $transactionTypeOptions,
            'availableAccounts' => $availableAccounts,
            'withdrawalAccounts' => $availableAccounts,

            // Keterangan pengecualian (config + tambahan via setting, tanpa ubah database)
            'penarikanExclusions' => $this->exclusionRows('penarikan'),
            'penjualanExclusions' => $this->exclusionRows('penjualan'),
            'kodeAkun' => $kodeAkun,
            'kodeAkunPenjualan' => $kodeAkunPenjualan,
            'telur' => $this->ringkasanTelur($startDate, $currentCutoff, (float) $rows->sum('previous'), (float) $rows->sum('current')),
            'kecualiPenarikanText' => implode("\n", array_map(fn($pola) => trim(str_replace('%', '', $pola)), $this->effectiveExclusions('penarikan'))),
            'kecualiPenjualanText' => implode("\n", array_map(fn($pola) => trim(str_replace('%', '', $pola)), $this->effectiveExclusions('penjualan'))),
            'kecualiBankCostText' => implode("\n", array_map(fn($pola) => trim(str_replace('%', '', $pola)), $this->effectiveExclusions('bank_cost'))),
            'kecualiBankProjectText' => implode("\n", array_map(fn($pola) => trim(str_replace('%', '', $pola)), $this->effectiveExclusions('bank_project'))),
        ]);
    }

    public function detailPenarikan(Request $request, int $akun): View
    {
        $data = $request->validate([
            'tgl1' => ['nullable', 'date_format:Y-m-d'],
            'tgl2' => ['nullable', 'date_format:Y-m-d'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'tipe' => ['nullable', 'array'],
            'tipe.*' => ['string', 'in:faktur_penjualan,penerimaan_penjualan,transfer_penjualan,jurnal_umum,lainnya'],
            'semua_tipe' => ['nullable', 'boolean'],
            'akun_filter' => ['nullable', 'array'],
            'akun_filter.*' => ['integer'],
            'tipe_penjualan' => ['nullable', 'array'],
            'tipe_penjualan.*' => ['string', 'in:faktur_penjualan,penerimaan_penjualan,transfer_penjualan,jurnal_umum,lainnya'],
            'semua_tipe_penjualan' => ['nullable', 'boolean'],
            'akun_penjualan' => ['nullable', 'array'],
            'akun_penjualan.*' => ['integer'],
            'cari' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $account = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $akun)
            ->where('aktif', true)
            ->first();
        abort_unless($account, 404);

        [$start, $end] = $this->reportPeriod($data);

        $transactionTypeOptions = $this->transactionTypeGroups();
        $userId = auth()->id();

        $savedPenarikan = $this->getSavedSetting('penarikan', ['faktur_penjualan', 'penerimaan_penjualan'], [], $userId);
        $allTransactionTypes = array_key_exists('semua_tipe', $data) ? (bool) $data['semua_tipe'] : $savedPenarikan['semua_tipe'];
        $selectedTransactionTypes = array_key_exists('tipe', $data)
            ? collect($allTransactionTypes ? [] : $data['tipe'])->filter(fn($type) => isset($transactionTypeOptions[$type]))->values()->all()
            : $savedPenarikan['types'];

        $selectedTypeCodes = collect($selectedTransactionTypes)->flatMap(fn($type) => $transactionTypeOptions[$type]['codes'])->unique()->values()->all();

        $penarikanExclusions = $this->effectiveExclusions('penarikan');
        $transferKeys = [];
        $kodeAkun = $this->kodeAkunSetting();
        if ($kodeAkun['aktif']) {
            $selectedTypeCodes = [];
            $penarikanExclusions = [];
            $transferKeys = $this->internalTransferKeys($start, $end, $kodeAkun);
        }

        $query = DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('i.status', 'aktif')
            ->where('j.id_akun_perkiraan', $account->id_akun_perkiraan)
            ->whereBetween('j.tanggal', [$start->toDateString(), $end->toDateString()])
            ->when($selectedTypeCodes !== [], fn($query) => $query->whereIn('j.tipe_transaksi', $selectedTypeCodes))
            ->when($penarikanExclusions !== [], function ($query) use ($penarikanExclusions) {
                $query->where(function ($q) use ($penarikanExclusions) {
                    $q->whereNull('j.deskripsi')
                        ->orWhere(function ($w) use ($penarikanExclusions) {
                            foreach ($penarikanExclusions as $pattern) {
                                $w->where('j.deskripsi', 'not like', $pattern);
                            }
                        });
                });
            })
            ->when($transferKeys !== [], fn($query) => $query->whereNotIn(DB::raw("CONCAT(j.id_impor_jurnal_perkiraan, '|', j.nomor_transaksi)"), $transferKeys))
            ->when(trim((string) ($data['cari'] ?? '')), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('j.nomor_transaksi', 'like', "%{$search}%")
                        ->orWhere('j.tipe_transaksi', 'like', "%{$search}%")
                        ->orWhere('j.deskripsi', 'like', "%{$search}%");
                });
            });

        $totals = (clone $query)->selectRaw('COALESCE(SUM(j.debit),0) debit, COALESCE(SUM(j.kredit),0) kredit')->first();
        $details = $query->select('j.tanggal', 'j.nomor_transaksi', 'j.tipe_transaksi', 'j.deskripsi', 'j.debit', 'j.kredit')
            ->orderBy('j.tanggal')->orderBy('j.nomor_transaksi')->orderBy('j.urutan_detail')
            ->paginate($data['per_page'] ?? 50)->withQueryString();

        $savedPenjualan = $this->getSavedSetting('penjualan', ['faktur_penjualan', 'penerimaan_penjualan'], [], $userId);

        return view('laporan.akhir_bulan_penarikan_detail', [
            'title' => 'Detail Penarikan Uang',
            'account' => $account,
            'start' => $start,
            'end' => $end,
            'details' => $details,
            'debitTotal' => (float) $totals->debit,
            'creditTotal' => (float) $totals->kredit,
            'withdrawalTotal' => (float) $totals->debit - (float) $totals->kredit,
            'search' => trim((string) ($data['cari'] ?? '')),
            'transactionTypeOptions' => $transactionTypeOptions,
            'selectedTransactionTypes' => $selectedTransactionTypes,
            'allTransactionTypes' => $allTransactionTypes,
            'selectedAccountIds' => collect($data['akun_filter'] ?? $savedPenarikan['accounts'])->map(fn($id) => (int) $id)->values()->all(),
            'selectedPenjualanTypes' => $data['tipe_penjualan'] ?? $savedPenjualan['types'],
            'allPenjualanTypes' => array_key_exists('semua_tipe_penjualan', $data) ? (bool) $data['semua_tipe_penjualan'] : $savedPenjualan['semua_tipe'] ?? false,
            'selectedPenjualanAccountIds' => $data['akun_penjualan'] ?? $savedPenjualan['accounts'],
        ]);
    }

    public function detailPenjualan(Request $request, int $akun): View
    {
        $data = $request->validate([
            'tgl1' => ['nullable', 'date_format:Y-m-d'],
            'tgl2' => ['nullable', 'date_format:Y-m-d'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'tipe' => ['nullable', 'array'],
            'tipe.*' => ['string', 'in:faktur_penjualan,penerimaan_penjualan,transfer_penjualan,jurnal_umum,lainnya'],
            'semua_tipe' => ['nullable', 'boolean'],
            'akun_filter' => ['nullable', 'array'],
            'akun_filter.*' => ['integer'],
            'tipe_penjualan' => ['nullable', 'array'],
            'tipe_penjualan.*' => ['string', 'in:faktur_penjualan,penerimaan_penjualan,transfer_penjualan,jurnal_umum,lainnya'],
            'semua_tipe_penjualan' => ['nullable', 'boolean'],
            'akun_penjualan' => ['nullable', 'array'],
            'akun_penjualan.*' => ['integer'],
            'cari' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $account = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $akun)
            ->where('aktif', true)
            ->first();
        abort_unless($account, 404);

        [$start, $end] = $this->reportPeriod($data);

        $transactionTypeOptions = $this->transactionTypeGroups();
        $userId = auth()->id();

        $savedPenjualan = $this->getSavedSetting('penjualan', ['faktur_penjualan', 'penerimaan_penjualan'], [], $userId);
        $allPenjualanTypes = array_key_exists('semua_tipe_penjualan', $data) ? (bool) $data['semua_tipe_penjualan'] : $savedPenjualan['semua_tipe'];
        $selectedPenjualanTypes = array_key_exists('tipe_penjualan', $data)
            ? collect($allPenjualanTypes ? [] : $data['tipe_penjualan'])->filter(fn($type) => isset($transactionTypeOptions[$type]))->values()->all()
            : $savedPenjualan['types'];

        $selectedPenjualanTypeCodes = collect($selectedPenjualanTypes)->flatMap(fn($type) => $transactionTypeOptions[$type]['codes'])->unique()->values()->all();

        $exclusions = $this->effectiveExclusions('penjualan');
        $transferKeys = [];
        if ($this->kodeAkunPenjualanSetting([])['aktif']) {
            $selectedPenjualanTypeCodes = [];
            $exclusions = [];
            $transferKeys = $this->internalTransferKeys($start, $end, $this->kodeAkunSetting());
        }

        $query = DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('i.status', 'aktif')
            ->where('j.id_akun_perkiraan', $account->id_akun_perkiraan)
            ->whereBetween('j.tanggal', [$start->toDateString(), $end->toDateString()])
            ->when($selectedPenjualanTypeCodes !== [], fn($query) => $query->whereIn('j.tipe_transaksi', $selectedPenjualanTypeCodes))
            ->when($transferKeys !== [], fn($query) => $query->whereNotIn(DB::raw("CONCAT(j.id_impor_jurnal_perkiraan, '|', j.nomor_transaksi)"), $transferKeys))
            ->when($exclusions !== [], fn($query) => $query->where(function ($q) use ($exclusions) {
                            $q->whereNull('j.deskripsi')
                            ->orWhere(function ($w) use ($exclusions) {
                                foreach ($exclusions as $pattern) {
                                    $w->where('j.deskripsi', 'not like', $pattern);
                                }
                            });
            }))
            ->when(trim((string) ($data['cari'] ?? '')), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('j.nomor_transaksi', 'like', "%{$search}%")
                        ->orWhere('j.tipe_transaksi', 'like', "%{$search}%")
                        ->orWhere('j.deskripsi', 'like', "%{$search}%");
                });
            });

        $totals = (clone $query)->selectRaw('COALESCE(SUM(j.debit),0) debit, COALESCE(SUM(j.kredit),0) kredit')->first();
        $details = $query->select('j.tanggal', 'j.nomor_transaksi', 'j.tipe_transaksi', 'j.deskripsi', 'j.debit', 'j.kredit')
            ->orderBy('j.tanggal')->orderBy('j.nomor_transaksi')->orderBy('j.urutan_detail')
            ->paginate($data['per_page'] ?? 50)->withQueryString();

        $savedPenarikan = $this->getSavedSetting('penarikan', ['faktur_penjualan', 'penerimaan_penjualan'], [], $userId);

        return view('laporan.akhir_bulan_penjualan_detail', [
            'title' => 'Detail Uang Penjualan',
            'account' => $account,
            'start' => $start,
            'end' => $end,
            'details' => $details,
            'debitTotal' => (float) $totals->debit,
            'creditTotal' => (float) $totals->kredit,
            'penjualanTotal' => (float) $totals->debit - (float) $totals->kredit,
            'search' => trim((string) ($data['cari'] ?? '')),
            'transactionTypeOptions' => $transactionTypeOptions,
            'selectedTransactionTypes' => $data['tipe'] ?? $savedPenarikan['types'],
            'allTransactionTypes' => array_key_exists('semua_tipe', $data) ? (bool) $data['semua_tipe'] : $savedPenarikan['semua_tipe'],
            'selectedAccountIds' => $data['akun_filter'] ?? $savedPenarikan['accounts'],
            'selectedPenjualanTypes' => $selectedPenjualanTypes,
            'allPenjualanTypes' => $allPenjualanTypes,
            'selectedPenjualanAccountIds' => collect($data['akun_penjualan'] ?? $savedPenjualan['accounts'])->map(fn($id) => (int) $id)->values()->all(),
        ]);
    }

    public function saveExclusions(Request $request)
    {
        $data = $request->validate([
            'kecuali_penarikan' => ['nullable', 'string', 'max:2000'],
            'kecuali_penjualan' => ['nullable', 'string', 'max:2000'],
            'kecuali_bank_cost' => ['nullable', 'string', 'max:2000'],
            'kecuali_bank_project' => ['nullable', 'string', 'max:2000'],
        ]);

        // Pertahankan setting lain di file yang sama (mis. mode kode akun).
        $overrides = $this->readOverrideFile();
        // Hanya bagian yang dikirim yang ditulis ulang, supaya form lain tidak menghapus pengecualiannya.
        $bagian = ['penarikan' => 'kecuali_penarikan', 'penjualan' => 'kecuali_penjualan', 'bank_cost' => 'kecuali_bank_cost', 'bank_project' => 'kecuali_bank_project'];
        foreach ($bagian as $section => $field) {
            if (! $request->has($field)) {
                continue;
            }
            $raw = $data[$field] ?? null;
            $rows = [];
            foreach (preg_split('/\r\n|\r|\n/', (string) $raw) as $line) {
                // Bersihkan % bila diketik: semua kata diperlakukan sebagai "mengandung kata".
                $line = trim(str_replace('%', '', (string) $line));
                if ($line === '') {
                    continue;
                }
                $pattern = "%{$line}%";
                if (mb_strlen($pattern) > 80) {
                    $pattern = mb_substr($pattern, 0, 80);
                }
                $rows[] = ['pola' => $pattern, 'keterangan' => 'Tambahan via setting laporan'];
                if (count($rows) >= 30) {
                    break;
                }
            }
            $overrides[$section] = $rows;
        }

        @file_put_contents(
            $this->exclusionOverridePath(),
            json_encode($overrides, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('sukses', 'Kata yang dikecualikan berhasil disimpan.');
    }

    public function saveKodeAkun(Request $request)
    {
        $data = $request->validate([
            'bagian' => ['nullable', 'in:penarikan,penjualan'],
            'aktif' => ['nullable', 'boolean'],
            'kasbank' => ['nullable', 'array'],
            'kasbank.*' => ['integer'],
            'bukan_pendapatan' => ['nullable', 'array'],
            'bukan_pendapatan.*' => ['integer'],
            'akun' => ['nullable', 'array'],
            'akun.*' => ['integer'],
        ]);

        $overrides = $this->readOverrideFile();
        if (($data['bagian'] ?? 'penarikan') === 'penjualan') {
            $overrides['penjualan_kode_akun'] = [
                'aktif' => (bool) ($data['aktif'] ?? false),
                'akun' => array_map('intval', $data['akun'] ?? []),
            ];
        } else {
            $overrides['penarikan_kode_akun'] = [
                'aktif' => (bool) ($data['aktif'] ?? false),
                'kasbank' => array_map('intval', $data['kasbank'] ?? []),
                'akun' => array_map('intval', $data['bukan_pendapatan'] ?? []),
            ];
        }
        @file_put_contents($this->exclusionOverridePath(), json_encode($overrides, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return back()->with('sukses', 'Setting kode akun berhasil disimpan.');
    }

    private function exclusionOverridePath(): string
    {
        return storage_path('app/laporan_akhir_bulan_kecuali.json');
    }

    private function exclusionOverrideRows(string $section): ?array
    {
        $path = $this->exclusionOverridePath();
        if (! is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        if (! is_array($decoded) || ! isset($decoded[$section]) || ! is_array($decoded[$section])) {
            return null;
        }

        return collect($decoded[$section])
            ->filter(fn($row) => is_array($row) && isset($row['pola']) && trim((string) $row['pola']) !== '')
            ->map(fn($row) => [
                'pola' => trim((string) $row['pola']),
                'keterangan' => trim((string) ($row['keterangan'] ?? 'Tambahan via setting laporan')),
            ])
            ->values()->all();
    }

    private function exclusionRows(string $section): array
    {
        return $this->exclusionOverrideRows($section)
            ?? collect(config("laporan_akhir_bulan.{$section}_deskripsi_kecuali", []))
                ->filter(fn($row) => is_array($row) && isset($row['pola']))
                ->map(fn($row) => ['pola' => $row['pola'], 'keterangan' => $row['keterangan'] ?? ''])
                ->values()->all();
    }

    private function effectiveExclusions(string $section): array
    {
        return collect($this->exclusionRows($section))->pluck('pola')->filter()->values()->all();
    }

    private function readOverrideFile(): array
    {
        $path = $this->exclusionOverridePath();
        $decoded = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function kodeAkunSetting(): array
    {
        $saved = $this->readOverrideFile()['penarikan_kode_akun'] ?? null;
        if (! is_array($saved)) {
            // Default: aktif, akun kas/bank penarikan + Kas Besar & Hutang Pak Charles (hasil sama dgn mode kata Jun–Okt 2026).
            $saved = [
                'aktif' => true,
                'kasbank' => DB::table('akun_perkiraan')->whereIn('kode_perkiraan', self::WITHDRAWAL_ACCOUNT_CODES)->pluck('id_akun_perkiraan')->all(),
                'akun' => DB::table('akun_perkiraan')->whereIn('kode_perkiraan', ['110112', '220102'])->pluck('id_akun_perkiraan')->all(),
            ];
        }

        return [
            'aktif' => (bool) ($saved['aktif'] ?? false),
            'kasbank' => array_values(array_map('intval', (array) ($saved['kasbank'] ?? []))),
            'akun' => array_values(array_map('intval', (array) ($saved['akun'] ?? []))),
        ];
    }

    // Uang Penjualan mode Kode Akun: akun yang ditampilkan; transfer internal pakai daftar akun di gear Kode Akun Penarikan.
    private function kodeAkunPenjualanSetting(array $defaultAkun): array
    {
        $saved = $this->readOverrideFile()['penjualan_kode_akun'] ?? ['aktif' => true, 'akun' => $defaultAkun];

        return [
            'aktif' => (bool) ($saved['aktif'] ?? false),
            'akun' => array_values(array_map('intval', (array) ($saved['akun'] ?? []))),
        ];
    }

    // Jurnal yang semua barisnya hanya di akun kas/bank + akun bukan pendapatan = pindah uang internal, bukan pendapatan.
    private function internalTransferKeys(Carbon $start, Carbon $end, array $kodeAkun): array
    {
        if ($kodeAkun['kasbank'] === []) {
            return [];
        }
        $ids = implode(',', array_unique(array_merge($kodeAkun['kasbank'], $kodeAkun['akun'])));

        return DB::table('jurnal_perkiraan')
            ->whereBetween('tanggal', [$start->toDateString(), $end->toDateString()])
            ->groupBy('id_impor_jurnal_perkiraan', 'nomor_transaksi')
            ->havingRaw("SUM(id_akun_perkiraan NOT IN ({$ids})) = 0 AND COUNT(DISTINCT id_akun_perkiraan) > 1")
            ->selectRaw("CONCAT(id_impor_jurnal_perkiraan, '|', nomor_transaksi) as kunci")
            ->pluck('kunci')
            ->all();
    }

    private function reportPeriod(array $data): array
    {
        // Keep older month/year bookmarks working; explicit dates take precedence.
        $legacyStart = Carbon::create((int) ($data['tahun'] ?? now()->year), (int) ($data['bulan'] ?? now()->month), 1)->startOfDay();
        $defaultEnd = $legacyStart->isSameMonth(now()) ? now() : $legacyStart->copy()->endOfMonth();
        $start = Carbon::parse($data['tgl1'] ?? $legacyStart->toDateString())->startOfDay();
        $end = Carbon::parse($data['tgl2'] ?? $defaultEnd->toDateString())->endOfDay();
        if ($end->lt($start)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'tgl2' => 'Sampai tanggal harus sama atau setelah dari tanggal.',
            ]);
        }

        return [$start, $end];
    }

    private function getSavedSetting(string $kategori, array $defaultTypes, array $defaultAccountIds, ?int $userId): array
    {
        $setting = DB::table('laporan_akhir_bulan_setting')
            ->where('kategori', $kategori)
            ->where(function ($q) use ($userId) {
                if ($userId) {
                    $q->where('id_user', $userId)->orWhereNull('id_user');
                } else {
                    $q->whereNull('id_user');
                }
            })
            ->orderByDesc('id_user')
            ->first();

        if (! $setting) {
            return [
                'types' => $defaultTypes,
                'semua_tipe' => false,
                'accounts' => $defaultAccountIds,
            ];
        }

        return [
            'types' => $setting->tipe_transaksi ? json_decode($setting->tipe_transaksi, true) : $defaultTypes,
            'semua_tipe' => (bool) $setting->semua_tipe,
            'accounts' => $setting->akun_ids ? json_decode($setting->akun_ids, true) : $defaultAccountIds,
        ];
    }

    private function saveSetting(string $kategori, array $types, bool $semuaTipe, array $accountIds, ?int $userId): void
    {
        $exists = DB::table('laporan_akhir_bulan_setting')
            ->where('kategori', $kategori)
            ->where('id_user', $userId)
            ->first();

        if ($exists) {
            DB::table('laporan_akhir_bulan_setting')
                ->where('id', $exists->id)
                ->update([
                    'tipe_transaksi' => json_encode($types),
                    'semua_tipe' => $semuaTipe,
                    'akun_ids' => json_encode($accountIds),
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('laporan_akhir_bulan_setting')->insert([
                'id_user' => $userId,
                'kategori' => $kategori,
                'tipe_transaksi' => json_encode($types),
                'semua_tipe' => $semuaTipe,
                'akun_ids' => json_encode($accountIds),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function queryLedgerTable(Carbon $startDate, Carbon $currentCutoff, array $selectedTypeCodes, array $selectedAccountIds, string $exclusionKey = 'penjualan', array $transferKeys = [])
    {
        // Exclude balance sheet / internal counterpart accounts that are not part of sales/deposit report:
        // Piutang (110301), Persediaan (1104xx), HPP (5101xx), Kas Kecil (110102), Biaya Adm Bank (720002xx)
        $excludedCodes = ['110301', '110401', '110402', '110405', '5101-01', '5101-02', '720002-01', '720002-03', '110102'];

        return DB::table('akun_perkiraan as a')
            ->leftJoin('jurnal_perkiraan as j', function ($join) use ($startDate, $currentCutoff, $selectedTypeCodes, $exclusionKey, $transferKeys) {
                $join->on('j.id_akun_perkiraan', '=', 'a.id_akun_perkiraan')
                    ->whereBetween('j.tanggal', [
                        $startDate->toDateString(),
                        $currentCutoff->toDateString(),
                    ]);
                if ($selectedTypeCodes !== []) {
                    $join->whereIn('j.tipe_transaksi', $selectedTypeCodes);
                }
                $exclusions = $this->effectiveExclusions($exclusionKey);
                if ($exclusions !== []) {
                    $join->where(function ($q) use ($exclusions) {
                        $q->whereNull('j.deskripsi')
                            ->orWhere(function ($w) use ($exclusions) {
                                foreach ($exclusions as $pattern) {
                                    $w->where('j.deskripsi', 'not like', $pattern);
                                }
                            });
                    });
                }
                if ($transferKeys !== []) {
                    $join->whereNotIn(DB::raw("CONCAT(j.id_impor_jurnal_perkiraan, '|', j.nomor_transaksi)"), $transferKeys);
                }
            })
            ->leftJoin('impor_jurnal_perkiraan as i', function ($join) {
                $join->on('i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
                    ->where('i.status', '=', 'aktif');
            })
            ->whereIn('a.id_akun_perkiraan', $selectedAccountIds)
            ->whereNotIn('a.kode_perkiraan', $excludedCodes)
            ->groupBy('a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama')
            ->orderBy('a.kode_perkiraan', 'asc')
            ->select('a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama')
            ->selectRaw('COALESCE(SUM(CASE WHEN i.id_impor_jurnal_perkiraan IS NOT NULL THEN j.debit ELSE 0 END), 0) as debit')
            ->selectRaw('COALESCE(SUM(CASE WHEN i.id_impor_jurnal_perkiraan IS NOT NULL THEN j.kredit ELSE 0 END), 0) as kredit')
            ->get()
            ->map(function ($row) {
                $row->debit = (float) $row->debit;
                $row->kredit = (float) $row->kredit;
                $row->total = $row->debit - $row->kredit;
                return $row;
            })
            ->filter(function ($row) {
                return $row->debit != 0 || $row->kredit != 0;
            })
            ->values();
    }

    private function queryBankCost(Carbon $startDate, Carbon $currentCutoff)
    {
        return $this->querySaldoBank(['110102', '110113', '210101'], $startDate, $currentCutoff, true, $this->effectiveExclusions('bank_cost'));
    }

    private function queryBankProject(Carbon $startDate, Carbon $currentCutoff)
    {
        return $this->querySaldoBank(['110101', '110114'], $startDate, $currentCutoff, false, $this->effectiveExclusions('bank_project'));
    }

    // Saldo = rumus buku besar: semua jurnal aktif SUM(debit - kredit) kumulatif s/d cutoff; debit/kredit = mutasi periode.
    // $kecuali: jurnal yang keterangannya cocok pola tidak dihitung di mutasi debit/kredit saja; saldo tetap dari semua jurnal (= buku besar).
    private function querySaldoBank(array $kode, Carbon $startDate, Carbon $currentCutoff, bool $tanpaUtangUsaha = false, array $kecuali = [])
    {
        $from = $startDate->toDateString();
        $tanpaKecuali = $kecuali === [] ? '1=1' : '(j.deskripsi IS NULL OR ('.implode(' AND ', array_fill(0, count($kecuali), 'j.deskripsi NOT LIKE ?')).'))';
        $bindKecuali = $kecuali;

        return DB::table('akun_perkiraan as a')
            ->join('jurnal_perkiraan as j', 'j.id_akun_perkiraan', '=', 'a.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as i', function ($join) {
                $join->on('i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')->where('i.status', 'aktif');
            })
            ->whereIn('a.kode_perkiraan', $kode)
            ->when($tanpaUtangUsaha, fn ($q) => $q->where('a.nama', 'not like', '%Utang usaha%'))
            ->where('j.tanggal', '<=', $currentCutoff->toDateString())
            ->select('a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama')
            ->selectRaw("COALESCE(SUM(CASE WHEN j.tanggal >= ? AND {$tanpaKecuali} THEN j.debit ELSE 0 END),0) debit, COALESCE(SUM(CASE WHEN j.tanggal >= ? AND {$tanpaKecuali} THEN j.kredit ELSE 0 END),0) kredit, COALESCE(SUM(j.debit - j.kredit),0) saldo", [$from, ...$bindKecuali, $from, ...$bindKecuali])
            ->groupBy('a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama')
            ->orderBy('a.kode_perkiraan')->get()
            ->map(function ($row) { $row->debit = (float) $row->debit; $row->kredit = (float) $row->kredit; $row->total = (float) $row->saldo; return $row; })
            ->filter(fn ($row) => $row->debit != 0 || $row->kredit != 0 || round($row->total, 2) != 0)->values();
    }

    // Ringkasan telur format laporan kepala akunting: stok kg, penjualan, cash in flow, HPP & modal per kg.
    // Setiap angka memakai query yang sama dengan halaman detail (detailTelur) agar bisa ditelusuri.
    private function ringkasanTelur(Carbon $start, Carbon $end, float $piutangAwal = 0, float $piutangAkhir = 0): array
    {
        $from = $start->toDateString();
        $to = $end->toDateString();

        $produksi = (float) $this->produksiTelurQuery($from, $to)->sum('s.kg');
        $penjualan = $this->invoiceTelurQuery($from, $to)
            ->groupBy('p.id_produk_telur', 'p.nm_telur')->orderBy('p.id_produk_telur')
            // Nota dengan kg_jual 0 (Ceplok per pcs) tidak punya kg untuk harga/kg, jadi rupiahnya juga tidak dihitung.
            ->selectRaw("p.id_produk_telur, p.nm_telur, SUM(i.kg_jual) as kg, SUM(CASE WHEN i.kg_jual > 0 THEN i.total_rp ELSE 0 END) as rp, SUM(CASE WHEN i.tipe = 'pcs' THEN i.pcs ELSE 0 END) as pcs, SUM(CASE WHEN i.tipe = 'pcs' THEN i.total_rp ELSE 0 END) as rp_pcs, SUM(CASE WHEN i.tipe = 'kg' THEN 1 ELSE 0 END) as n_kg")->get()
            ->filter(fn ($row) => (float) $row->kg != 0)->values();

        $perAkunKasBank = fn ($query) => $query
            ->groupBy('a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama')->orderBy('a.kode_perkiraan')
            ->selectRaw("a.id_akun_perkiraan, a.kode_perkiraan, a.nama, a.nama LIKE 'Kas%' as kas, SUM(j.debit - j.kredit) as total")->get()
            ->filter(fn ($row) => (float) $row->total != 0)->values();
        $tunai = $perAkunKasBank($this->telurJurnalQuery('tunai', $from, $to));
        $penerimaan = $perAkunKasBank($this->telurJurnalQuery('penerimaan', $from, $to));
        $piutang = (float) $this->telurJurnalQuery('piutang', $from, $to)->sum(DB::raw('j.debit - j.kredit'));
        $pelunasanPiutang = (float) $this->telurJurnalQuery('pelunasan_piutang', $from, $to)->sum(DB::raw('j.kredit - j.debit'));

        $hpp = (float) $this->telurJurnalQuery('hpp', $from, $to)->sum(DB::raw('j.debit - j.kredit'));
        $operasional = (float) $this->telurJurnalQuery('operasional', $from, $to)->sum(DB::raw('j.debit - j.kredit'));
        $hppAkun = $this->akunTelur('hpp', $from, $to);
        $operasionalAkun = $this->akunTelur('operasional', $from, $to);
        $penyusutan = (float) $this->telurJurnalQuery('penyusutan', $from, $to)->sum(DB::raw('j.debit - j.kredit'));
        $biayaTanpaSusut = $hpp + $operasional;

        $saldoAwal = (float) $this->stokTelurRows($start->copy()->subDay()->toDateString())->sum('kg');
        $saldoAkhir = (float) $this->stokTelurRows($to)->sum('kg');
        $totalJual = (float) $penjualan->sum('kg');
        $cash = (float) $tunai->filter(fn ($row) => (int) $row->kas === 1)->sum('total');
        $bank = (float) $tunai->filter(fn ($row) => (int) $row->kas !== 1)->sum('total');
        $penerimaanTotal = (float) $penerimaan->sum('total');

        $kgBersih = (float) $penjualan->sum('kg');

        return [
            'saldo_awal' => $saldoAwal,
            'produksi' => $produksi,
            'penjualan' => $penjualan,
            'total_jual' => $totalJual,
            // Selisih opname, transfer, dan koreksi stok supaya saldo akhir = stok sistem.
            'penyesuaian' => $saldoAkhir - ($saldoAwal + $produksi - $totalJual),
            'saldo_akhir' => $saldoAkhir,
            'tunai' => $tunai,
            'cash' => $cash,
            'bank' => $bank,
            'piutang' => $piutang,
            // Rekonsiliasi ke card: bon ayam & umum (dan lainnya) = mutasi card - bon telur + pelunasan telur.
            'piutang_awal' => $piutangAwal,
            'piutang_lain' => ($piutangAkhir - $piutangAwal) - $piutang + $pelunasanPiutang,
            'pelunasan_piutang' => $pelunasanPiutang,
            'piutang_akhir' => $piutangAkhir,
            'total_penjualan' => $cash + $bank + $piutang,
            'penerimaan' => $penerimaan,
            'penerimaan_piutang' => $penerimaanTotal,
            'cash_in_flow' => $cash + $bank + $penerimaanTotal,
            'rp_jual' => (float) $penjualan->sum('rp'),
            'harga_rata' => $kgBersih > 0 ? (float) $penjualan->sum('rp') / $kgBersih : 0,
            'hpp' => $hpp,
            'hpp_akun' => $hppAkun,
            'hpp_kg' => $produksi > 0 ? $hpp / $produksi : 0,
            'operasional' => $operasional,
            'operasional_akun' => $operasionalAkun,
            'biaya' => $biayaTanpaSusut,
            'penyusutan' => $penyusutan,
            'modal_kg' => $produksi > 0 ? $biayaTanpaSusut / $produksi : 0,
            'modal_kg_susut' => $produksi > 0 ? ($biayaTanpaSusut + $penyusutan) / $produksi : 0,
        ];
    }

    public function detailTelur(Request $request, string $jenis): View
    {
        $data = $request->validate([
            'tgl1' => ['required', 'date_format:Y-m-d'],
            'tgl2' => ['required', 'date_format:Y-m-d', 'after_or_equal:tgl1'],
            'akun' => ['nullable', 'integer'],
            'telur' => ['nullable', 'integer'],
        ]);
        $from = $data['tgl1'];
        $to = $data['tgl2'];
        $akun = $data['akun'] ?? null;
        $telur = $data['telur'] ?? null;

        $kolomJurnal = [['Tanggal', false], ['No Transaksi', false], ['Keterangan', false], ['Akun', false], ['Nominal (Debit - Kredit)', true]];
        $barisJurnal = fn ($query) => $query->when($akun, fn ($q) => $q->where('a.id_akun_perkiraan', $akun))
            ->orderBy('j.tanggal')->orderBy('j.nomor_transaksi')
            ->get(['j.tanggal', 'j.nomor_transaksi', 'j.deskripsi', 'a.kode_perkiraan', 'a.nama', 'j.debit', 'j.kredit'])
            ->map(fn ($r) => ['cells' => [$r->tanggal, $r->nomor_transaksi, $r->deskripsi, $r->kode_perkiraan . ' - ' . $r->nama, (float) $r->debit - (float) $r->kredit]]);
        $kolomAkun = [['Kode Akun', false], ['Nama Akun', false], ['Total (Debit - Kredit)', true]];
        $barisAkun = fn ($query) => $query->groupBy('a.id_akun_perkiraan', 'a.kode_perkiraan', 'a.nama')->orderBy('a.kode_perkiraan')
            ->selectRaw('a.id_akun_perkiraan, a.kode_perkiraan, a.nama, SUM(j.debit - j.kredit) as total')->get()
            ->map(fn ($r) => ['link' => ['jenis' => 'akun', 'akun' => $r->id_akun_perkiraan], 'cells' => [$r->kode_perkiraan, $r->nama, (float) $r->total]]);
        $sumberJurnal = 'jurnal_perkiraan (batch jurnal aktif)';
        $namaAkun = $akun ? DB::table('akun_perkiraan')->where('id_akun_perkiraan', $akun)->first(['kode_perkiraan', 'nama']) : null;

        if (in_array($jenis, ['stok_awal', 'stok_akhir'], true)) {
            $tanggal = $jenis === 'stok_awal' ? Carbon::parse($from)->subDay()->toDateString() : $to;
            [$judul, $sumber, $kolom, $baris] = [
                ($jenis === 'stok_awal' ? 'Opening Bal' : 'Closing Bal') . ' Telur per ' . Carbon::parse($tanggal)->translatedFormat('d F Y'),
                'stok_telur: stok fisik opname terakhir per gudang & jenis telur + semua mutasi sesudah tanggal opname tersebut',
                [['Gudang', false], ['Jenis Telur', false], ['Opname Terakhir', false], ['Kg', true]],
                $this->stokTelurRows($tanggal)->map(fn ($r) => ['cells' => [$r->nm_gudang, $r->nm_telur, $r->tgl_opname ?? '-', (float) $r->kg]]),
            ];
        } else {
            [$judul, $sumber, $kolom, $baris] = match ($jenis) {
                'produksi' => [
                    'Produksi Telur Ayam',
                    'stok_telur: telur masuk dari kandang (id_kandang > 0)',
                    [['Tanggal', false], ['Kandang', false], ['Pcs', true], ['Kg', true]],
                    $this->produksiTelurQuery($from, $to)->leftJoin('kandang as k', 'k.id_kandang', '=', 's.id_kandang')
                        ->groupBy('s.tgl', 's.id_kandang', 'k.nm_kandang')->orderBy('s.tgl')->orderBy('k.nm_kandang')
                        ->selectRaw('s.tgl, k.nm_kandang, SUM(s.pcs) as pcs, SUM(s.kg) as kg')->get()
                        ->map(fn ($r) => ['cells' => [$r->tgl, $r->nm_kandang ?? '-', (float) $r->pcs, (float) $r->kg]]),
                ],
                'jual' => [
                    'Penjualan Telur' . ($telur ? ' ' . DB::table('telur_produk')->where('id_produk_telur', $telur)->value('nm_telur') : ''),
                    'invoice_telur: nota tidak void, lokasi selain opname',
                    [['Tanggal', false], ['No Nota', false], ['Customer', false], ['Jenis', false], ['Lokasi', false], ['Kg', true], ['Rupiah', true]],
                    $this->invoiceTelurQuery($from, $to)->when($telur, fn ($q) => $q->where('i.id_produk', $telur))
                        ->orderBy('i.tgl')->orderBy('i.no_nota')
                        ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                        ->get(['i.tgl', 'i.no_nota', DB::raw('COALESCE(c.nm_customer, i.customer) as customer'), 'p.nm_telur', 'i.lokasi', 'i.kg_jual', 'i.total_rp'])
                        ->map(fn ($r) => ['cells' => [$r->tgl, $r->no_nota, $r->customer, $r->nm_telur, strtoupper($r->lokasi), (float) $r->kg_jual, (float) $r->total_rp], 'nota' => $r->no_nota, 'lokasi' => $r->lokasi]),
                ],
                'penyesuaian' => [
                    'Penyesuaian Stok (Opname)',
                    'stok_telur jenis Opname. Penyesuaian di ringkasan = Closing Bal - (Opening Bal + Produksi - Penjualan). Baris opname = selisih fisik vs sistem; baris "Selisih lain" = sisanya (faktur vs mutasi stok), sehingga total = angka penyesuaian di ringkasan',
                    [['Tanggal', false], ['Gudang', false], ['Jenis Telur', false], ['No Opname', false], ['Kg Fisik', true], ['Kg Selisih', true]],
                    (function () use ($from, $to) {
                        $opname = DB::table('stok_telur as s')->join('gudang_telur as g', 'g.id_gudang_telur', '=', 's.id_gudang')
                            ->join('telur_produk as p', 'p.id_produk_telur', '=', 's.id_telur')
                            ->where('s.jenis', 'Opname')->whereBetween('s.tgl', [$from, $to])->orderBy('s.tgl')
                            ->get(['s.tgl', 'g.nm_gudang', 'p.nm_telur', 's.nota_transfer', 's.kg', 's.kg_selisih'])
                            ->map(fn ($r) => ['cells' => [$r->tgl, $r->nm_gudang, $r->nm_telur, $r->nota_transfer, (float) $r->kg, (float) $r->kg_selisih]]);
                        $sisa = $this->ringkasanTelur(Carbon::parse($from), Carbon::parse($to))['penyesuaian'] - $opname->sum(fn ($r) => $r['cells'][5]);

                        return $opname->push(['cells' => [$to, 'Semua gudang', 'Semua jenis', 'Selisih lain (faktur vs stok)', 0, round($sisa, 2)]]);
                    })(),
                ],
                'tunai' => ['Penjualan Tunai Telur (langsung masuk kas/bank)', $sumberJurnal . ', tipe Penjualan Telur, akun kas/bank', $kolomJurnal, $barisJurnal($this->telurJurnalQuery('tunai', $from, $to))],
                'piutang' => ['Penjualan A/R (Piutang) Telur', $sumberJurnal . ', tipe Penjualan Telur, akun piutang', $kolomJurnal, $barisJurnal($this->telurJurnalQuery('piutang', $from, $to))],
                'penerimaan' => ['Penerimaan A/R (Pelunasan Piutang Telur)', $sumberJurnal . ', tipe Pelunasan Piutang Telur, uang masuk ke akun kas/bank', $kolomJurnal, $barisJurnal($this->telurJurnalQuery('penerimaan', $from, $to))],
                'hpp' => ['HPP Telur per Akun', $sumberJurnal . ', akun 5101 (Biaya Pokok Penjualan Telur)', $kolomAkun, $barisAkun($this->telurJurnalQuery('hpp', $from, $to))],
                'operasional' => ['Biaya Operasional per Akun', $sumberJurnal . ', akun biaya (EXPS), tanpa penyusutan 600040 dan 5101', $kolomAkun, $barisAkun($this->telurJurnalQuery('operasional', $from, $to))],
                'penyusutan' => ['Penyusutan Aktiva per Akun', $sumberJurnal . ', akun 600040 (Biaya Penyusutan)', $kolomAkun, $barisAkun($this->telurJurnalQuery('penyusutan', $from, $to))],
                'akun' => [
                    'Jurnal Akun ' . ($namaAkun ? $namaAkun->kode_perkiraan . ' - ' . $namaAkun->nama : '-'),
                    $sumberJurnal,
                    $kolomJurnal,
                    $akun ? $barisJurnal($this->telurJurnalQuery('akun', $from, $to)) : collect(),
                ],
                default => abort(404),
            };
        }

        if ($namaAkun && $jenis !== 'akun') {
            $judul .= ' - ' . $namaAkun->kode_perkiraan . ' ' . $namaAkun->nama;
        }

        return view('laporan.akhir_bulan_telur_detail', [
            'title' => 'Detail Ringkasan Telur',
            'judul' => $judul,
            'sumber' => $sumber,
            'kolom' => $kolom,
            'baris' => $baris,
            'start' => Carbon::parse($from),
            'end' => Carbon::parse($to),
        ]);
    }

    // Satu sumber query jurnal untuk ringkasan & detail, supaya angka keduanya selalu sama.
    // Daftar akun yang membentuk angka HPP / operasional telur (untuk tooltip).
    private function akunTelur(string $jenis, string $from, string $to)
    {
        return $this->telurJurnalQuery($jenis, $from, $to)
            ->groupBy('a.kode_perkiraan', 'a.nama')->orderBy('a.kode_perkiraan')
            ->selectRaw('a.kode_perkiraan, a.nama, SUM(j.debit - j.kredit) as total')->get()
            ->filter(fn ($r) => round((float) $r->total) != 0)->values();
    }

    private function telurJurnalQuery(string $jenis, string $from, string $to)
    {
        $query = DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('i.status', 'aktif')->whereBetween('j.tanggal', [$from, $to]);

        return match ($jenis) {
            'tunai' => $query->where('j.tipe_transaksi', 'Penjualan Telur')->where('a.tipe_akun', 'BANK'),
            'piutang' => $query->where('j.tipe_transaksi', 'Penjualan Telur')->where('a.tipe_akun', 'AREC'),
            'pelunasan_piutang' => $query->where('j.tipe_transaksi', 'Pelunasan Piutang Telur')->where('a.tipe_akun', 'AREC'),
            'penerimaan' => $query->where('j.tipe_transaksi', 'Pelunasan Piutang Telur')->where('a.tipe_akun', 'BANK'),
            // HPP = COGS telur: 5101 (dengan stok) dan 5102 (tanpa stok). Operasional = EXPS saja; OEXP (diluar usaha, adm/pajak bank) bukan operasional.
            'hpp' => $query->where(fn ($q) => $q->where('a.kode_perkiraan', 'like', '5101%')->orWhere('a.kode_perkiraan', 'like', '5102%')),
            'operasional' => $query->where('a.tipe_akun', 'EXPS')->where('a.kode_perkiraan', 'not like', '5101%')->where('a.kode_perkiraan', 'not like', '600040%'),
            'penyusutan' => $query->where('a.kode_perkiraan', 'like', '600040%'),
            default => $query,
        };
    }

    private function produksiTelurQuery(string $from, string $to)
    {
        return DB::table('stok_telur as s')->where('s.id_kandang', '>', 0)->whereBetween('s.tgl', [$from, $to]);
    }

    private function invoiceTelurQuery(string $from, string $to)
    {
        return DB::table('invoice_telur as i')
            ->join('telur_produk as p', 'p.id_produk_telur', '=', 'i.id_produk')
            ->where('i.void', 'T')->where('i.lokasi', '!=', 'opname')->whereBetween('i.tgl', [$from, $to]);
    }

    // Stok telur kg per tanggal per gudang & jenis: baris opname = stok fisik baru, ditambah mutasi sesudah tanggal opname.
    private function stokTelurRows(string $tanggal)
    {
        $opname = DB::table('stok_telur')->where('jenis', 'Opname')->whereDate('tgl', '<=', $tanggal)
            ->groupBy('id_gudang', 'id_telur')->selectRaw('id_gudang, id_telur, MAX(tgl) as tgl');

        return DB::table('stok_telur as s')
            ->leftJoinSub($opname, 'o', fn ($join) => $join->on('o.id_gudang', '=', 's.id_gudang')->on('o.id_telur', '=', 's.id_telur'))
            ->join('gudang_telur as g', 'g.id_gudang_telur', '=', 's.id_gudang')
            ->join('telur_produk as p', 'p.id_produk_telur', '=', 's.id_telur')
            ->whereDate('s.tgl', '<=', $tanggal)
            ->where(fn ($q) => $q->whereNull('o.tgl')
                ->orWhere(fn ($q) => $q->where('s.jenis', 'Opname')->whereColumn('s.tgl', 'o.tgl'))
                ->orWhere(fn ($q) => $q->where('s.jenis', '!=', 'Opname')->whereColumn('s.tgl', '>', 'o.tgl')))
            ->groupBy('g.nm_gudang', 'p.id_produk_telur', 'p.nm_telur', 'o.tgl')->orderBy('g.nm_gudang')->orderBy('p.id_produk_telur')
            ->selectRaw('g.nm_gudang, p.nm_telur, o.tgl as tgl_opname, SUM(s.kg - s.kg_kredit) as kg')->get()
            ->filter(fn ($row) => round((float) $row->kg, 2) != 0)->values();
    }

    // Sisa per nota posisi s.d. $cutoff, dikelompokkan menurut bulan nota (3 bulan terakhir + sebelumnya).
    private function piutangPerBulanNota(Carbon $cutoff): array
    {
        $cut = $cutoff->toDateString();
        $mulai = $cutoff->copy()->startOfMonth()->subMonthsNoOverflow(2)->toDateString();

        $sumber = [
            'telur' => DB::table('invoice_telur as i')
                ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                ->whereIn('i.lokasi', ['alpa', 'mtd'])->whereDate('i.tgl', '<=', $cut)
                ->groupBy('i.no_nota', 'i.tgl', 'c.nm_customer')
                ->get(['i.no_nota', 'i.tgl', 'c.nm_customer', DB::raw('SUM(i.total_rp) as nilai'), DB::raw("MAX(i.status = 'unpaid') as belum")]),
            'ayam' => DB::table('invoice_ayam as i')
                ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                ->where('i.lokasi', 'alpa')->whereDate('i.tgl', '<=', $cut)
                ->groupBy('i.no_nota', 'i.tgl', 'c.nm_customer')
                ->get(['i.no_nota', 'i.tgl', 'c.nm_customer', DB::raw('SUM(i.qty * i.h_satuan) as nilai'), DB::raw("MAX(i.status = 'unpaid') as belum")]),
            'umum' => DB::table('penjualan_agl as i')
                ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
                ->where('i.lokasi', 'alpa')->whereDate('i.tgl', '<=', $cut)
                ->groupBy('i.urutan', 'i.tgl', 'c.nm_customer')
                ->get([DB::raw("CONCAT('PU-', i.urutan) as no_nota"), 'i.tgl', 'c.nm_customer', DB::raw('SUM(i.total_rp) as nilai'), DB::raw("MAX(i.status = 'unpaid') as belum")]),
        ];

        $notas = collect();
        foreach ($sumber as $jenis => $rows) {
            $dibayar = DB::table('pelunasan_piutang_penjualan')
                ->where('jenis', $jenis)->whereDate('tanggal_bayar', '<=', $cut)
                ->groupBy('no_nota')
                ->pluck(DB::raw('SUM(COALESCE(nilai_piutang_dilunasi, jumlah_bayar))'), 'no_nota');
            // Sama dengan halaman Piutang: nota dihitung piutang jika status unpaid atau masih ada pelunasan sesudah tanggal akhir.
            $bayarSesudah = DB::table('pelunasan_piutang_penjualan')
                ->where('jenis', $jenis)->whereDate('tanggal_bayar', '>', $cut)
                ->distinct()->pluck('no_nota')->flip();
            $riwayatBayar = DB::table('pelunasan_piutang_penjualan')->where('jenis', $jenis)
                ->orderBy('tanggal_bayar')
                ->get(['no_nota', 'tanggal_bayar', DB::raw('COALESCE(nilai_piutang_dilunasi, jumlah_bayar) as nilai')])
                ->groupBy('no_nota');
            foreach ($rows as $row) {
                $nilai = (float) $row->nilai;
                $belum = (bool) $row->belum || $bayarSesudah->has($row->no_nota);
                $bayar = $belum ? min($nilai, (float) ($dibayar[$row->no_nota] ?? 0)) : $nilai;
                $notas->push((object) [
                    'jenis' => $jenis,
                    'no_nota' => $row->no_nota,
                    'tgl' => $row->tgl,
                    'nm_customer' => $row->nm_customer ?: '(Tanpa nama)',
                    'nilai' => $nilai,
                    'dibayar' => $bayar,
                    'sisa' => max(0, $nilai - $bayar),
                    'bucket' => $row->tgl < $mulai ? 'lama' : substr($row->tgl, 0, 7),
                    'pembayaran' => ($riwayatBayar[$row->no_nota] ?? collect())->map(fn ($p) => [
                        'tgl' => $p->tanggal_bayar,
                        'nilai' => (float) $p->nilai,
                        'sesudah' => $p->tanggal_bayar > $cut,
                    ])->values()->all(),
                ]);
            }
        }

        $kodeBulan = ['lama'];
        foreach (CarbonPeriod::create($cutoff->copy()->startOfMonth()->subMonthsNoOverflow(2), '1 month', $cutoff->copy()->startOfMonth()) as $bulan) {
            $kodeBulan[] = $bulan->format('Y-m');
        }

        $bucket = [];
        foreach ($kodeBulan as $kode) {
            $grup = $notas->where('bucket', $kode);
            $bucket[] = [
                'label' => $kode === 'lama' ? 'Lebih dari 3 bulan' : Carbon::createFromFormat('Y-m-d', $kode . '-01')->translatedFormat('F Y'),
                'jumlah' => $grup->count(),
                'nilai' => $grup->sum('nilai'),
                'dibayar' => $grup->sum('dibayar'),
                'sisa' => $grup->sum('sisa'),
                // Bulan nota 3 bulan terakhir: semua nota (termasuk yang sudah lunas) supaya bisa dilacak pembayarannya.
                'notas' => ($kode === 'lama' ? $grup->where('sisa', '>', 0.005) : $grup)->sortBy('tgl')->values(),
            ];
        }
        return $bucket;
    }

    private function balance(int $accountId, Carbon $cutoff): float
    {
        return (float) DB::table('jurnal_perkiraan as j')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('i.status', 'aktif')
            ->where('j.id_akun_perkiraan', $accountId)
            ->whereDate('j.tanggal', '<=', $cutoff->toDateString())
            ->selectRaw('COALESCE(SUM(j.debit - j.kredit), 0) as saldo')
            ->value('saldo');
    }

    private function transactionTypeGroups(): array
    {
        return [
            'faktur_penjualan' => ['label' => 'Faktur Penjualan', 'codes' => [
                'FJ',
                'SI',
                'Faktur Penjualan',
                'Penjualan Telur',
                'Penjualan Ayam',
                'Penjualan Umum',
            ]],
            'penerimaan_penjualan' => ['label' => 'Penerimaan Penjualan', 'codes' => [
                'CP',
                'CC',
                'KJ',
                'KM',
                'KN',
                'KR',
                'MU',
                'Penerimaan Penjualan',
                'Pelunasan Piutang Telur',
                'Pelunasan Piutang Ayam',
                'Pelunasan Piutang Umum',
            ]],
            'transfer_penjualan' => ['label' => 'Transfer / Setoran Penjualan', 'codes' => [
                'BT',
                'TB',
                'Setoran Kas Penjualan',
            ]],
            'jurnal_umum' => ['label' => 'Jurnal Umum / Saldo Awal', 'codes' => ['JU', 'JV', 'Jurnal Umum Manual', 'Jurnal Biaya']],
            'lainnya' => ['label' => 'Transaksi Lainnya', 'codes' => ['Lainnya']],
        ];
    }
}
