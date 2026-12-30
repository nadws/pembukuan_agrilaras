<?php

namespace App\Http\Controllers;

use App\Exports\AktivaGantungJurnalExport;
use App\Exports\JurnalUmumExport;
use App\Exports\TemplateJurnalUmumImportExport;
use App\Services\ImporJurnalPerkiraanService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PembukuanBaruJurnalUmumController extends Controller
{
    /**
     * Tipe transaksi hasil import Accurate yang masuk tab Import Accurate.
     * Selain daftar ini (termasuk yang sudah punya tab sendiri), tidak tampil.
     */
    private const TIPE_IMPOR_ACCURATE = [
        'FJ', 'SS', 'KM', 'SI', 'CP', 'CC', 'KC', 'KJ', 'TB', 'FB',
        'KR', 'IA', 'FA', 'CY', 'MU', 'PI', 'KN', 'MP', 'JU', 'JV',
        'KP', 'BT', 'KB', 'GK', 'RI',
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        'Lainnya',
    ];

    public function templateImport(): BinaryFileResponse
    {
        $accounts = DB::table('akun_perkiraan')->where('aktif', 1)
            ->orderBy('kode_perkiraan')->get(['kode_perkiraan', 'nama']);

        return Excel::download(new TemplateJurnalUmumImportExport($accounts), 'format-import-jurnal-umum.xlsx');
    }

    public function import(Request $request, ImporJurnalPerkiraanService $service): RedirectResponse
    {
        $validated = $request->validate([
            'file_jurnal' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        $preview = $service->pratinjau($validated['file_jurnal']);
        if ($preview['errors'] ?? []) {
            $messages = collect($preview['errors'])->take(20)->map(function ($error) {
                $line = ($error['baris'] ?? '-') === '-' ? '' : 'Baris ' . $error['baris'] . ': ';
                return $line . ($error['pesan'] ?? 'Data tidak valid.');
            })->implode(' | ');

            return back()->withErrors(['file_jurnal' => $messages]);
        }

        $preview['nama_file'] = 'Jurnal umum manual import - ' . $validated['file_jurnal']->getClientOriginalName();
        $batch = $service->simpan($preview, auth()->id());

        return redirect()->route('pembukuan-baru.jurnal-umum.index', [
            'kelompok' => 'manual',
            'tanggal_awal' => $batch->periode_awal,
            'tanggal_akhir' => $batch->periode_akhir,
        ])->with('sukses', "{$batch->jumlah_detail} baris dari {$batch->jumlah_transaksi} jurnal berhasil diimport.");
    }

    public function editPelunasanHutang(string $nomor_transaksi): View
    {
        $payment = $this->pelunasanHutangPayment($nomor_transaksi);
        abort_unless($payment, 404);

        return view('pembukuan_baru.jurnal_umum.edit_pelunasan_hutang', [
            'title' => 'Edit Pelunasan Hutang',
            'nomor_transaksi' => $nomor_transaksi,
            'tanggal' => $payment->tanggal_bayar,
            'jumlah_bayar' => $payment->jumlah_bayar,
            'id_akun_kas' => $payment->id_akun_kas,
            'akunKas' => $this->akunKasBankAktif(),
        ]);
    }

    public function updatePelunasanHutang(Request $request, string $nomor_transaksi): RedirectResponse
    {
        $validated = $request->validate([
            'id_akun_kas' => ['required', 'integer'],
        ]);

        DB::transaction(function () use ($validated, $nomor_transaksi) {
            $journal = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pelunasan Hutang Faktur Pembelian')
                ->where('kredit', '>', 0)
                ->orderBy('urutan_detail')
                ->lockForUpdate()
                ->first();

            abort_unless($journal, 404);

            $akunKas = DB::table('akun_perkiraan')
                ->where('id_akun_perkiraan', $validated['id_akun_kas'])
                ->where('aktif', 1)
                ->where(function ($query) {
                    $query->where('kode_perkiraan', 'like', '1101%')
                        ->orWhere('nama', 'like', '%kas%')
                        ->orWhere('nama', 'like', '%bank%')
                        ->orWhere('nama', 'like', '%bca%');
                })
                ->first(['id_akun_perkiraan', 'nama']);

            if (! $akunKas) {
                abort(422, 'Akun pembayaran harus berupa kas atau bank aktif.');
            }

            $payment = DB::table('pelunasan_faktur_pembelian')
                ->where('id_impor_jurnal_perkiraan', $journal->id_impor_jurnal_perkiraan)
                ->lockForUpdate()
                ->first();

            abort_unless($payment, 404);

            DB::table('pelunasan_faktur_pembelian')
                ->where('id', $payment->id)
                ->update([
                    'id_akun_kas' => $akunKas->id_akun_perkiraan,
                    'updated_at' => now(),
                ]);

            $deskripsi = preg_replace(
                '/\\s+dari\\s+.+(?=\\s+\\([^)]*\\)\\s*$)/u',
                ' dari ' . $akunKas->nama,
                (string) $journal->deskripsi
            );

            DB::table('jurnal_perkiraan')
                ->where('id_jurnal_perkiraan', $journal->id_jurnal_perkiraan)
                ->update([
                    'id_akun_perkiraan' => $akunKas->id_akun_perkiraan,
                    'deskripsi' => $deskripsi ?: $journal->deskripsi,
                    'updated_at' => now(),
                ]);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pelunasan-hutang'])
            ->with('sukses', 'Akun pembayaran pelunasan hutang berhasil diperbarui.');
    }

    public function index(Request $request): View
    {
        $tanggalAwal = $request->input('tanggal_awal', now()->startOfMonth()->toDateString());
        $tanggalAkhir = $request->input('tanggal_akhir', now()->toDateString());
        $cari = $request->input('cari');
        $kelompok = in_array($request->input('kelompok'), ['faktur-pembelian', 'penjualan', 'pelunasan-hutang', 'biaya', 'penyesuaian', 'aktiva-gantung', 'pembalik-aktiva-gantung', 'manual', 'import-accurate'], true)
            ? $request->input('kelompok')
            : 'faktur-pembelian';

        $batchManualQuery = DB::table('impor_jurnal_perkiraan as i')
            ->where('i.nama_file', 'like', 'Jurnal umum manual%')
            ->whereBetween('i.periode_awal', [$tanggalAwal, $tanggalAkhir])
            ->when($cari, function ($query) use ($cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('i.nama_file', 'like', "%{$cari}%")
                        ->orWhereExists(function ($sq) use ($cari) {
                            $sq->selectRaw(1)
                                ->from('jurnal_perkiraan as j')
                                ->whereColumn('j.id_impor_jurnal_perkiraan', 'i.id_impor_jurnal_perkiraan')
                                ->where(function ($jq) use ($cari) {
                                    $jq->where('j.nomor_transaksi', 'like', "%{$cari}%")
                                        ->orWhere('j.deskripsi', 'like', "%{$cari}%");
                                });
                        });
                });
            })
            ->orderByDesc('i.periode_awal')
            ->orderByDesc('i.id_impor_jurnal_perkiraan');

        $jurnalFakturDetailQuery = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where(function ($q) {
                $q->where('j.tipe_transaksi', 'like', 'Faktur Pembelian%')
                    ->orWhere('j.tipe_transaksi', 'Pembelian Umum')
                    ->orWhere('j.tipe_transaksi', 'Pembelian Pullet');
            })
            ->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
            ->when($cari, function ($query) use ($cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                        ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                        ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                        ->orWhere('a.nama', 'like', "%{$cari}%");
                });
            })
            ->orderBy('j.tanggal')
            ->orderBy('j.nomor_transaksi')
            ->orderBy('j.urutan_detail');

        $filterFaktur = function ($query) use ($tanggalAwal, $tanggalAkhir, $cari) {
            $query->where(function ($q) {
                $q->where('j.tipe_transaksi', 'like', 'Faktur Pembelian%')
                    ->orWhere('j.tipe_transaksi', 'Pembelian Umum')
                    ->orWhere('j.tipe_transaksi', 'Pembelian Pullet');
            })
                ->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    // Cari pada level transaksi agar pasangan debit/kredit
                    // tetap tampil lengkap ketika salah satu akun cocok.
                    $query->whereExists(function ($sub) use ($cari) {
                        $sub->from('jurnal_perkiraan as js')
                            ->leftJoin('akun_perkiraan as asrc', 'asrc.id_akun_perkiraan', '=', 'js.id_akun_perkiraan')
                            ->whereColumn('js.nomor_transaksi', 'j.nomor_transaksi')
                            ->where(function ($q) use ($cari) {
                                $q->where('js.nomor_transaksi', 'like', "%{$cari}%")
                                    ->orWhere('js.deskripsi', 'like', "%{$cari}%")
                                    ->orWhere('asrc.kode_perkiraan', 'like', "%{$cari}%")
                                    ->orWhere('asrc.nama', 'like', "%{$cari}%");
                            });
                    });
                });
        };

        $jurnalFakturQuery = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filterFaktur)
            ->select([
                'j.nomor_transaksi',
            ])
            ->selectRaw('MIN(j.tanggal) as tanggal')
            ->selectRaw('MAX(j.tipe_transaksi) as tipe_transaksi')
            ->selectRaw('COUNT(*) as jumlah_detail')
            ->selectRaw('COALESCE(SUM(j.debit), 0) as total_debit')
            ->selectRaw('COALESCE(SUM(j.kredit), 0) as total_kredit')
            ->groupBy('j.nomor_transaksi')
            ->orderByDesc('tanggal')
            ->orderByDesc('j.nomor_transaksi');

        $ringkasanFaktur = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filterFaktur)
            ->selectRaw('COALESCE(SUM(j.debit), 0) as total_debit, COALESCE(SUM(j.kredit), 0) as total_kredit, COUNT(*) as jumlah_detail')
            ->first();

        $jurnalFaktur = $kelompok === 'faktur-pembelian'
            ? $jurnalFakturQuery->paginate(15)->withQueryString()
            : collect();

        $detailFaktur = $kelompok === 'faktur-pembelian' && $jurnalFaktur->count()
            ? $jurnalFakturDetailQuery
            ->whereIn('j.nomor_transaksi', $jurnalFaktur->getCollection()->pluck('nomor_transaksi'))
            ->get([
                'j.id_jurnal_perkiraan',
                'j.tanggal',
                'j.nomor_transaksi',
                'j.tipe_transaksi',
                'j.deskripsi',
                'j.debit',
                'j.kredit',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ])
            ->groupBy('nomor_transaksi')
            : collect();

        [$jurnalPelunasan, $detailPelunasan, $ringkasanPelunasan] = $this->jurnalGroupedByTransaction(
            tipeTransaksi: 'Pelunasan Hutang Faktur Pembelian',
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'pelunasan-hutang'
        );

        [$jurnalPenjualanTelur, $detailPenjualanTelur, $ringkasanPenjualanTelur] = $this->jurnalGroupedByTransaction(
            tipeTransaksi: ['Penjualan Telur', 'Penjualan Ayam', 'Penjualan Umum', 'Pelunasan Piutang Telur', 'Pelunasan Piutang Ayam', 'Pelunasan Piutang Umum', 'Setoran Kas Penjualan'],
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'penjualan'
        );

        [$jurnalBiaya, $detailBiaya, $ringkasanBiaya] = $this->jurnalGroupedByTransaction(
            tipeTransaksi: 'Jurnal Biaya',
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'biaya'
        );

        [$jurnalPembelianUmum, $detailPembelianUmum, $ringkasanPembelianUmum] = $this->jurnalGroupedByTransaction(
            tipeTransaksi: 'Pembelian Umum',
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'pembelian-umum'
        );

        [$aktivaGantung, $detailAktivaGantung, $ringkasanAktivaGantung] = $this->aktivaGantungData(
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'aktiva-gantung'
        );

        [$jurnalPembalik, $detailPembalik, $ringkasanPembalik] = $this->jurnalGroupedByTransaction(
            tipeTransaksi: 'Pembalik Aktiva Gantung',
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'pembalik-aktiva-gantung'
        );

        [$jurnalPenyesuaian, $detailPenyesuaian, $ringkasanPenyesuaian] = $this->jurnalGroupedByTransaction(
            tipeTransaksi: [
                'Stok Opname',
                'Cut Off Persediaan Pakan',
                'Penyusutan Aktiva',
                'Penyesuaian Aktiva',
                'Penyesuaian Ayam',
                'Pemakaian Pakan',
                'Pemakaian Pakan Harian',
                'Pemakaian Vitamin',
                'Pemakaian Vaksin',
            ],
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'penyesuaian'
        );

        [$jurnalImporAccurate, $detailImporAccurate, $ringkasanImporAccurate] = $this->jurnalImporAccurate(
            tanggalAwal: $tanggalAwal,
            tanggalAkhir: $tanggalAkhir,
            cari: $cari,
            aktif: $kelompok === 'import-accurate'
        );

        $batch = $kelompok === 'manual'
            ? $batchManualQuery->paginate(15)->withQueryString()
            : collect();

        $ringkasanManual = $kelompok === 'manual'
            ? (clone $batchManualQuery)
            ->reorder()
            ->selectRaw('COALESCE(SUM(i.jumlah_detail), 0) as jumlah_detail')
            ->selectRaw('COALESCE(SUM(i.total_debit), 0) as total_debit')
            ->selectRaw('COALESCE(SUM(i.total_kredit), 0) as total_kredit')
            ->first()
            : (object) ['jumlah_detail' => 0, 'total_debit' => 0, 'total_kredit' => 0];

        $detailManual = $kelompok === 'manual' && $batch->isNotEmpty()
            ? DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->whereIn(
                'j.id_impor_jurnal_perkiraan',
                $batch->getCollection()->pluck('id_impor_jurnal_perkiraan')
            )
            ->orderBy('j.id_impor_jurnal_perkiraan')
            ->orderBy('j.urutan_detail')
            ->get([
                'j.id_impor_jurnal_perkiraan',
                'j.nomor_transaksi',
                'j.deskripsi',
                'j.debit',
                'j.kredit',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ])
            ->groupBy('id_impor_jurnal_perkiraan')
            : collect();

        return view('pembukuan_baru.jurnal_umum.index', [
            'title' => 'Jurnal Umum',
            'btnBuatJurnal' => \SettingHal::btnHal(213, auth()->id()),
            'btnBuatBiaya' => \SettingHal::btnHal(214, auth()->id()),
            'btnBuatPembelian' => \SettingHal::btnHal(215, auth()->id()),
            'btnAktivaGantung' => \SettingHal::btnHal(216, auth()->id()),
            'btnPembalik' => \SettingHal::btnHal(217, auth()->id()),
            'btnEditJurnal' => \SettingHal::btnHal(226, auth()->id()),
            'btnHapusJurnal' => \SettingHal::btnHal(227, auth()->id()),
            'batch' => $batch,
            'detailManual' => $detailManual,
            'ringkasanManual' => $ringkasanManual,
            'jurnalFaktur' => $jurnalFaktur,
            'detailFaktur' => $detailFaktur,
            'jurnalPelunasan' => $jurnalPelunasan,
            'detailPelunasan' => $detailPelunasan,
            'jurnalPenjualanTelur' => $jurnalPenjualanTelur,
            'detailPenjualanTelur' => $detailPenjualanTelur,
            'jurnalBiaya' => $jurnalBiaya,
            'detailBiaya' => $detailBiaya,
            'jurnalPembelianUmum' => $jurnalPembelianUmum,
            'detailPembelianUmum' => $detailPembelianUmum,
            'aktivaGantung' => $aktivaGantung,
            'detailAktivaGantung' => $detailAktivaGantung,
            'jurnalPembalik' => $jurnalPembalik,
            'detailPembalik' => $detailPembalik,
            'kelompok' => $kelompok,
            'tanggalAwal' => $tanggalAwal,
            'tanggalAkhir' => $tanggalAkhir,
            'ringkasanFaktur' => $ringkasanFaktur,
            'ringkasanPelunasan' => $ringkasanPelunasan,
            'ringkasanPenjualanTelur' => $ringkasanPenjualanTelur,
            'ringkasanBiaya' => $ringkasanBiaya,
            'ringkasanPembelianUmum' => $ringkasanPembelianUmum,
            'ringkasanAktivaGantung' => $ringkasanAktivaGantung,
            'ringkasanPembalik' => $ringkasanPembalik,
            'jurnalPenyesuaian' => $jurnalPenyesuaian,
            'detailPenyesuaian' => $detailPenyesuaian,
            'ringkasanPenyesuaian' => $ringkasanPenyesuaian,
            'jurnalImporAccurate' => $jurnalImporAccurate,
            'detailImporAccurate' => $detailImporAccurate,
            'ringkasanImporAccurate' => $ringkasanImporAccurate,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $tanggalAwal = $request->input('tanggal_awal', now()->startOfMonth()->toDateString());
        $tanggalAkhir = $request->input('tanggal_akhir', now()->toDateString());
        $cari = trim((string) $request->input('cari'));
        $cari = $cari === '' ? null : $cari;
        $kelompok = in_array($request->input('kelompok'), ['faktur-pembelian', 'pelunasan-hutang', 'penjualan', 'biaya', 'pembelian-umum', 'penyesuaian', 'aktiva-gantung', 'pembalik-aktiva-gantung', 'manual', 'import-accurate'], true)
            ? $request->input('kelompok')
            : 'faktur-pembelian';

        $judulMap = [
            'faktur-pembelian' => 'Jurnal Umum - Faktur Pembelian',
            'pelunasan-hutang' => 'Jurnal Umum - Pelunasan Hutang',
            'penjualan' => 'Jurnal Umum - Penjualan',
            'biaya' => 'Jurnal Umum - Biaya',
            'pembelian-umum' => 'Jurnal Umum - Pembelian Umum',
            'penyesuaian' => 'Jurnal Umum - Jurnal Penyesuaian',
            'aktiva-gantung' => 'Jurnal Umum - Aktiva Gantung',
            'pembalik-aktiva-gantung' => 'Jurnal Umum - Pembalik Aktiva Gantung',
            'manual' => 'Jurnal Umum - Jurnal Umum Manual',
            'import-accurate' => 'Jurnal Umum - Import Accurate',
        ];

        if ($kelompok === 'aktiva-gantung') {
            $rows = DB::table('aktiva_gantung_transaksi as t')
                ->join('aktiva_gantung as ag', 'ag.id', '=', 't.aktiva_gantung_id')
                ->leftJoin('akun_perkiraan as aa', 'aa.id_akun_perkiraan', '=', 't.id_akun_aktiva_gantung')
                ->leftJoin('akun_perkiraan as ak', 'ak.id_akun_perkiraan', '=', 't.id_akun_kas')
                ->whereBetween('t.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('ag.nama_aset', 'like', "%{$cari}%")
                            ->orWhere('ag.kode', 'like', "%{$cari}%")
                            ->orWhere('t.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('t.keterangan', 'like', "%{$cari}%");
                    });
                })
                ->orderBy('t.tanggal')
                ->orderBy('t.nomor_transaksi')
                ->orderBy('t.id')
                ->get([
                    'ag.kode as kode_aset',
                    'ag.nama_aset',
                    'ag.status as status_aset',
                    't.tanggal',
                    't.nomor_transaksi',
                    'aa.kode_perkiraan as kode_akun_aktiva',
                    'aa.nama as nama_akun_aktiva',
                    'ak.kode_perkiraan as kode_akun_kas',
                    'ak.nama as nama_akun_kas',
                    't.keterangan',
                    't.jumlah',
                ])
                ->each(function ($row) {
                    $row->sumber = 'transaksi';
                });

            return Excel::download(
                new AktivaGantungJurnalExport($rows, $tanggalAwal, $tanggalAkhir, $cari),
                "jurnal-umum-{$kelompok}-{$tanggalAwal}-{$tanggalAkhir}.xlsx"
            );
        }

        if ($kelompok === 'manual') {
            $batchIds = DB::table('impor_jurnal_perkiraan as i')
                ->where('i.nama_file', 'like', 'Jurnal umum manual%')
                ->whereBetween('i.periode_awal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('i.nama_file', 'like', "%{$cari}%")
                            ->orWhereExists(function ($sq) use ($cari) {
                                $sq->selectRaw(1)
                                    ->from('jurnal_perkiraan as j')
                                    ->whereColumn('j.id_impor_jurnal_perkiraan', 'i.id_impor_jurnal_perkiraan')
                                    ->where(function ($jq) use ($cari) {
                                        $jq->where('j.nomor_transaksi', 'like', "%{$cari}%")
                                            ->orWhere('j.deskripsi', 'like', "%{$cari}%");
                                    });
                            });
                    });
                })
                ->pluck('i.id_impor_jurnal_perkiraan');

            $rows = $batchIds->isEmpty()
                ? collect()
                : DB::table('jurnal_perkiraan as j')
                ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
                ->whereIn('j.id_impor_jurnal_perkiraan', $batchIds)
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                            ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                            ->orWhere('a.nama', 'like', "%{$cari}%");
                    });
                })
                ->orderBy('j.tanggal')
                ->orderBy('j.nomor_transaksi')
                ->orderBy('j.urutan_detail')
                ->get([
                    'j.tanggal',
                    'j.nomor_transaksi',
                    'j.tipe_transaksi',
                    'j.deskripsi',
                    'j.debit',
                    'j.kredit',
                    'a.kode_perkiraan',
                    'a.nama as nama_akun',
                ]);

            return Excel::download(
                new JurnalUmumExport($rows, $judulMap[$kelompok], $tanggalAwal, $tanggalAkhir, $cari),
                "jurnal-umum-{$kelompok}-{$tanggalAwal}-{$tanggalAkhir}.xlsx"
            );
        }

        if ($kelompok === 'import-accurate') {
            $rows = DB::table('jurnal_perkiraan as j')
                ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
                ->tap(fn ($q) => $this->filterImporAccurate($q))
                ->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                            ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                            ->orWhere('a.nama', 'like', "%{$cari}%");
                    });
                })
                ->orderBy('j.tanggal')
                ->orderBy('j.nomor_transaksi')
                ->orderBy('j.urutan_detail')
                ->get([
                    'j.tanggal',
                    'j.nomor_transaksi',
                    'j.tipe_transaksi',
                    'j.deskripsi',
                    'j.debit',
                    'j.kredit',
                    'a.kode_perkiraan',
                    'a.nama as nama_akun',
                ]);

            return Excel::download(
                new JurnalUmumExport($rows, $judulMap[$kelompok], $tanggalAwal, $tanggalAkhir, $cari),
                "jurnal-umum-{$kelompok}-{$tanggalAwal}-{$tanggalAkhir}.xlsx"
            );
        }

        if ($kelompok === 'faktur-pembelian') {
            $rows = DB::table('jurnal_perkiraan as j')
                ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
                ->where(function ($q) {
                    $q->where('j.tipe_transaksi', 'like', 'Faktur Pembelian%')
                        ->orWhere('j.tipe_transaksi', 'Pembelian Umum')
                        ->orWhere('j.tipe_transaksi', 'Pembelian Pullet');
                })
                ->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                            ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                            ->orWhere('a.nama', 'like', "%{$cari}%");
                    });
                })
                ->orderBy('j.tanggal')
                ->orderBy('j.nomor_transaksi')
                ->orderBy('j.urutan_detail')
                ->get([
                    'j.tanggal',
                    'j.nomor_transaksi',
                    'j.tipe_transaksi',
                    'j.deskripsi',
                    'j.debit',
                    'j.kredit',
                    'a.kode_perkiraan',
                    'a.nama as nama_akun',
                ]);
        } else {
            $tipeMap = [
                'pelunasan-hutang' => 'Pelunasan Hutang Faktur Pembelian',
                'penjualan' => ['Penjualan Telur', 'Penjualan Ayam', 'Penjualan Umum', 'Pelunasan Piutang Telur', 'Pelunasan Piutang Ayam', 'Pelunasan Piutang Umum', 'Setoran Kas Penjualan'],
                'biaya' => 'Jurnal Biaya',
                'pembelian-umum' => 'Pembelian Umum',
                'penyesuaian' => ['Stok Opname', 'Cut Off Persediaan Pakan', 'Penyusutan Aktiva', 'Penyesuaian Aktiva', 'Penyesuaian Ayam', 'Pemakaian Pakan', 'Pemakaian Pakan Harian', 'Pemakaian Vitamin', 'Pemakaian Vaksin'],
                'pembalik-aktiva-gantung' => 'Pembalik Aktiva Gantung',
            ];

            $rows = DB::table('jurnal_perkiraan as j')
                ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
                ->whereIn('j.tipe_transaksi', (array) ($tipeMap[$kelompok] ?? []))
                ->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                            ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                            ->orWhere('a.nama', 'like', "%{$cari}%");
                    });
                })
                ->orderBy('j.tanggal')
                ->orderBy('j.nomor_transaksi')
                ->orderBy('j.urutan_detail')
                ->get([
                    'j.tanggal',
                    'j.nomor_transaksi',
                    'j.tipe_transaksi',
                    'j.deskripsi',
                    'j.debit',
                    'j.kredit',
                    'a.kode_perkiraan',
                    'a.nama as nama_akun',
                ]);
        }

        return Excel::download(
            new JurnalUmumExport($rows, $judulMap[$kelompok], $tanggalAwal, $tanggalAkhir, $cari),
            "jurnal-umum-{$kelompok}-{$tanggalAwal}-{$tanggalAkhir}.xlsx"
        );
    }

    public function create(): View
    {
        return view('pembukuan_baru.jurnal_umum.create', [
            'title' => 'Tambah Jurnal Umum',
            'noTransaksi' => $this->generateNomorTransaksi(),
            'akun' => DB::table('akun_perkiraan')
                ->where('aktif', 1)
                ->orderBy('kode_perkiraan')
                ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string'],
            'detail' => ['required', 'array', 'min:2'],
            'detail.*.id_akun_perkiraan' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail.*.deskripsi' => ['nullable', 'string'],
            'detail.*.debit' => ['nullable', 'numeric', 'min:0'],
            'detail.*.kredit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $detail = collect($validated['detail'])->values()->map(function ($item) {
            $item['debit'] = round((float) ($item['debit'] ?? 0), 2);
            $item['kredit'] = round((float) ($item['kredit'] ?? 0), 2);
            return $item;
        })->filter(fn($item) => $item['debit'] > 0 || $item['kredit'] > 0)->values();

        if ($detail->count() < 2) {
            return back()
                ->withErrors(['detail' => 'Minimal isi 2 baris jurnal.'])
                ->withInput();
        }

        $totalDebit = $detail->sum('debit');
        $totalKredit = $detail->sum('kredit');

        if (round($totalDebit - $totalKredit, 2) !== 0.0) {
            return back()
                ->withErrors(['detail' => 'Total debit dan kredit harus sama.'])
                ->withInput();
        }

        DB::transaction(function () use ($validated, $detail, $totalDebit, $totalKredit) {
            $sekarang = now();
            $namaFile = 'Jurnal umum manual ' . $validated['nomor_transaksi'];
            $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                'nama_file' => $namaFile,
                'hash_file' => hash('sha256', 'jurnal-umum-manual|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                'periode_awal' => $validated['tanggal'],
                'periode_akhir' => $validated['tanggal'],
                'jumlah_transaksi' => 1,
                'jumlah_detail' => $detail->count(),
                'total_debit' => $totalDebit,
                'total_kredit' => $totalKredit,
                'status' => 'aktif',
                'diimpor_oleh' => auth()->id(),
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);

            $rows = $detail->map(function ($item, $index) use ($validated, $batchId, $sekarang) {
                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $item['id_akun_perkiraan'],
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Jurnal Umum Manual',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => ($item['deskripsi'] ?? null) ?: ($validated['keterangan'] ?? null),
                    'debit' => $item['debit'],
                    'kredit' => $item['kredit'],
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'manual'])
            ->with('sukses', 'Jurnal umum berhasil disimpan.');
    }

    public function editManual(int $id): View
    {
        $batch = DB::table('impor_jurnal_perkiraan')
            ->where('id_impor_jurnal_perkiraan', $id)
            ->where('nama_file', 'like', 'Jurnal umum manual%')
            ->first();

        abort_unless($batch, 404);

        $rows = DB::table('jurnal_perkiraan')
            ->where('id_impor_jurnal_perkiraan', $id)
            ->orderBy('urutan_detail')
            ->get();

        abort_if($rows->isEmpty(), 404);

        return view('pembukuan_baru.jurnal_umum.create', [
            'title' => 'Edit Jurnal Umum',
            'isEdit' => true,
            'batchManual' => $batch,
            'noTransaksi' => $rows->first()->nomor_transaksi,
            'jurnalTanggal' => $rows->first()->tanggal,
            'detailAwal' => $rows->map(fn($row) => [
                'id_akun_perkiraan' => $row->id_akun_perkiraan,
                'deskripsi' => $row->deskripsi,
                'debit' => (float) $row->debit,
                'kredit' => (float) $row->kredit,
            ])->all(),
            'akun' => DB::table('akun_perkiraan')
                ->where('aktif', 1)
                ->orderBy('kode_perkiraan')
                ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']),
        ]);
    }

    public function updateManual(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string'],
            'detail' => ['required', 'array', 'min:2'],
            'detail.*.id_akun_perkiraan' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail.*.deskripsi' => ['nullable', 'string'],
            'detail.*.debit' => ['nullable', 'numeric', 'min:0'],
            'detail.*.kredit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $detail = collect($validated['detail'])->values()->map(function ($item) {
            $item['debit'] = round((float) ($item['debit'] ?? 0), 2);
            $item['kredit'] = round((float) ($item['kredit'] ?? 0), 2);
            return $item;
        })->filter(fn($item) => $item['debit'] > 0 || $item['kredit'] > 0)->values();

        if ($detail->count() < 2) {
            return back()->withErrors(['detail' => 'Minimal isi 2 baris jurnal.'])->withInput();
        }

        $totalDebit = $detail->sum('debit');
        $totalKredit = $detail->sum('kredit');

        if (round($totalDebit - $totalKredit, 2) !== 0.0) {
            return back()->withErrors(['detail' => 'Total debit dan kredit harus sama.'])->withInput();
        }

        DB::transaction(function () use ($id, $validated, $detail, $totalDebit, $totalKredit) {
            $batch = DB::table('impor_jurnal_perkiraan')
                ->where('id_impor_jurnal_perkiraan', $id)
                ->where('nama_file', 'like', 'Jurnal umum manual%')
                ->lockForUpdate()
                ->first();

            abort_unless($batch, 404);

            $sekarang = now();
            DB::table('impor_jurnal_perkiraan')
                ->where('id_impor_jurnal_perkiraan', $id)
                ->update([
                    'nama_file' => 'Jurnal umum manual ' . $validated['nomor_transaksi'],
                    'periode_awal' => $validated['tanggal'],
                    'periode_akhir' => $validated['tanggal'],
                    'jumlah_transaksi' => 1,
                    'jumlah_detail' => $detail->count(),
                    'total_debit' => $totalDebit,
                    'total_kredit' => $totalKredit,
                    'updated_at' => $sekarang,
                ]);

            DB::table('jurnal_perkiraan')
                ->where('id_impor_jurnal_perkiraan', $id)
                ->delete();

            DB::table('jurnal_perkiraan')->insert(
                $detail->map(function ($item, $index) use ($id, $validated, $sekarang) {
                    return [
                        'id_impor_jurnal_perkiraan' => $id,
                        'id_akun_perkiraan' => $item['id_akun_perkiraan'],
                        'tanggal' => $validated['tanggal'],
                        'nomor_transaksi' => $validated['nomor_transaksi'],
                        'tipe_transaksi' => 'Jurnal Umum Manual',
                        'urutan_detail' => $index + 1,
                        'deskripsi' => ($item['deskripsi'] ?? null) ?: ($validated['keterangan'] ?? null),
                        'debit' => $item['debit'],
                        'kredit' => $item['kredit'],
                        'created_at' => $sekarang,
                        'updated_at' => $sekarang,
                    ];
                })->all()
            );
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'manual'])
            ->with('sukses', 'Jurnal umum manual berhasil diperbarui.');
    }

    public function destroyManual(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id) {
            $batch = DB::table('impor_jurnal_perkiraan')
                ->where('id_impor_jurnal_perkiraan', $id)
                ->where('nama_file', 'like', 'Jurnal umum manual%')
                ->lockForUpdate()
                ->first();

            abort_unless($batch, 404);

            DB::table('jurnal_perkiraan')
                ->where('id_impor_jurnal_perkiraan', $id)
                ->delete();
            DB::table('impor_jurnal_perkiraan')
                ->where('id_impor_jurnal_perkiraan', $id)
                ->delete();
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'manual'])
            ->with('sukses', 'Jurnal umum manual berhasil dihapus.');
    }

    public function createBiaya(): View
    {
        return view('pembukuan_baru.jurnal_umum.create_biaya', [
            'title' => 'Tambah Jurnal Biaya',
            'noTransaksi' => $this->generateNomorBiaya(),
            'akunBiaya' => $this->akunBiayaAktif(),
            'akunKas' => $this->akunKasBankAktif(),
        ]);
    }

    public function storeBiaya(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'id_akun_kas' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.id_akun_biaya' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail.*.keterangan' => ['required', 'string', 'max:255'],
            'detail.*.jumlah' => ['required', 'numeric', 'min:0.01'],
        ]);

        $detail = collect($validated['detail'])
            ->map(function ($item) {
                return [
                    'id_akun_biaya' => (int) $item['id_akun_biaya'],
                    'keterangan' => trim($item['keterangan']),
                    'jumlah' => round((float) $item['jumlah'], 2),
                ];
            })
            ->filter(fn($item) => $item['jumlah'] > 0)
            ->values();

        $akunKas = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_kas'])
            ->where('aktif', 1)
            ->first();

        $akunBiaya = DB::table('akun_perkiraan')
            ->whereIn('id_akun_perkiraan', $detail->pluck('id_akun_biaya')->unique()->all())
            ->whereIn('tipe_akun', ['EXPS', 'OEXP', 'COGS'])
            ->whereNotExists($this->subAkun())
            ->where('aktif', 1)
            ->get()
            ->keyBy('id_akun_perkiraan');

        if ($detail->isEmpty() || ! $akunKas || $akunBiaya->count() !== $detail->pluck('id_akun_biaya')->unique()->count()) {
            return back()
                ->withErrors(['akun' => 'Akun pembayaran atau salah satu akun biaya belum tersedia/aktif.'])
                ->withInput();
        }

        // Vaksin wajib lewat stok (Faktur Pembelian -> 110521), bukan beban langsung.
        if ($akunBiaya->contains(fn ($akun) => $akun->kode_perkiraan === '5102-02')) {
            return back()
                ->withErrors(['akun' => 'Pembelian vaksin wajib lewat Faktur Pembelian (otomatis masuk akun 110521). Akun 5102-02 hanya untuk Pemakaian Vaksin.'])
                ->withInput();
        }

        $total = round($detail->sum('jumlah'), 2);

        // Lock agar klik Simpan/Enter berkali-kali tidak lolos cek dobel secara bersamaan.
        $error = Cache::lock('jurnal-biaya-simpan', 30)->block(10, function () use ($validated, $detail, $akunBiaya, $akunKas, $total) {
            if (DB::table('jurnal_perkiraan')->where('nomor_transaksi', $validated['nomor_transaksi'])->exists()) {
                return 'Nomor ' . $validated['nomor_transaksi'] . ' sudah tersimpan. Cek daftar jurnal biaya agar tidak dobel, atau muat ulang halaman untuk nomor baru.';
            }
            foreach ($detail as $item) {
                if ($this->biayaSudahAda($akunKas->kode_perkiraan, $validated['tanggal'], $item['keterangan'], $item['jumlah'])) {
                    return $this->pesanBiayaDobel($validated['tanggal'], $item['keterangan'], $item['jumlah']);
                }
            }

            $this->simpanBiayaManual($validated, $detail, $akunBiaya, $akunKas, $total);

            return null;
        });

        if ($error) {
            return back()->withErrors(['detail' => $error])->withInput();
        }

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'biaya'])
            ->with('sukses', 'Jurnal biaya berhasil disimpan.');
    }

    private function simpanBiayaManual(array $validated, $detail, $akunBiaya, $akunKas, float $total): void
    {
        DB::transaction(function () use ($validated, $detail, $akunBiaya, $akunKas, $total) {
            $sekarang = now();
            $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                'nama_file' => 'Jurnal biaya ' . $validated['nomor_transaksi'],
                'hash_file' => hash('sha256', 'jurnal-biaya|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                'periode_awal' => $validated['tanggal'],
                'periode_akhir' => $validated['tanggal'],
                'jumlah_transaksi' => 1,
                'jumlah_detail' => $detail->count() + 1,
                'total_debit' => $total,
                'total_kredit' => $total,
                'status' => 'aktif',
                'diimpor_oleh' => auth()->id(),
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);

            $rows = $detail->map(function ($item, $index) use ($batchId, $validated, $akunBiaya, $sekarang) {
                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunBiaya[$item['id_akun_biaya']]->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Jurnal Biaya',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => $item['keterangan'],
                    'debit' => $item['jumlah'],
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->push([
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunKas->id_akun_perkiraan,
                'tanggal' => $validated['tanggal'],
                'nomor_transaksi' => $validated['nomor_transaksi'],
                'tipe_transaksi' => 'Jurnal Biaya',
                'urutan_detail' => $detail->count() + 1,
                'deskripsi' => 'Pembayaran biaya dari ' . $akunKas->nama,
                'debit' => 0,
                'kredit' => $total,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ])->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });
    }

    /** Biaya dianggap dobel bila dibayar dari akun kas/bank yang sama dengan tanggal, keterangan (abaikan huruf besar/spasi) dan nominal sama. */
    private function biayaSudahAda(string $kodeKas, string $tanggal, string $keterangan, float $jumlah): bool
    {
        $target = $this->normalisasiExcel($keterangan);

        return DB::table('jurnal_perkiraan as j')
            // Baris kredit jurnal yang sama = akun pembayarannya (mis. admin bank BCA Proyek bukan dobel admin BCA Cost).
            ->join('jurnal_perkiraan as bayar', function ($join) {
                $join->on('bayar.nomor_transaksi', '=', 'j.nomor_transaksi')
                    ->on('bayar.tipe_transaksi', '=', 'j.tipe_transaksi')
                    ->where('bayar.kredit', '>', 0);
            })
            ->join('akun_perkiraan as kas', 'kas.id_akun_perkiraan', '=', 'bayar.id_akun_perkiraan')
            ->where('kas.kode_perkiraan', $kodeKas)
            ->where('j.tipe_transaksi', 'Jurnal Biaya')
            ->whereDate('j.tanggal', $tanggal)
            ->where('j.debit', round($jumlah, 2))
            ->pluck('j.deskripsi')
            ->contains(fn ($deskripsi) => $this->normalisasiExcel($deskripsi) === $target);
    }

    private function pesanBiayaDobel(string $tanggal, string $keterangan, float $jumlah): string
    {
        return 'Biaya "' . $keterangan . '" tanggal ' . Carbon::parse($tanggal)->format('d/m/Y')
            . ' Rp ' . number_format($jumlah, 0, ',', '.') . ' sudah ada di jurnal biaya. Tidak disimpan agar tidak dobel.';
    }

    public function importBiaya(): View
    {
        $data = [
            'title' => 'Import Jurnal Biaya',
            'akunBiaya' => $this->akunBiayaAktif(),
        ];

        // Simpan import gagal: tampilkan lagi preview dari isian sebelumnya agar tidak perlu upload & pilih ulang.
        if (is_array(old('import_rows')) && old('file_hash')) {
            $data += [
                'rows' => $this->pulihkanPreviewBiaya(old('import_rows')),
                'fileHash' => old('file_hash'),
                'fileName' => old('file_name'),
                'dipulihkan' => true,
            ];
        }

        return view('pembukuan_baru.jurnal_umum.import_biaya', $data);
    }

    private function pulihkanPreviewBiaya(array $oldRows): array
    {
        return collect($oldRows)->map(function ($row) {
            $tanggal = $row['tanggal'] ?? null;
            $keterangan = (string) ($row['keterangan'] ?? '');
            $jumlah = (float) ($row['jumlah'] ?? 0);
            // Cek ulang: baris yang ternyata sudah masuk tidak boleh dipilih lagi.
            $sudahAda = $tanggal && $jumlah > 0 && ! empty($row['payment_code']) && $this->biayaSudahAda($row['payment_code'], $tanggal, $keterangan, $jumlah);

            return [
                'line' => $row['line'] ?? '-',
                'can_import' => ! $sudahAda,
                'selected' => ! $sudahAda && ! empty($row['selected']),
                'status' => $sudahAda ? 'Lewati: sudah ada di jurnal biaya' : (empty($row['id_akun_biaya']) ? 'Pilih akun biaya' : 'Siap'),
                'tanggal' => $tanggal,
                'via' => $row['via'] ?? '',
                'payment_code' => $row['payment_code'] ?? null,
                'akun_excel' => $row['akun_excel'] ?? '',
                'id_akun_biaya' => $row['id_akun_biaya'] ?? null,
                'keterangan' => $keterangan,
                'jumlah' => $jumlah,
            ];
        })->all();
    }

    public function redirectImportBiaya(): RedirectResponse
    {
        session()->reflash();

        return redirect()->route('pembukuan-baru.jurnal-umum.biaya.import');
    }

    public function templateImportBiaya(): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $template = $spreadsheet->getActiveSheet();
        $template->setTitle('Template Import Biaya');
        $template->fromArray([['Via', 'Tanggal', 'Akun', 'Keterangan', 'Debit', 'Kredit']], null, 'A1');
        $template->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2F4F9F']],
        ]);
        $template->freezePane('A2');
        $template->setAutoFilter('A1:F21');
        foreach (['A' => 14, 'B' => 14, 'C' => 34, 'D' => 60, 'E' => 16, 'F' => 16] as $column => $width) {
            $template->getColumnDimension($column)->setWidth($width);
        }
        $template->getStyle('B2:B21')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $template->getStyle('E2:F21')->getNumberFormat()->setFormatCode('#,##0');

        $example = $spreadsheet->createSheet();
        $example->setTitle('Contoh Pengisian');
        $example->fromArray([
            ['Via', 'Tanggal', 'Akun', 'Keterangan', 'Debit', 'Kredit'],
            ['Cash', '2026-10-30', 'Biaya Kendaraan (BBM, Parkir, SIM)', 'Isi pertalite mobil operasional', 0, 300000],
            ['Bank', '2026-10-30', 'Biaya Gaji, Upah & Honorer', 'Uang makan sopir', 0, 40000],
        ], null, 'A1');
        $example->fromArray([
            ['Petunjuk', 'Isi Via dengan Bank atau Cash.'],
            ['', 'Debit isi 0. Nominal biaya isi di Kredit.'],
            ['', 'Akun boleh memakai nama dari Excel. Jika tidak sama, pilih akun program pada halaman review.'],
        ], null, 'A6');
        $example->mergeCells('B6:F6');
        $example->mergeCells('B7:F7');
        $example->mergeCells('B8:F8');
        $example->getStyle('A6:F8')->getAlignment()->setWrapText(true);
        $example->getStyle('A6:A8')->getFont()->setBold(true);
        $example->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2F4F9F']],
        ]);
        foreach (['A' => 14, 'B' => 14, 'C' => 34, 'D' => 60, 'E' => 16, 'F' => 16] as $column => $width) {
            $example->getColumnDimension($column)->setWidth($width);
        }
        $example->getStyle('B2:B3')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $example->getStyle('E2:F3')->getNumberFormat()->setFormatCode('#,##0');

        $path = tempnam(sys_get_temp_dir(), 'template-biaya-');
        (new Xlsx($spreadsheet))->save($path);

        return response()->download($path, 'template-import-jurnal-biaya.xlsx')->deleteFileAfterSend(true);
    }

    public function previewImportBiaya(Request $request): View
    {
        $validated = $request->validate([
            'file_biaya' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        $file = $validated['file_biaya'];

        return view('pembukuan_baru.jurnal_umum.import_biaya', [
            'title' => 'Import Jurnal Biaya',
            'akunBiaya' => $this->akunBiayaAktif(),
            'rows' => $this->bacaExcelBiaya($file),
            'fileHash' => hash_file('sha256', $file->getPathname()),
            'fileName' => $file->getClientOriginalName(),
        ]);
    }

    public function storeImportBiaya(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file_hash' => ['required', 'string', 'size:64'],
            'file_name' => ['required', 'string', 'max:255'],
            'import_rows' => ['required', 'array'],
            'import_rows.*.selected' => ['nullable', 'boolean'],
            'import_rows.*.line' => ['nullable', 'integer'],
            'import_rows.*.tanggal' => ['required', 'date'],
            'import_rows.*.payment_code' => ['required', 'in:110113,110102'],
            'import_rows.*.id_akun_biaya' => ['nullable', 'integer'],
            'import_rows.*.keterangan' => ['required', 'string', 'max:255'],
            'import_rows.*.jumlah' => ['required', 'numeric', 'min:0.01'],
        ]);

        $rows = collect($validated['import_rows'])
            ->filter(fn ($row) => ! empty($row['selected']))
            ->values();

        if ($rows->isEmpty()) {
            return back()->withErrors(['import_rows' => 'Pilih minimal satu baris yang siap diimport.'])->withInput();
        }

        $akunBiaya = DB::table('akun_perkiraan')
            ->whereIn('id_akun_perkiraan', $rows->pluck('id_akun_biaya')->filter()->unique()->all())
            ->whereIn('tipe_akun', ['EXPS', 'OEXP', 'COGS'])
            ->whereNotExists($this->subAkun())
            ->where('aktif', 1)
            ->get()
            ->keyBy('id_akun_perkiraan');
        $akunKas = DB::table('akun_perkiraan')
            ->whereIn('kode_perkiraan', ['110113', '110102'])
            ->where('aktif', 1)
            ->get()
            ->keyBy('kode_perkiraan');

        foreach ($rows as $index => $row) {
            if (! $row['id_akun_biaya'] || ! $akunBiaya->has((int) $row['id_akun_biaya'])) {
                return back()->withErrors(['import_rows' => 'Baris excel ' . ($row['line'] ?? $index + 1) . ' belum memiliki akun biaya aktif.'])->withInput();
            }
            if (! $akunKas->has($row['payment_code'])) {
                return back()->withErrors(['import_rows' => 'Akun pembayaran ' . $row['payment_code'] . ' belum aktif.'])->withInput();
            }
            if ($akunBiaya[(int) $row['id_akun_biaya']]->kode_perkiraan === '5102-02') {
                return back()->withErrors(['import_rows' => 'Pembelian vaksin harus lewat Faktur Pembelian, bukan Jurnal Biaya.'])->withInput();
            }
        }

        $groups = $rows->groupBy(function ($row, $index) {
            // Bank must reconcile one journal to one bank mutation. Cash may be grouped by day.
            return $row['tanggal'] . '|' . $row['payment_code']
                . ($row['payment_code'] === '110113' ? '|bank-' . $index : '');
        });
        $saved = 0;

        // Cek dobel ke jurnal yang sudah ada dilakukan sebelum insert, jadi baris kembar di file yang sama tetap boleh.
        Cache::lock('jurnal-biaya-simpan', 60)->block(10, function () use ($rows, $groups, $validated, $akunKas, &$saved) {
            foreach ($rows as $index => $row) {
                if ($this->biayaSudahAda($row['payment_code'], $row['tanggal'], $row['keterangan'], (float) $row['jumlah'])) {
                    throw ValidationException::withMessages([
                        'import_rows' => 'Baris excel ' . ($row['line'] ?? $index + 1) . ': ' . $this->pesanBiayaDobel($row['tanggal'], $row['keterangan'], (float) $row['jumlah']),
                    ]);
                }
            }

            DB::transaction(function () use ($groups, $validated, $akunKas, &$saved) {
                foreach ($groups as $groupKey => $group) {
                    [$tanggal, $paymentCode] = explode('|', $groupKey, 3);
                    $detail = $group->map(fn ($row) => [
                        'id_akun_biaya' => (int) $row['id_akun_biaya'],
                        'keterangan' => trim($row['keterangan']),
                        'jumlah' => round((float) $row['jumlah'], 2),
                    ])->values();
                    $hash = hash('sha256', $validated['file_hash'] . '|' . $groupKey);

                    if (DB::table('impor_jurnal_perkiraan')->where('hash_file', $hash)->exists()) {
                        throw ValidationException::withMessages(['file_hash' => 'File atau kelompok transaksi ini sudah pernah diimport.']);
                    }

                    $this->simpanImportBatchBiaya(
                        $tanggal,
                        $this->generateNomorBiaya(),
                        (int) $akunKas[$paymentCode]->id_akun_perkiraan,
                        $detail,
                        'Import jurnal biaya - ' . $validated['file_name'] . ' - ' . $tanggal,
                        $hash
                    );
                    $saved += $detail->count();
                }
            });
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'biaya'])
            ->with('sukses', $saved . ' baris biaya berhasil diimport.');
    }

    /** Minta budget: Cash -> Kas Kecil Cost, Bank -> BCA Cost-1, selalu dari Kas Besar. */
    private const BUDGET_KAS_BESAR = '110112';

    private const BUDGET_TUJUAN = ['cash' => '110102', 'bank' => '110113'];

    public function importBudget(): View
    {
        $data = ['title' => 'Import Minta Budget'];

        // Simpan import gagal: tampilkan lagi preview dari isian sebelumnya.
        if (is_array(old('import_rows')) && old('file_hash')) {
            $data += [
                'rows' => $this->pulihkanPreviewBudget(old('import_rows')),
                'fileHash' => old('file_hash'),
                'fileName' => old('file_name'),
                'dipulihkan' => true,
            ];
        }

        return view('pembukuan_baru.jurnal_umum.import_budget', $data);
    }

    public function redirectImportBudget(): RedirectResponse
    {
        session()->reflash();

        return redirect()->route('pembukuan-baru.jurnal-umum.budget.import');
    }

    public function templateImportBudget(): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $header = ['Via', 'Tanggal', 'Keterangan', 'Debit'];
        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2F4F9F']],
        ];

        $template = $spreadsheet->getActiveSheet();
        $template->setTitle('Template Import Budget');
        $template->fromArray([$header], null, 'A1');
        $template->getStyle('A1:D1')->applyFromArray($headerStyle);
        $template->freezePane('A2');
        $template->getStyle('B2:B21')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $template->getStyle('D2:D21')->getNumberFormat()->setFormatCode('#,##0');

        $example = $spreadsheet->createSheet();
        $example->setTitle('Contoh Pengisian');
        $example->fromArray([
            $header,
            ['Cash', '2026-10-02', 'Minta budget cash', 4240000],
            ['Bank', '2026-10-05', 'Minta budget bank', 416412685],
        ], null, 'A1');
        $example->fromArray([
            ['Petunjuk', 'Cash = Kas Besar ke Kas Kecil Cost. Bank = Kas Besar ke BCA 0513277722 (Cost-1).'],
            ['', 'Nominal budget isi di Debit. File DAILY REPORT bisa langsung dipakai: baris yang Kredit-nya terisi (biaya) otomatis tidak ikut.'],
        ], null, 'A5');
        $example->getStyle('A1:D1')->applyFromArray($headerStyle);
        $example->getStyle('A5:A6')->getFont()->setBold(true);
        $example->getStyle('B2:B3')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $example->getStyle('D2:D3')->getNumberFormat()->setFormatCode('#,##0');

        foreach ([$template, $example] as $sheet) {
            foreach (['A' => 14, 'B' => 14, 'C' => 60, 'D' => 18] as $column => $width) {
                $sheet->getColumnDimension($column)->setWidth($width);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'template-budget-');
        (new Xlsx($spreadsheet))->save($path);

        return response()->download($path, 'template-import-minta-budget.xlsx')->deleteFileAfterSend(true);
    }

    public function previewImportBudget(Request $request): View
    {
        $validated = $request->validate([
            'file_budget' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ]);

        $file = $validated['file_budget'];

        return view('pembukuan_baru.jurnal_umum.import_budget', [
            'title' => 'Import Minta Budget',
            'rows' => $this->bacaExcelBudget($file),
            'fileHash' => hash_file('sha256', $file->getPathname()),
            'fileName' => $file->getClientOriginalName(),
        ]);
    }

    public function storeImportBudget(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file_hash' => ['required', 'string', 'size:64'],
            'file_name' => ['required', 'string', 'max:255'],
            'import_rows' => ['required', 'array'],
            'import_rows.*.selected' => ['nullable', 'boolean'],
            'import_rows.*.line' => ['nullable', 'integer'],
            'import_rows.*.tanggal' => ['required', 'date'],
            'import_rows.*.kode_tujuan' => ['required', 'in:' . implode(',', self::BUDGET_TUJUAN)],
            'import_rows.*.keterangan' => ['required', 'string', 'max:255'],
            'import_rows.*.jumlah' => ['required', 'numeric', 'min:0.01'],
        ]);

        $rows = collect($validated['import_rows'])
            ->filter(fn ($row) => ! empty($row['selected']))
            ->values();

        if ($rows->isEmpty()) {
            return back()->withErrors(['import_rows' => 'Pilih minimal satu baris yang siap diimport.'])->withInput();
        }

        $akun = $this->akunBudget();
        if ($akun->count() !== count(self::BUDGET_TUJUAN) + 1) {
            return back()->withErrors(['import_rows' => 'Akun Kas Besar, Kas Kecil Cost atau BCA Cost-1 belum aktif.'])->withInput();
        }

        $saved = 0;

        Cache::lock('jurnal-budget-simpan', 60)->block(10, function () use ($rows, $validated, $akun, &$saved) {
            // Cek dobel semua baris dulu, jadi baris kembar di file yang sama tetap boleh.
            foreach ($rows as $index => $row) {
                if ($nomorAda = $this->budgetSudahAda($row['tanggal'], $row['kode_tujuan'], (float) $row['jumlah'])) {
                    throw ValidationException::withMessages([
                        'import_rows' => 'Baris excel ' . ($row['line'] ?? $index + 1) . ': budget ' . $akun[$row['kode_tujuan']]->nama
                            . ' tanggal ' . Carbon::parse($row['tanggal'])->format('d/m/Y')
                            . ' Rp ' . number_format((float) $row['jumlah'], 0, ',', '.') . ' sudah ada di ' . $nomorAda . '.',
                    ]);
                }
            }

            // Sama seperti import biaya: Bank satu baris satu jurnal (cocok mutasi), Cash tanggal sama digabung.
            $groups = $rows->groupBy(fn ($row, $index) => $row['tanggal'] . '|' . $row['kode_tujuan']
                . ($row['kode_tujuan'] === self::BUDGET_TUJUAN['bank'] ? '|bank-' . ($row['line'] ?? $index) : ''));

            DB::transaction(function () use ($groups, $validated, $akun, &$saved) {
                foreach ($groups as $groupKey => $group) {
                    [$tanggal, $kodeTujuan] = explode('|', $groupKey, 3);
                    $hash = hash('sha256', $validated['file_hash'] . '|budget|' . $groupKey);
                    if (DB::table('impor_jurnal_perkiraan')->where('hash_file', $hash)->exists()) {
                        throw ValidationException::withMessages(['file_hash' => 'Budget ' . $akun[$kodeTujuan]->nama . ' tanggal ' . $tanggal . ' dari file ini sudah pernah diimport.']);
                    }

                    $this->simpanBudget(
                        $tanggal,
                        $group->map(fn ($row) => ['keterangan' => trim($row['keterangan']), 'jumlah' => round((float) $row['jumlah'], 2)])->values(),
                        $akun[$kodeTujuan],
                        $akun[self::BUDGET_KAS_BESAR],
                        'Jurnal umum manual budget - ' . $validated['file_name'] . ' - ' . $tanggal,
                        $hash
                    );
                    $saved += $group->count();
                }
            });
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'manual'])
            ->with('sukses', $saved . ' baris budget berhasil diimport.');
    }

    /** Satu kelompok budget = satu jurnal umum manual: debit akun tujuan per baris, kredit Kas Besar total. Bisa diedit seperti jurnal manual. */
    private function simpanBudget(string $tanggal, $detail, object $akunTujuan, object $akunKasBesar, string $namaFile, string $hash): void
    {
        $sekarang = now();
        $nomor = $this->generateNomorTransaksi();
        $total = round($detail->sum('jumlah'), 2);
        $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
            'nama_file' => $namaFile,
            'hash_file' => $hash,
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'jumlah_transaksi' => 1,
            'jumlah_detail' => $detail->count() + 1,
            'total_debit' => $total,
            'total_kredit' => $total,
            'status' => 'aktif',
            'diimpor_oleh' => auth()->id(),
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        $baris = fn (object $akun, int $urutan, string $deskripsi, float $debit, float $kredit) => [
            'id_impor_jurnal_perkiraan' => $batchId,
            'id_akun_perkiraan' => $akun->id_akun_perkiraan,
            'tanggal' => $tanggal,
            'nomor_transaksi' => $nomor,
            'tipe_transaksi' => 'Jurnal Umum Manual',
            'urutan_detail' => $urutan,
            'deskripsi' => $deskripsi,
            'debit' => $debit,
            'kredit' => $kredit,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ];

        DB::table('jurnal_perkiraan')->insert(
            $detail->map(fn ($item, $index) => $baris($akunTujuan, $index + 1, $item['keterangan'], $item['jumlah'], 0))
                ->push($baris($akunKasBesar, $detail->count() + 1, 'Tambah saldo ' . $akunTujuan->nama . ' dari ' . $akunKasBesar->nama, 0, $total))
                ->all()
        );
    }

    private function akunBudget()
    {
        return DB::table('akun_perkiraan')
            ->whereIn('kode_perkiraan', [self::BUDGET_KAS_BESAR, ...array_values(self::BUDGET_TUJUAN)])
            ->where('aktif', 1)
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama'])
            ->keyBy('kode_perkiraan');
    }

    /** Nomor JU yang sudah berisi budget ini (tanggal, akun tujuan, nominal sama; keterangan diabaikan), atau null. */
    private function budgetSudahAda(string $tanggal, string $kodeTujuan, float $jumlah): ?string
    {
        return DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('j.tipe_transaksi', 'Jurnal Umum Manual')
            ->where('a.kode_perkiraan', $kodeTujuan)
            ->whereDate('j.tanggal', $tanggal)
            ->where('j.debit', round($jumlah, 2))
            ->value('j.nomor_transaksi');
    }

    private function bacaExcelBudget($file): array
    {
        $sheet = $this->sheetImport($file, 'Template Import Budget');
        $rows = $this->barisSheetExcel($sheet);
        $headers = array_map(fn ($value) => $this->normalisasiExcel($value), array_shift($rows) ?? []);
        $columns = [];
        foreach (['via', 'tanggal', 'keterangan', 'debit'] as $name) {
            $index = array_search($name, $headers, true);
            if ($index === false) {
                throw ValidationException::withMessages(['file_budget' => 'Kolom wajib tidak ditemukan: ' . ucfirst($name) . '.']);
            }
            $columns[$name] = $index;
        }
        $kolomKredit = array_search('kredit', $headers, true);
        $akun = $this->akunBudget();
        $output = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $jumlah = $this->nominalExcel($row[$columns['debit']] ?? null);
            if ($jumlah <= 0) {
                continue; // baris biaya / kosong
            }

            $via = trim((string) ($row[$columns['via']] ?? ''));
            $tanggal = $this->tanggalExcel($row[$columns['tanggal']] ?? null);
            $keterangan = trim((string) ($row[$columns['keterangan']] ?? ''));
            $kredit = $kolomKredit === false ? 0 : $this->nominalExcel($row[$kolomKredit] ?? null);
            $kodeTujuan = $this->kodeTujuanBudget($via);

            $status = 'Siap';
            if ($this->barisExcelKuning($sheet, $line)) {
                $status = 'Lewati: sudah kuning';
            } elseif (! $tanggal) {
                $status = 'Lewati: tanggal kosong';
            } elseif ($kredit > 0) {
                $status = 'Lewati: Kredit juga terisi';
            } elseif (! $kodeTujuan || ! $akun->has($kodeTujuan)) {
                $status = 'Lewati: Via bukan Bank/Cash';
            } elseif ($keterangan === '') {
                $status = 'Lewati: Keterangan kosong';
            } elseif ($nomorAda = $this->budgetSudahAda($tanggal, $kodeTujuan, $jumlah)) {
                $status = 'Lewati: sudah ada di ' . $nomorAda;
            }

            $output[] = $this->barisPreviewBudget($line, $status, $tanggal, $via, $kodeTujuan, $keterangan, $jumlah, $status === 'Siap', $akun);
        }

        return $output;
    }

    private function pulihkanPreviewBudget(array $oldRows): array
    {
        $akun = $this->akunBudget();

        return collect($oldRows)->map(function ($row) use ($akun) {
            $tanggal = $row['tanggal'] ?? null;
            $kodeTujuan = $row['kode_tujuan'] ?? null;
            $jumlah = (float) ($row['jumlah'] ?? 0);
            $nomorAda = $tanggal && $kodeTujuan && $jumlah > 0 ? $this->budgetSudahAda($tanggal, $kodeTujuan, $jumlah) : null;

            return $this->barisPreviewBudget(
                $row['line'] ?? '-',
                $nomorAda ? 'Lewati: sudah ada di ' . $nomorAda : 'Siap',
                $tanggal,
                $row['via'] ?? '',
                $kodeTujuan,
                (string) ($row['keterangan'] ?? ''),
                $jumlah,
                ! $nomorAda && ! empty($row['selected']),
                $akun
            );
        })->all();
    }

    private function barisPreviewBudget($line, string $status, ?string $tanggal, string $via, ?string $kodeTujuan, string $keterangan, float $jumlah, bool $selected, $akun): array
    {
        return [
            'line' => $line,
            'can_import' => $status === 'Siap',
            'selected' => $selected,
            'status' => $status,
            'tanggal' => $tanggal,
            'via' => $via,
            'kode_tujuan' => $kodeTujuan,
            'nama_tujuan' => $akun[$kodeTujuan]->nama ?? '-',
            'keterangan' => $keterangan,
            'jumlah' => $jumlah,
        ];
    }

    private function kodeTujuanBudget(string $via): ?string
    {
        $via = strtolower($via);
        if (str_contains($via, 'bank')) {
            return self::BUDGET_TUJUAN['bank'];
        }

        return str_contains($via, 'cash') || str_contains($via, 'kas') ? self::BUDGET_TUJUAN['cash'] : null;
    }

    private function simpanImportBatchBiaya(string $tanggal, string $nomorTransaksi, int $idAkunKas, $detail, string $namaFile, string $hash): void
    {
        $akunKas = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $idAkunKas)
            ->where('aktif', 1)
            ->first();
        $akunBiaya = DB::table('akun_perkiraan')
            ->whereIn('id_akun_perkiraan', $detail->pluck('id_akun_biaya')->unique()->all())
            ->whereIn('tipe_akun', ['EXPS', 'OEXP', 'COGS'])
            ->whereNotExists($this->subAkun())
            ->where('aktif', 1)
            ->get()
            ->keyBy('id_akun_perkiraan');

        if (! $akunKas || $akunBiaya->count() !== $detail->pluck('id_akun_biaya')->unique()->count()) {
            throw ValidationException::withMessages(['akun' => 'Akun pembayaran atau salah satu akun biaya belum tersedia/aktif.']);
        }

        $sekarang = now();
        $total = round($detail->sum('jumlah'), 2);
        $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
            'nama_file' => mb_substr($namaFile, 0, 255),
            'hash_file' => $hash,
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'jumlah_transaksi' => 1,
            'jumlah_detail' => $detail->count() + 1,
            'total_debit' => $total,
            'total_kredit' => $total,
            'status' => 'aktif',
            'diimpor_oleh' => auth()->id(),
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        $journalRows = $detail->map(function ($item, $index) use ($batchId, $tanggal, $nomorTransaksi, $akunBiaya, $sekarang) {
            return [
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunBiaya[$item['id_akun_biaya']]->id_akun_perkiraan,
                'tanggal' => $tanggal,
                'nomor_transaksi' => $nomorTransaksi,
                'tipe_transaksi' => 'Jurnal Biaya',
                'urutan_detail' => $index + 1,
                'deskripsi' => $item['keterangan'],
                'debit' => $item['jumlah'],
                'kredit' => 0,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ];
        })->push([
            'id_impor_jurnal_perkiraan' => $batchId,
            'id_akun_perkiraan' => $akunKas->id_akun_perkiraan,
            'tanggal' => $tanggal,
            'nomor_transaksi' => $nomorTransaksi,
            'tipe_transaksi' => 'Jurnal Biaya',
            'urutan_detail' => $detail->count() + 1,
            'deskripsi' => 'Pembayaran biaya dari ' . $akunKas->nama,
            'debit' => 0,
            'kredit' => $total,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ])->all();

        DB::table('jurnal_perkiraan')->insert($journalRows);
    }

    private function bacaExcelBiaya($file): array
    {
        $sheet = $this->sheetImport($file, 'Template Import Biaya');
        $rows = $this->barisSheetExcel($sheet);
        $headers = array_map(fn ($value) => $this->normalisasiExcel($value), array_shift($rows) ?? []);
        $columns = [];
        foreach (['via', 'tanggal', 'akun', 'keterangan', 'debit', 'kredit'] as $name) {
            $index = array_search($name, $headers, true);
            if ($index === false) {
                throw ValidationException::withMessages(['file_biaya' => 'Kolom wajib tidak ditemukan: ' . ucfirst($name) . '.']);
            }
            $columns[$name] = $index;
        }

        $akunBiaya = $this->akunBiayaAktif();
        $akunByName = $akunBiaya->keyBy(fn ($akun) => $this->normalisasiExcel($akun->nama));
        $akunKas = $this->akunKasBankAktif()->keyBy('kode_perkiraan');
        $output = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            if (collect($row)->every(fn ($value) => $value === null || trim((string) $value) === '')) {
                continue;
            }
            $via = trim((string) ($row[$columns['via']] ?? ''));
            $tanggal = $this->tanggalExcel($row[$columns['tanggal']] ?? null);
            $akunExcel = trim((string) ($row[$columns['akun']] ?? ''));
            $keterangan = trim((string) ($row[$columns['keterangan']] ?? ''));
            $debit = $this->nominalExcel($row[$columns['debit']] ?? null);
            $jumlah = $this->nominalExcel($row[$columns['kredit']] ?? null);
            if ($jumlah <= 0) {
                continue;
            }
            if ($this->barisExcelKuning($sheet, $line)) {
                $output[] = ['line' => $line, 'can_import' => false, 'status' => 'Lewati: sudah kuning', 'jumlah' => $jumlah];
                continue;
            }

            $paymentCode = str_contains(strtolower($via), 'bank') ? '110113' : (str_contains(strtolower($via), 'cash') || str_contains(strtolower($via), 'kas') ? '110102' : null);
            $skipPurchase = preg_match('/\bbiaya\s+(pakan|rak telur)\b/i', $akunExcel);
            $akunMatch = $akunByName->get($this->normalisasiExcel($akunExcel));
            $status = 'Siap';
            $canImport = true;

            if (! $tanggal || $jumlah <= 0) {
                $status = 'Lewati: tanggal atau Kredit kosong';
                $canImport = false;
            } elseif ($debit > 0) {
                $status = 'Lewati: Debit juga terisi';
                $canImport = false;
            } elseif (! $paymentCode || ! $akunKas->has($paymentCode)) {
                $status = 'Lewati: pembayaran Bank/Cash tidak cocok';
                $canImport = false;
            } elseif ($skipPurchase) {
                $status = 'Lewati: pakan/rak telur masuk Faktur Pembelian';
                $canImport = false;
            } elseif ($akunExcel === '') {
                $status = 'Lewati: Akun Excel kosong';
                $canImport = false;
            } elseif ($this->biayaSudahAda($paymentCode, $tanggal, $keterangan, $jumlah)) {
                $status = 'Lewati: sudah ada di jurnal biaya';
                $canImport = false;
            } elseif (! $akunMatch) {
                $status = 'Pilih akun biaya';
            }

            $output[] = [
                'line' => $line,
                'can_import' => $canImport,
                'selected' => $canImport && (bool) $akunMatch,
                'status' => $status,
                'tanggal' => $tanggal,
                'via' => $via,
                'payment_code' => $paymentCode,
                'akun_excel' => $akunExcel,
                'id_akun_biaya' => $akunMatch?->id_akun_perkiraan,
                'keterangan' => $keterangan,
                'jumlah' => $jumlah,
            ];
        }

        return $output;
    }

    private function normalisasiExcel($value): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', (string) $value)));
    }

    /** File template: baca sheet template walau yang aktif saat disimpan sheet "Contoh Pengisian". File lain (daily report): sheet aktif. */
    private function sheetImport($file, string $namaSheetTemplate)
    {
        $spreadsheet = IOFactory::load($file->getPathname());

        return $spreadsheet->getSheetByName($namaSheetTemplate) ?? $spreadsheet->getActiveSheet();
    }

    /** Nilai mentah per baris; rumus pakai hasil tersimpan di file agar rumus rusak/eksternal tidak bikin error. */
    private function barisSheetExcel($sheet): array
    {
        $kolomAkhir = $sheet->getHighestDataColumn();
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $values = [];
            foreach ($row->getCellIterator('A', $kolomAkhir) as $cell) {
                $values[] = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
            }
            $rows[] = $values;
        }

        return $rows;
    }

    private function tanggalExcel($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null; // Carbon::parse('') = hari ini
        }

        try {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d');
            }
            if (is_numeric($value)) {
                return ExcelDate::excelToDateTimeObject($value)->format('Y-m-d');
            }

            return Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function nominalExcel($value): float
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $value = preg_replace('/[^0-9,.-]/', '', (string) $value);
        if (! str_contains($value, '.') && ! str_contains($value, ',') && is_numeric($value)) {
            return (float) $value;
        }
        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');
        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($lastDot !== false) {
            $value = strlen($value) - $lastDot - 1 === 3 ? str_replace('.', '', $value) : $value;
        } elseif ($lastComma !== false) {
            $value = strlen($value) - $lastComma - 1 === 3 ? str_replace(',', '', $value) : str_replace(',', '.', $value);
        } else {
            $value = trim($value);
        }

        return (float) $value;
    }

    private function barisExcelKuning($sheet, int $row): bool
    {
        if ($row > $sheet->getHighestRow()) {
            return false;
        }

        foreach ($sheet->getRowIterator($row, $row) as $sheetRow) {
            foreach ($sheetRow->getCellIterator() as $cell) {
                $color = strtoupper((string) $cell->getStyle()->getFill()->getStartColor()->getRGB());
                if (in_array($color, ['FFFF00', 'FFFFFF00'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function editBiaya(string $nomor_transaksi): View
    {
        $rows = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('j.tipe_transaksi', 'Jurnal Biaya')
            ->where('j.nomor_transaksi', $nomor_transaksi)
            ->orderBy('j.urutan_detail')
            ->get([
                'j.*',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ]);

        abort_if($rows->isEmpty(), 404, 'Transaksi biaya tidak ditemukan.');

        $kasRow = $rows->first(fn($r) => (float) $r->kredit > 0 && (float) $r->debit == 0);
        $debitRows = $rows->filter(fn($r) => (float) $r->debit > 0)->values();

        $detail = $debitRows->map(function ($r) {
            return [
                'id_akun_biaya' => $r->id_akun_perkiraan,
                'keterangan' => $r->deskripsi,
                'jumlah' => (float) $r->debit,
            ];
        })->all();

        return view('pembukuan_baru.jurnal_umum.edit_biaya', [
            'title' => 'Edit Jurnal Biaya',
            'nomor_transaksi' => $nomor_transaksi,
            'tanggal' => $rows->first()->tanggal,
            'id_akun_kas' => $kasRow?->id_akun_perkiraan,
            'detail' => $detail,
            'akunBiaya' => $this->akunBiayaAktif(),
            'akunKas' => $this->akunKasBankAktif(),
        ]);
    }

    public function updateBiaya(Request $request, string $nomor_transaksi): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'id_akun_kas' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.id_akun_biaya' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail.*.keterangan' => ['required', 'string', 'max:255'],
            'detail.*.jumlah' => ['required', 'numeric', 'min:0.01'],
        ]);

        $detail = collect($validated['detail'])
            ->map(function ($item) {
                return [
                    'id_akun_biaya' => (int) $item['id_akun_biaya'],
                    'keterangan' => trim($item['keterangan']),
                    'jumlah' => round((float) $item['jumlah'], 2),
                ];
            })
            ->filter(fn($item) => $item['jumlah'] > 0)
            ->values();

        $akunKas = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_kas'])
            ->where('aktif', 1)
            ->first();

        $akunBiaya = DB::table('akun_perkiraan')
            ->whereIn('id_akun_perkiraan', $detail->pluck('id_akun_biaya')->unique()->all())
            ->whereIn('tipe_akun', ['EXPS', 'OEXP', 'COGS'])
            ->whereNotExists($this->subAkun())
            ->where('aktif', 1)
            ->get()
            ->keyBy('id_akun_perkiraan');

        if ($detail->isEmpty() || ! $akunKas || $akunBiaya->count() !== $detail->pluck('id_akun_biaya')->unique()->count()) {
            return back()
                ->withErrors(['akun' => 'Akun pembayaran atau salah satu akun biaya belum tersedia/aktif.'])
                ->withInput();
        }

        // Vaksin wajib lewat stok (Faktur Pembelian -> 110521), bukan beban langsung.
        if ($akunBiaya->contains(fn ($akun) => $akun->kode_perkiraan === '5102-02')) {
            return back()
                ->withErrors(['akun' => 'Pembelian vaksin wajib lewat Faktur Pembelian (otomatis masuk akun 110521). Akun 5102-02 hanya untuk Pemakaian Vaksin.'])
                ->withInput();
        }

        $total = round($detail->sum('jumlah'), 2);

        DB::transaction(function () use ($validated, $nomor_transaksi, $detail, $akunBiaya, $akunKas, $total) {
            $sekarang = now();

            $batchId = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Jurnal Biaya')
                ->value('id_impor_jurnal_perkiraan');

            if ($batchId) {
                DB::table('jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->where('tipe_transaksi', 'Jurnal Biaya')
                    ->delete();

                DB::table('impor_jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->update([
                        'nama_file' => 'Jurnal biaya ' . $validated['nomor_transaksi'],
                        'periode_awal' => $validated['tanggal'],
                        'periode_akhir' => $validated['tanggal'],
                        'jumlah_transaksi' => 1,
                        'jumlah_detail' => $detail->count() + 1,
                        'total_debit' => $total,
                        'total_kredit' => $total,
                        'updated_at' => $sekarang,
                    ]);
            } else {
                $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                    'nama_file' => 'Jurnal biaya ' . $validated['nomor_transaksi'],
                    'hash_file' => hash('sha256', 'jurnal-biaya|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                    'periode_awal' => $validated['tanggal'],
                    'periode_akhir' => $validated['tanggal'],
                    'jumlah_transaksi' => 1,
                    'jumlah_detail' => $detail->count() + 1,
                    'total_debit' => $total,
                    'total_kredit' => $total,
                    'status' => 'aktif',
                    'diimpor_oleh' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }

            $rows = $detail->map(function ($item, $index) use ($batchId, $validated, $akunBiaya, $sekarang) {
                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunBiaya[$item['id_akun_biaya']]->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Jurnal Biaya',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => $item['keterangan'],
                    'debit' => $item['jumlah'],
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->push([
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunKas->id_akun_perkiraan,
                'tanggal' => $validated['tanggal'],
                'nomor_transaksi' => $validated['nomor_transaksi'],
                'tipe_transaksi' => 'Jurnal Biaya',
                'urutan_detail' => $detail->count() + 1,
                'deskripsi' => 'Pembayaran biaya dari ' . $akunKas->nama,
                'debit' => 0,
                'kredit' => $total,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ])->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'biaya'])
            ->with('sukses', 'Jurnal biaya berhasil diperbarui.');
    }

    public function destroyBiaya(string $nomor_transaksi): RedirectResponse
    {
        DB::transaction(function () use ($nomor_transaksi) {
            $batchIds = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Jurnal Biaya')
                ->pluck('id_impor_jurnal_perkiraan')
                ->filter()
                ->unique();

            DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Jurnal Biaya')
                ->delete();

            if ($batchIds->isNotEmpty()) {
                DB::table('impor_jurnal_perkiraan')
                    ->whereIn('id_impor_jurnal_perkiraan', $batchIds)
                    ->delete();
            }
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'biaya'])
            ->with('sukses', 'Jurnal biaya berhasil dihapus.');
    }

    public function destroyPenyesuaian(string $nomor_transaksi): RedirectResponse
    {
        DB::transaction(function () use ($nomor_transaksi) {
            $batchIds = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->pluck('id_impor_jurnal_perkiraan')
                ->filter()
                ->unique();

            DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->delete();

            if ($batchIds->isNotEmpty()) {
                DB::table('impor_jurnal_perkiraan')
                    ->whereIn('id_impor_jurnal_perkiraan', $batchIds)
                    ->delete();
            }
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'penyesuaian'])
            ->with('sukses', 'Jurnal penyesuaian berhasil dihapus.');
    }

    /** Ubah deskripsi semua baris satu transaksi Import Accurate. Izin sama dengan edit jurnal manual (226). */
    public function updateImporAccurate(Request $request): RedirectResponse
    {
        abort_unless(! empty(\SettingHal::btnHal(226, auth()->id())), 403);

        $validated = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:255'],
        ]);

        $jumlah = DB::table('jurnal_perkiraan')
            ->where('tanggal', $validated['tanggal'])
            ->where('nomor_transaksi', $validated['nomor_transaksi'])
            ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
            ->update(['deskripsi' => $validated['deskripsi'] ?? null, 'updated_at' => now()]);

        abort_if($jumlah === 0, 404);

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'import-accurate'])
            ->with('sukses', "Deskripsi {$jumlah} baris transaksi {$validated['nomor_transaksi']} berhasil diubah.");
    }

    /**
     * Hapus satu transaksi Import Accurate (semua barisnya pada tanggal dan nomor itu).
     * Batch impor tidak dihapus, karena satu batch bisa berisi banyak transaksi lain. Izin sama dengan hapus jurnal manual (227).
     */
    public function destroyImporAccurate(Request $request): RedirectResponse
    {
        abort_unless(! empty(\SettingHal::btnHal(227, auth()->id())), 403);

        $validated = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
        ]);

        $jumlah = DB::table('jurnal_perkiraan')
            ->where('tanggal', $validated['tanggal'])
            ->where('nomor_transaksi', $validated['nomor_transaksi'])
            ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
            ->delete();

        abort_if($jumlah === 0, 404);

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'import-accurate'])
            ->with('sukses', "Transaksi {$validated['nomor_transaksi']} ({$jumlah} baris) berhasil dihapus.");
    }

    /** Form edit satu transaksi Import Accurate (semua baris), memakai form jurnal umum manual. Izin sama dengan edit jurnal manual (226). */
    public function editImporAccurate(int $id): View
    {
        abort_unless(! empty(\SettingHal::btnHal(226, auth()->id())), 403);

        $anchor = DB::table('jurnal_perkiraan')
            ->where('id_jurnal_perkiraan', $id)
            ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
            ->first(['tanggal', 'nomor_transaksi']);

        abort_unless($anchor, 404);

        $rows = DB::table('jurnal_perkiraan')
            ->where('tanggal', $anchor->tanggal)
            ->where('nomor_transaksi', $anchor->nomor_transaksi)
            ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
            ->orderBy('urutan_detail')
            ->orderBy('id_jurnal_perkiraan')
            ->get();

        return view('pembukuan_baru.jurnal_umum.create', [
            'title' => 'Edit Jurnal Import Accurate',
            'isEdit' => true,
            'batchManual' => null,
            'formAction' => route('pembukuan-baru.jurnal-umum.import-accurate.save', $id),
            'noTransaksi' => $anchor->nomor_transaksi,
            'jurnalTanggal' => $anchor->tanggal,
            'detailAwal' => $rows->map(fn($row) => [
                'id_akun_perkiraan' => $row->id_akun_perkiraan,
                'deskripsi' => $row->deskripsi,
                'debit' => (float) $row->debit,
                'kredit' => (float) $row->kredit,
            ])->all(),
            'akun' => DB::table('akun_perkiraan')
                ->where('aktif', 1)
                ->orderBy('kode_perkiraan')
                ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']),
        ]);
    }

    /** Simpan ulang semua baris satu transaksi Import Accurate. Izin sama dengan edit jurnal manual (226). */
    public function saveImporAccurate(Request $request, int $id): RedirectResponse
    {
        abort_unless(! empty(\SettingHal::btnHal(226, auth()->id())), 403);

        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string'],
            'detail' => ['required', 'array', 'min:2'],
            'detail.*.id_akun_perkiraan' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail.*.deskripsi' => ['nullable', 'string'],
            'detail.*.debit' => ['nullable', 'numeric', 'min:0'],
            'detail.*.kredit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $detail = collect($validated['detail'])->values()->map(function ($item) {
            $item['debit'] = round((float) ($item['debit'] ?? 0), 2);
            $item['kredit'] = round((float) ($item['kredit'] ?? 0), 2);
            return $item;
        })->filter(fn($item) => $item['debit'] > 0 || $item['kredit'] > 0)->values();

        if ($detail->count() < 2) {
            return back()->withErrors(['detail' => 'Minimal isi 2 baris jurnal.'])->withInput();
        }

        if (round($detail->sum('debit') - $detail->sum('kredit'), 2) !== 0.0) {
            return back()->withErrors(['detail' => 'Total debit dan kredit harus sama.'])->withInput();
        }

        DB::transaction(function () use ($id, $validated, $detail) {
            $anchor = DB::table('jurnal_perkiraan')
                ->where('id_jurnal_perkiraan', $id)
                ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
                ->lockForUpdate()
                ->first(['tanggal', 'nomor_transaksi', 'tipe_transaksi', 'id_impor_jurnal_perkiraan']);

            abort_unless($anchor, 404);

            DB::table('jurnal_perkiraan')
                ->where('tanggal', $anchor->tanggal)
                ->where('nomor_transaksi', $anchor->nomor_transaksi)
                ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
                ->delete();

            $sekarang = now();
            DB::table('jurnal_perkiraan')->insert(
                $detail->map(fn($item, $index) => [
                    'id_impor_jurnal_perkiraan' => $anchor->id_impor_jurnal_perkiraan,
                    'id_akun_perkiraan' => $item['id_akun_perkiraan'],
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => $anchor->tipe_transaksi,
                    'urutan_detail' => $index + 1,
                    'deskripsi' => ($item['deskripsi'] ?? null) ?: ($validated['keterangan'] ?? null),
                    'debit' => $item['debit'],
                    'kredit' => $item['kredit'],
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ])->all()
            );
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'import-accurate'])
            ->with('sukses', 'Jurnal import Accurate berhasil diperbarui.');
    }

    /** Hapus satu baris jurnal Import Accurate berdasarkan id baris. Izin sama dengan hapus jurnal manual (227). */
    public function destroyImporAccurateBaris(int $id): RedirectResponse
    {
        abort_unless(! empty(\SettingHal::btnHal(227, auth()->id())), 403);

        $jumlah = DB::table('jurnal_perkiraan')
            ->where('id_jurnal_perkiraan', $id)
            ->whereIn('tipe_transaksi', self::TIPE_IMPOR_ACCURATE)
            ->delete();

        abort_if($jumlah === 0, 404);

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'import-accurate'])
            ->with('sukses', 'Baris transaksi Import Accurate berhasil dihapus.');
    }

    public function createAktivaGantung(): View
    {
        return view('pembukuan_baru.jurnal_umum.create_aktiva_gantung', [
            'title' => 'Tambah Aktiva Gantung',
            'noTransaksi' => $this->generateNomorAktivaGantung(),
            'asetGantung' => DB::table('aktiva_gantung')
                ->where('status', 'gantung')
                ->orderBy('nama_aset')
                ->get(['id', 'kode', 'nama_aset']),
            'akunAktivaGantung' => $this->akunAktivaGantungSemua(),
            'akunAktivaGantungDefault' => $this->akunAktivaGantungDefault(),
            'akunKas' => $this->akunKasBankAktif(),
        ]);
    }

    public function storeAktivaGantung(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'mode_aset' => ['required', 'in:baru,lama'],
            'aktiva_gantung_id' => ['nullable', 'required_if:mode_aset,lama', 'exists:aktiva_gantung,id'],
            'nama_aset' => ['nullable', 'required_if:mode_aset,baru', 'string', 'max:255'],
            'keterangan_aset' => ['nullable', 'string'],
            'id_akun_aktiva_gantung' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'id_akun_kas' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.keterangan' => ['required', 'string', 'max:255'],
            'detail.*.jumlah' => ['required', 'numeric', 'min:0.01'],
        ]);

        $detail = collect($validated['detail'])
            ->map(function ($item) {
                return [
                    'keterangan' => trim($item['keterangan']),
                    'jumlah' => round((float) $item['jumlah'], 2),
                ];
            })
            ->filter(fn($item) => $item['jumlah'] > 0)
            ->values();

        $akunAktiva = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_aktiva_gantung'])
            ->where('aktif', 1)
            ->first() ?? $this->akunAktivaGantungDefault();

        $akunKas = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_kas'])
            ->where('aktif', 1)
            ->first();

        if ($detail->isEmpty() || ! $akunAktiva || ! $akunKas) {
            return back()
                ->withErrors(['akun' => 'Akun aktiva gantung atau akun pembayaran belum tersedia/aktif.'])
                ->withInput();
        }

        $total = round($detail->sum('jumlah'), 2);

        DB::transaction(function () use ($validated, $detail, $akunAktiva, $akunKas, $total) {
            $sekarang = now();
            $asetId = $validated['mode_aset'] === 'lama'
                ? (int) $validated['aktiva_gantung_id']
                : DB::table('aktiva_gantung')->insertGetId([
                    'kode' => $this->generateKodeAktivaGantung(),
                    'nama_aset' => trim($validated['nama_aset']),
                    'keterangan' => $validated['keterangan_aset'] ?? null,
                    'status' => 'gantung',
                    'created_by' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);

            $aset = DB::table('aktiva_gantung')->where('id', $asetId)->first();
            $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                'nama_file' => 'Aktiva gantung ' . $aset->nama_aset . ' ' . $validated['nomor_transaksi'],
                'hash_file' => hash('sha256', 'aktiva-gantung|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                'periode_awal' => $validated['tanggal'],
                'periode_akhir' => $validated['tanggal'],
                'jumlah_transaksi' => 1,
                'jumlah_detail' => $detail->count() + 1,
                'total_debit' => $total,
                'total_kredit' => $total,
                'status' => 'aktif',
                'diimpor_oleh' => auth()->id(),
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);

            DB::table('aktiva_gantung_transaksi')->insert($detail->map(function ($item) use ($asetId, $validated, $akunAktiva, $akunKas, $batchId, $sekarang) {
                return [
                    'aktiva_gantung_id' => $asetId,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'id_akun_aktiva_gantung' => $akunAktiva->id_akun_perkiraan,
                    'id_akun_kas' => $akunKas->id_akun_perkiraan,
                    'jumlah' => $item['jumlah'],
                    'keterangan' => $item['keterangan'],
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'created_by' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->all());

            $rows = $detail->map(function ($item, $index) use ($batchId, $validated, $akunAktiva, $aset, $sekarang) {
                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunAktiva->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Aktiva Gantung',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => 'Biaya aktiva gantung ' . $aset->nama_aset . ' - ' . $item['keterangan'],
                    'debit' => $item['jumlah'],
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->push([
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunKas->id_akun_perkiraan,
                'tanggal' => $validated['tanggal'],
                'nomor_transaksi' => $validated['nomor_transaksi'],
                'tipe_transaksi' => 'Aktiva Gantung',
                'urutan_detail' => $detail->count() + 1,
                'deskripsi' => 'Pembayaran aktiva gantung ' . $aset->nama_aset . ' dari ' . $akunKas->nama,
                'debit' => 0,
                'kredit' => $total,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ])->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'aktiva-gantung'])
            ->with('sukses', 'Aktiva gantung berhasil ditambahkan.');
    }

    public function editAktivaGantungTransaksi(string $nomor_transaksi): View
    {
        $transaksiList = DB::table('aktiva_gantung_transaksi')
            ->where('nomor_transaksi', $nomor_transaksi)
            ->orderBy('id')
            ->get();

        abort_if($transaksiList->isEmpty(), 404, 'Transaksi aktiva gantung tidak ditemukan.');

        $first = $transaksiList->first();

        $detail = $transaksiList->map(function ($item) {
            return [
                'keterangan' => $item->keterangan,
                'jumlah' => (float) $item->jumlah,
            ];
        })->all();

        return view('pembukuan_baru.jurnal_umum.edit_aktiva_gantung', [
            'title' => 'Edit Biaya Aktiva Gantung',
            'nomor_transaksi' => $nomor_transaksi,
            'tanggal' => $first->tanggal,
            'aktiva_gantung_id' => $first->aktiva_gantung_id,
            'id_akun_kas' => $first->id_akun_kas,
            'detail' => $detail,
            'asetGantung' => DB::table('aktiva_gantung')
                ->orderBy('nama_aset')
                ->get(['id', 'kode', 'nama_aset']),
            'akunAktivaGantung' => $this->akunAktivaGantungDefault(),
            'akunKas' => $this->akunKasBankAktif(),
        ]);
    }

    public function updateAktivaGantungTransaksi(Request $request, string $nomor_transaksi): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'aktiva_gantung_id' => ['required', 'exists:aktiva_gantung,id'],
            'id_akun_kas' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.keterangan' => ['required', 'string', 'max:255'],
            'detail.*.jumlah' => ['required', 'numeric', 'min:0.01'],
        ]);

        $detail = collect($validated['detail'])
            ->map(function ($item) {
                return [
                    'keterangan' => trim($item['keterangan']),
                    'jumlah' => round((float) $item['jumlah'], 2),
                ];
            })
            ->filter(fn($item) => $item['jumlah'] > 0)
            ->values();

        $akunAktiva = $this->akunAktivaGantungDefault();
        $akunKas = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_kas'])
            ->where('aktif', 1)
            ->first();

        if ($detail->isEmpty() || ! $akunAktiva || ! $akunKas) {
            return back()
                ->withErrors(['akun' => 'Akun aktiva gantung atau akun pembayaran belum tersedia/aktif.'])
                ->withInput();
        }

        $total = round($detail->sum('jumlah'), 2);

        DB::transaction(function () use ($validated, $nomor_transaksi, $detail, $akunAktiva, $akunKas, $total) {
            $sekarang = now();
            $asetId = (int) $validated['aktiva_gantung_id'];
            $aset = DB::table('aktiva_gantung')->where('id', $asetId)->first();

            $batchId = DB::table('aktiva_gantung_transaksi')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->value('id_impor_jurnal_perkiraan');

            if (! $batchId) {
                $batchId = DB::table('jurnal_perkiraan')
                    ->where('nomor_transaksi', $nomor_transaksi)
                    ->where('tipe_transaksi', 'Aktiva Gantung')
                    ->value('id_impor_jurnal_perkiraan');
            }

            if ($batchId) {
                DB::table('impor_jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->update([
                        'nama_file' => 'Aktiva gantung ' . $aset->nama_aset . ' ' . $validated['nomor_transaksi'],
                        'periode_awal' => $validated['tanggal'],
                        'periode_akhir' => $validated['tanggal'],
                        'jumlah_transaksi' => 1,
                        'jumlah_detail' => $detail->count() + 1,
                        'total_debit' => $total,
                        'total_kredit' => $total,
                        'updated_at' => $sekarang,
                    ]);

                DB::table('jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->where('tipe_transaksi', 'Aktiva Gantung')
                    ->delete();
            } else {
                $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                    'nama_file' => 'Aktiva gantung ' . $aset->nama_aset . ' ' . $validated['nomor_transaksi'],
                    'hash_file' => hash('sha256', 'aktiva-gantung|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                    'periode_awal' => $validated['tanggal'],
                    'periode_akhir' => $validated['tanggal'],
                    'jumlah_transaksi' => 1,
                    'jumlah_detail' => $detail->count() + 1,
                    'total_debit' => $total,
                    'total_kredit' => $total,
                    'status' => 'aktif',
                    'diimpor_oleh' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }

            DB::table('aktiva_gantung_transaksi')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->delete();

            DB::table('aktiva_gantung_transaksi')->insert($detail->map(function ($item) use ($asetId, $validated, $akunAktiva, $akunKas, $batchId, $sekarang) {
                return [
                    'aktiva_gantung_id' => $asetId,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'id_akun_aktiva_gantung' => $akunAktiva->id_akun_perkiraan,
                    'id_akun_kas' => $akunKas->id_akun_perkiraan,
                    'jumlah' => $item['jumlah'],
                    'keterangan' => $item['keterangan'],
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'created_by' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->all());

            $rows = $detail->map(function ($item, $index) use ($batchId, $validated, $akunAktiva, $aset, $sekarang) {
                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunAktiva->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Aktiva Gantung',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => 'Biaya aktiva gantung ' . $aset->nama_aset . ' - ' . $item['keterangan'],
                    'debit' => $item['jumlah'],
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->push([
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunKas->id_akun_perkiraan,
                'tanggal' => $validated['tanggal'],
                'nomor_transaksi' => $validated['nomor_transaksi'],
                'tipe_transaksi' => 'Aktiva Gantung',
                'urutan_detail' => $detail->count() + 1,
                'deskripsi' => 'Pembayaran aktiva gantung ' . $aset->nama_aset . ' dari ' . $akunKas->nama,
                'debit' => 0,
                'kredit' => $total,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ])->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'aktiva-gantung'])
            ->with('sukses', 'Biaya aktiva gantung berhasil diperbarui.');
    }

    public function destroyAktivaGantungTransaksi(string $nomor_transaksi): RedirectResponse
    {
        DB::transaction(function () use ($nomor_transaksi) {
            $batchIds = DB::table('aktiva_gantung_transaksi')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->pluck('id_impor_jurnal_perkiraan')
                ->concat(
                    DB::table('jurnal_perkiraan')
                        ->where('nomor_transaksi', $nomor_transaksi)
                        ->where('tipe_transaksi', 'Aktiva Gantung')
                        ->pluck('id_impor_jurnal_perkiraan')
                )
                ->filter()
                ->unique();

            DB::table('aktiva_gantung_transaksi')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->delete();

            DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Aktiva Gantung')
                ->delete();

            if ($batchIds->isNotEmpty()) {
                DB::table('impor_jurnal_perkiraan')
                    ->whereIn('id_impor_jurnal_perkiraan', $batchIds)
                    ->delete();
            }
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'aktiva-gantung'])
            ->with('sukses', 'Transaksi aktiva gantung berhasil dihapus.');
    }

    public function updateAktivaGantungAset(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'nama_aset' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string'],
            'status' => ['required', 'in:gantung,selesai,dibatalkan'],
        ]);

        DB::table('aktiva_gantung')
            ->where('id', $id)
            ->update([
                'nama_aset' => trim($validated['nama_aset']),
                'keterangan' => $validated['keterangan'] ?? null,
                'status' => $validated['status'],
                'updated_at' => now(),
            ]);

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'aktiva-gantung'])
            ->with('sukses', 'Data aset aktiva gantung berhasil diperbarui.');
    }

    public function destroyAktivaGantungAset(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id) {
            $transaksi = DB::table('aktiva_gantung_transaksi')
                ->where('aktiva_gantung_id', $id)
                ->get();

            $nomorTransaksi = $transaksi->pluck('nomor_transaksi')->unique();
            $batchIds = $transaksi->pluck('id_impor_jurnal_perkiraan')->filter()->unique();

            if ($nomorTransaksi->isNotEmpty()) {
                DB::table('jurnal_perkiraan')
                    ->whereIn('nomor_transaksi', $nomorTransaksi)
                    ->where('tipe_transaksi', 'Aktiva Gantung')
                    ->delete();
            }

            if ($batchIds->isNotEmpty()) {
                DB::table('impor_jurnal_perkiraan')
                    ->whereIn('id_impor_jurnal_perkiraan', $batchIds)
                    ->delete();
            }

            DB::table('aktiva_gantung_transaksi')
                ->where('aktiva_gantung_id', $id)
                ->delete();

            DB::table('aktiva_gantung')
                ->where('id', $id)
                ->delete();
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'aktiva-gantung'])
            ->with('sukses', 'Aset aktiva gantung beserta transaksinya berhasil dihapus.');
    }

    public function createPembalikAktivaGantung(): View
    {
        return view('pembukuan_baru.jurnal_umum.create_pembalik_aktiva_gantung', [
            'title' => 'Buat Pembalik Aktiva Gantung',
            'noTransaksi' => $this->generateNomorPembalikAktivaGantung(),
            'asetGantung' => $this->asetGantungDenganSaldo(),
            'akunAktivaGantungDefault' => $this->akunAktivaGantungDefault(),
            'akunAktivaGantung' => $this->akunAktivaGantungSemua(),
            'akunAset' => $this->akunAsetTetapAktif(),
            'kelompokAktiva' => DB::table('kelompok_aktiva')->orderBy('id_kelompok')->get(),
        ]);
    }

    public function storePembalikAktivaGantung(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'aktiva_gantung_id' => ['required', 'exists:aktiva_gantung,id'],
            'id_akun_aktiva_gantung' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'id_akun_aset' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'nominal' => ['required', 'numeric', 'min:0.01'],
            'keterangan' => ['nullable', 'string'],
            'status_aset_gantung' => ['nullable', 'string', 'in:selesai,gantung'],
            'simpan_ke_master_aktiva' => ['nullable', 'in:0,1'],
            'id_kelompok_aktiva' => ['nullable', 'required_if:simpan_ke_master_aktiva,1', 'exists:kelompok_aktiva,id_kelompok'],
        ]);

        $nominal = round((float) $validated['nominal'], 2);
        $aset = DB::table('aktiva_gantung')->where('id', $validated['aktiva_gantung_id'])->first();
        $akunAset = DB::table('akun_perkiraan')->where('id_akun_perkiraan', $validated['id_akun_aset'])->where('aktif', 1)->first();
        $akunAktivaGantung = DB::table('akun_perkiraan')->where('id_akun_perkiraan', $validated['id_akun_aktiva_gantung'])->where('aktif', 1)->first();

        if (! $aset || ! $akunAset || ! $akunAktivaGantung) {
            return back()
                ->withErrors(['akun' => 'Aset gantung atau salah satu akun perkiraan belum valid/aktif.'])
                ->withInput();
        }

        DB::transaction(function () use ($validated, $aset, $akunAset, $akunAktivaGantung, $nominal) {
            $sekarang = now();

            if (($validated['status_aset_gantung'] ?? 'selesai') === 'selesai') {
                DB::table('aktiva_gantung')
                    ->where('id', $aset->id)
                    ->update([
                        'status' => 'selesai',
                        'updated_at' => $sekarang,
                    ]);
            }

            $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                'nama_file' => 'Pembalik aktiva gantung ' . $aset->nama_aset . ' ' . $validated['nomor_transaksi'],
                'hash_file' => hash('sha256', 'pembalik-aktiva-gantung|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                'periode_awal' => $validated['tanggal'],
                'periode_akhir' => $validated['tanggal'],
                'jumlah_transaksi' => 1,
                'jumlah_detail' => 2,
                'total_debit' => $nominal,
                'total_kredit' => $nominal,
                'status' => 'aktif',
                'diimpor_oleh' => auth()->id(),
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);

            $deskripsiDebit = $validated['keterangan'] ?: "Pembalikan aktiva gantung {$aset->nama_aset} ke aset {$akunAset->nama}";
            $deskripsiKredit = $validated['keterangan'] ?: "Pembalikan aktiva gantung {$aset->nama_aset}";

            $rows = [
                [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunAset->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Pembalik Aktiva Gantung',
                    'urutan_detail' => 1,
                    'deskripsi' => $deskripsiDebit,
                    'debit' => $nominal,
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ],
                [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunAktivaGantung->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Pembalik Aktiva Gantung',
                    'urutan_detail' => 2,
                    'deskripsi' => $deskripsiKredit,
                    'debit' => 0,
                    'kredit' => $nominal,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ],
            ];

            DB::table('jurnal_perkiraan')->insert($rows);

            if (! empty($validated['simpan_ke_master_aktiva']) && ! empty($validated['id_kelompok_aktiva'])) {
                $kelompok = DB::table('kelompok_aktiva')->where('id_kelompok', $validated['id_kelompok_aktiva'])->first();
                $tarif = (float) ($kelompok?->tarif ?? 0);
                $biayaDepresiasi = round($nominal * $tarif, 2);

                DB::table('aktiva_pembukuan_baru')->insert([
                    'id_akun_aset' => $validated['id_akun_aset'],
                    'id_kelompok' => $validated['id_kelompok_aktiva'],
                    'nm_aktiva' => $aset->nama_aset,
                    'tgl' => $validated['tanggal'],
                    'h_perolehan' => $nominal,
                    'biaya_depresiasi' => $biayaDepresiasi,
                    'admin' => auth()->user()->name ?? 'Admin',
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembalik-aktiva-gantung'])
            ->with('sukses', 'Pembalik aktiva gantung berhasil disimpan.');
    }

    public function editPembalikAktivaGantung(string $nomor_transaksi): View
    {
        $rows = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('j.tipe_transaksi', 'Pembalik Aktiva Gantung')
            ->where('j.nomor_transaksi', $nomor_transaksi)
            ->orderBy('j.urutan_detail')
            ->get([
                'j.*',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ]);

        abort_if($rows->isEmpty(), 404, 'Transaksi pembalik aktiva gantung tidak ditemukan.');

        $debitRow = $rows->first(fn($r) => (float) $r->debit > 0);
        $kreditRow = $rows->first(fn($r) => (float) $r->kredit > 0);

        return view('pembukuan_baru.jurnal_umum.edit_pembalik_aktiva_gantung', [
            'title' => 'Edit Pembalik Aktiva Gantung',
            'nomor_transaksi' => $nomor_transaksi,
            'tanggal' => $rows->first()->tanggal,
            'id_akun_aset' => $debitRow?->id_akun_perkiraan,
            'id_akun_aktiva_gantung' => $kreditRow?->id_akun_perkiraan,
            'nominal' => (float) ($debitRow?->debit ?? $kreditRow?->kredit ?? 0),
            'keterangan' => $debitRow?->deskripsi ?? $kreditRow?->deskripsi ?? '',
            'akunAktivaGantung' => $this->akunAktivaGantungSemua(),
            'akunAset' => $this->akunAsetTetapAktif(),
        ]);
    }

    public function updatePembalikAktivaGantung(Request $request, string $nomor_transaksi): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'id_akun_aktiva_gantung' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'id_akun_aset' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'nominal' => ['required', 'numeric', 'min:0.01'],
            'keterangan' => ['nullable', 'string'],
        ]);

        $nominal = round((float) $validated['nominal'], 2);
        $akunAset = DB::table('akun_perkiraan')->where('id_akun_perkiraan', $validated['id_akun_aset'])->where('aktif', 1)->first();
        $akunAktivaGantung = DB::table('akun_perkiraan')->where('id_akun_perkiraan', $validated['id_akun_aktiva_gantung'])->where('aktif', 1)->first();

        if (! $akunAset || ! $akunAktivaGantung) {
            return back()
                ->withErrors(['akun' => 'Akun aset atau akun aktiva gantung belum valid/aktif.'])
                ->withInput();
        }

        DB::transaction(function () use ($validated, $nomor_transaksi, $akunAset, $akunAktivaGantung, $nominal) {
            $sekarang = now();

            $batchId = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembalik Aktiva Gantung')
                ->value('id_impor_jurnal_perkiraan');

            if ($batchId) {
                DB::table('jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->where('tipe_transaksi', 'Pembalik Aktiva Gantung')
                    ->delete();

                DB::table('impor_jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->update([
                        'nama_file' => 'Pembalik aktiva gantung ' . $validated['nomor_transaksi'],
                        'periode_awal' => $validated['tanggal'],
                        'periode_akhir' => $validated['tanggal'],
                        'jumlah_transaksi' => 1,
                        'jumlah_detail' => 2,
                        'total_debit' => $nominal,
                        'total_kredit' => $nominal,
                        'updated_at' => $sekarang,
                    ]);
            } else {
                $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                    'nama_file' => 'Pembalik aktiva gantung ' . $validated['nomor_transaksi'],
                    'hash_file' => hash('sha256', 'pembalik-aktiva-gantung|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                    'periode_awal' => $validated['tanggal'],
                    'periode_akhir' => $validated['tanggal'],
                    'jumlah_transaksi' => 1,
                    'jumlah_detail' => 2,
                    'total_debit' => $nominal,
                    'total_kredit' => $nominal,
                    'status' => 'aktif',
                    'diimpor_oleh' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }

            $deskripsiDebit = $validated['keterangan'] ?: "Pembalikan aktiva gantung ke aset {$akunAset->nama}";
            $deskripsiKredit = $validated['keterangan'] ?: "Pembalikan aktiva gantung";

            $rows = [
                [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunAset->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Pembalik Aktiva Gantung',
                    'urutan_detail' => 1,
                    'deskripsi' => $deskripsiDebit,
                    'debit' => $nominal,
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ],
                [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunAktivaGantung->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Pembalik Aktiva Gantung',
                    'urutan_detail' => 2,
                    'deskripsi' => $deskripsiKredit,
                    'debit' => 0,
                    'kredit' => $nominal,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ],
            ];

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembalik-aktiva-gantung'])
            ->with('sukses', 'Pembalik aktiva gantung berhasil diperbarui.');
    }

    public function destroyPembalikAktivaGantung(string $nomor_transaksi): RedirectResponse
    {
        DB::transaction(function () use ($nomor_transaksi) {
            $batchIds = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembalik Aktiva Gantung')
                ->pluck('id_impor_jurnal_perkiraan')
                ->filter()
                ->unique();

            DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembalik Aktiva Gantung')
                ->delete();

            if ($batchIds->isNotEmpty()) {
                DB::table('impor_jurnal_perkiraan')
                    ->whereIn('id_impor_jurnal_perkiraan', $batchIds)
                    ->delete();
            }
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembalik-aktiva-gantung'])
            ->with('sukses', 'Jurnal pembalik aktiva gantung berhasil dihapus.');
    }

    private function generateNomorTransaksi(): string
    {
        $prefix = 'JU-' . now()->format('Ymd') . '-';
        $last = DB::table('jurnal_perkiraan')
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->orderByDesc('nomor_transaksi')
            ->value('nomor_transaksi');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function generateNomorBiaya(): string
    {
        $prefix = 'JB-' . now()->format('Ymd') . '-';
        $last = DB::table('jurnal_perkiraan')
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->orderByDesc('nomor_transaksi')
            ->value('nomor_transaksi');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function generateNomorAktivaGantung(): string
    {
        $prefix = 'AG-' . now()->format('Ymd') . '-';
        $last = DB::table('jurnal_perkiraan')
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->orderByDesc('nomor_transaksi')
            ->value('nomor_transaksi');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function generateKodeAktivaGantung(): string
    {
        $prefix = 'AG-' . now()->format('Ymd') . '-';
        $last = DB::table('aktiva_gantung')
            ->where('kode', 'like', $prefix . '%')
            ->orderByDesc('kode')
            ->value('kode');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function akunBiayaAktif()
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->whereIn('tipe_akun', ['EXPS', 'OEXP', 'COGS'])
            ->whereNotNull('id_akun_induk')
            ->whereNotExists($this->subAkun())
            ->orderBy('kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama', 'tipe_akun']);
    }

    // Akun induk (punya sub-akun) hanya header; jurnal wajib ke sub-akun.
    private function subAkun(): \Closure
    {
        return fn ($query) => $query->from('akun_perkiraan as sub')
            ->whereColumn('sub.id_akun_induk', 'akun_perkiraan.id_akun_perkiraan');
    }

    private function akunKasBankAktif()
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->where(function ($query) {
                $query->where('kode_perkiraan', 'like', '1101%')
                    ->orWhere('nama', 'like', '%kas%')
                    ->orWhere('nama', 'like', '%bank%')
                    ->orWhere('nama', 'like', '%bca%');
            })
            ->whereNotNull('id_akun_induk')
            ->whereNotExists($this->subAkun())
            ->orderBy('kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']);
    }

    private function pelunasanHutangPayment(string $nomor_transaksi): ?object
    {
        $journal = DB::table('jurnal_perkiraan')
            ->where('nomor_transaksi', $nomor_transaksi)
            ->where('tipe_transaksi', 'Pelunasan Hutang Faktur Pembelian')
            ->where('kredit', '>', 0)
            ->orderBy('urutan_detail')
            ->first(['id_impor_jurnal_perkiraan']);

        if (! $journal) {
            return null;
        }

        return DB::table('pelunasan_faktur_pembelian')
            ->where('id_impor_jurnal_perkiraan', $journal->id_impor_jurnal_perkiraan)
            ->first(['tanggal_bayar', 'jumlah_bayar', 'id_akun_kas']);
    }

    private function akunAktivaGantungDefault(): ?object
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->where('kode_perkiraan', '110506')
            ->first(['id_akun_perkiraan', 'kode_perkiraan', 'nama']);
    }

    private function aktivaGantungData(
        string $tanggalAwal,
        string $tanggalAkhir,
        ?string $cari,
        bool $aktif
    ): array {
        $transaksiPeriode = DB::table('aktiva_gantung_transaksi')
            ->whereBetween('tanggal', [$tanggalAwal, $tanggalAkhir])
            ->select('aktiva_gantung_id')
            ->selectRaw('COUNT(*) as jumlah_transaksi')
            ->selectRaw('COALESCE(SUM(jumlah), 0) as total_periode')
            ->groupBy('aktiva_gantung_id');

        $transaksiSemua = DB::table('aktiva_gantung_transaksi')
            ->select('aktiva_gantung_id')
            ->selectRaw('COALESCE(SUM(jumlah), 0) as total_terkumpul')
            ->groupBy('aktiva_gantung_id');

        $summary = DB::table('aktiva_gantung as ag')
            ->leftJoinSub($transaksiPeriode, 'tp', 'tp.aktiva_gantung_id', '=', 'ag.id')
            ->when($cari, function ($query) use ($cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('ag.nama_aset', 'like', "%{$cari}%")
                        ->orWhere('ag.kode', 'like', "%{$cari}%");
                });
            })
            ->selectRaw('COUNT(DISTINCT ag.id) as jumlah_aset')
            ->selectRaw('COALESCE(SUM(tp.jumlah_transaksi), 0) as jumlah_detail')
            ->selectRaw('COALESCE(SUM(tp.total_periode), 0) as total_debit')
            ->first();

        $summary->total_kredit = $summary->total_debit ?? 0;

        if (! $aktif) {
            return [collect(), collect(), $summary];
        }

        $aktivaGantung = DB::table('aktiva_gantung as ag')
            ->leftJoinSub($transaksiPeriode, 'tp', 'tp.aktiva_gantung_id', '=', 'ag.id')
            ->leftJoinSub($transaksiSemua, 'ts', 'ts.aktiva_gantung_id', '=', 'ag.id')
            ->when($cari, function ($query) use ($cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('ag.nama_aset', 'like', "%{$cari}%")
                        ->orWhere('ag.kode', 'like', "%{$cari}%")
                        ->orWhereExists(function ($sq) use ($cari) {
                            $sq->selectRaw(1)
                                ->from('aktiva_gantung_transaksi as t')
                                ->whereColumn('t.aktiva_gantung_id', 'ag.id')
                                ->where(function ($tq) use ($cari) {
                                    $tq->where('t.nomor_transaksi', 'like', "%{$cari}%")
                                        ->orWhere('t.keterangan', 'like', "%{$cari}%");
                                });
                        });
                });
            })
            ->select('ag.*')
            ->selectRaw('COALESCE(tp.jumlah_transaksi, 0) as jumlah_transaksi')
            ->selectRaw('COALESCE(tp.total_periode, 0) as total_periode')
            ->selectRaw('COALESCE(ts.total_terkumpul, 0) as total_terkumpul')
            ->orderByDesc('ag.id')
            ->paginate(15)
            ->withQueryString();

        $detail = $aktivaGantung->count()
            ? DB::table('aktiva_gantung_transaksi as t')
            ->leftJoin('akun_perkiraan as aa', 'aa.id_akun_perkiraan', '=', 't.id_akun_aktiva_gantung')
            ->leftJoin('akun_perkiraan as ak', 'ak.id_akun_perkiraan', '=', 't.id_akun_kas')
            ->whereIn('t.aktiva_gantung_id', $aktivaGantung->getCollection()->pluck('id'))
            ->whereBetween('t.tanggal', [$tanggalAwal, $tanggalAkhir])
            ->when($cari, function ($query) use ($cari) {
                $query->where(function ($q) use ($cari) {
                    $q->where('t.nomor_transaksi', 'like', "%{$cari}%")
                        ->orWhere('t.keterangan', 'like', "%{$cari}%");
                });
            })
            ->orderByDesc('t.tanggal')
            ->orderByDesc('t.id')
            ->get([
                't.*',
                'aa.kode_perkiraan as kode_akun_aktiva',
                'aa.nama as nama_akun_aktiva',
                'ak.kode_perkiraan as kode_akun_kas',
                'ak.nama as nama_akun_kas',
            ])
            ->groupBy('aktiva_gantung_id')
            : collect();

        return [$aktivaGantung, $detail, $summary];
    }

    /**
     * Filter baris jurnal hasil import Accurate (daftar tipe pasti).
     */
    private function filterImporAccurate($query): void
    {
        $query->whereIn('j.tipe_transaksi', self::TIPE_IMPOR_ACCURATE);
    }

    private function jurnalImporAccurate(
        string $tanggalAwal,
        string $tanggalAkhir,
        ?string $cari,
        bool $aktif
    ): array {
        $filter = function ($query) use ($tanggalAwal, $tanggalAkhir, $cari) {
            $this->filterImporAccurate($query);
            $query->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                            ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                            ->orWhere('a.nama', 'like', "%{$cari}%");
                    });
                });
        };

        $summary = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filter)
            ->selectRaw('COALESCE(SUM(j.debit), 0) as total_debit, COALESCE(SUM(j.kredit), 0) as total_kredit, COUNT(*) as jumlah_detail')
            ->first();

        if (! $aktif) {
            return [collect(), collect(), $summary];
        }

        $jurnal = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filter)
            ->select('j.nomor_transaksi')
            ->selectRaw('MIN(j.tanggal) as tanggal')
            ->selectRaw('MAX(j.tipe_transaksi) as tipe_transaksi')
            ->selectRaw('COUNT(*) as jumlah_detail')
            ->selectRaw('COALESCE(SUM(j.debit), 0) as total_debit')
            ->selectRaw('COALESCE(SUM(j.kredit), 0) as total_kredit')
            ->groupBy('j.nomor_transaksi')
            ->orderByDesc('tanggal')
            ->orderByDesc('j.nomor_transaksi')
            ->paginate(15)
            ->withQueryString();

        $detail = $jurnal->count()
            ? DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filter)
            ->whereIn('j.nomor_transaksi', $jurnal->getCollection()->pluck('nomor_transaksi'))
            ->orderBy('j.tanggal')
            ->orderBy('j.nomor_transaksi')
            ->orderBy('j.urutan_detail')
            ->get([
                'j.id_jurnal_perkiraan',
                'j.tanggal',
                'j.nomor_transaksi',
                'j.tipe_transaksi',
                'j.deskripsi',
                'j.debit',
                'j.kredit',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ])
            ->groupBy('nomor_transaksi')
            : collect();

        return [$jurnal, $detail, $summary];
    }

    private function jurnalGroupedByTransaction(
        string|array $tipeTransaksi,
        string $tanggalAwal,
        string $tanggalAkhir,
        ?string $cari,
        bool $aktif
    ): array {
        $filter = function ($query) use ($tipeTransaksi, $tanggalAwal, $tanggalAkhir, $cari) {
            $query->whereIn('j.tipe_transaksi', (array) $tipeTransaksi)
                ->whereBetween('j.tanggal', [$tanggalAwal, $tanggalAkhir])
                ->when($cari, function ($query) use ($cari) {
                    $query->where(function ($q) use ($cari) {
                        $q->where('j.nomor_transaksi', 'like', "%{$cari}%")
                            ->orWhere('j.deskripsi', 'like', "%{$cari}%")
                            ->orWhere('a.kode_perkiraan', 'like', "%{$cari}%")
                            ->orWhere('a.nama', 'like', "%{$cari}%");
                    });
                });
        };

        $summary = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filter)
            ->selectRaw('COALESCE(SUM(j.debit), 0) as total_debit, COALESCE(SUM(j.kredit), 0) as total_kredit, COUNT(*) as jumlah_detail')
            ->first();

        if (! $aktif) {
            return [collect(), collect(), $summary];
        }

        $jurnal = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filter)
            ->select('j.nomor_transaksi')
            ->selectRaw('MIN(j.tanggal) as tanggal')
            ->selectRaw('MAX(j.tipe_transaksi) as tipe_transaksi')
            ->selectRaw('COUNT(*) as jumlah_detail')
            ->selectRaw('COALESCE(SUM(j.debit), 0) as total_debit')
            ->selectRaw('COALESCE(SUM(j.kredit), 0) as total_kredit')
            ->groupBy('j.nomor_transaksi')
            ->orderByDesc('tanggal')
            ->orderByDesc('j.nomor_transaksi')
            ->paginate(15)
            ->withQueryString();

        $detail = $jurnal->count()
            ? DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->tap($filter)
            ->whereIn('j.nomor_transaksi', $jurnal->getCollection()->pluck('nomor_transaksi'))
            ->orderBy('j.tanggal')
            ->orderBy('j.nomor_transaksi')
            ->orderBy('j.urutan_detail')
            ->get([
                'j.id_jurnal_perkiraan',
                'j.tanggal',
                'j.nomor_transaksi',
                'j.tipe_transaksi',
                'j.deskripsi',
                'j.debit',
                'j.kredit',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ])
            ->groupBy('nomor_transaksi')
            : collect();

        return [$jurnal, $detail, $summary];
    }

    private function generateNomorPembalikAktivaGantung(): string
    {
        $prefix = 'PAG-' . now()->format('Ymd') . '-';
        $last = DB::table('jurnal_perkiraan')
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->orderByDesc('nomor_transaksi')
            ->value('nomor_transaksi');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function akunAsetTetapAktif()
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->where(function ($query) {
                $query->where('tipe_akun', 'FASS')
                    ->orWhere('kode_perkiraan', 'like', '1200%')
                    ->orWhere('kode_perkiraan', 'like', '12%');
            })
            ->where('tipe_akun', '!=', 'DEPR')
            ->whereNotNull('id_akun_induk')
            ->orderBy('kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama', 'tipe_akun']);
    }

    private function akunAktivaGantungSemua()
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->where(function ($query) {
                $query->where('kode_perkiraan', 'like', '110506%')
                    ->orWhere('kode_perkiraan', 'like', '110507%')
                    ->orWhere('kode_perkiraan', 'like', '110508%')
                    ->orWhere('kode_perkiraan', 'like', '110509%')
                    ->orWhere('kode_perkiraan', 'like', '110510%')
                    ->orWhere('kode_perkiraan', 'like', '1105%');
            })
            ->orderBy('kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']);
    }

    private function asetGantungDenganSaldo()
    {
        $transaksiSemua = DB::table('aktiva_gantung_transaksi')
            ->select('aktiva_gantung_id')
            ->selectRaw('COALESCE(SUM(jumlah), 0) as total_terkumpul')
            ->selectRaw('COUNT(*) as jumlah_transaksi')
            ->groupBy('aktiva_gantung_id');

        return DB::table('aktiva_gantung as ag')
            ->leftJoinSub($transaksiSemua, 'ts', 'ts.aktiva_gantung_id', '=', 'ag.id')
            ->select('ag.*')
            ->selectRaw('COALESCE(ts.total_terkumpul, 0) as total_terkumpul')
            ->selectRaw('COALESCE(ts.jumlah_transaksi, 0) as jumlah_transaksi')
            ->orderByRaw("FIELD(ag.status, 'gantung', 'selesai', 'dibatalkan')")
            ->orderBy('ag.nama_aset')
            ->get();
    }

    public function createPembelianUmum(): View
    {
        return view('pembukuan_baru.jurnal_umum.create_pembelian_umum', [
            'title' => 'Tambah Pembelian Umum',
            'noTransaksi' => $this->generateNomorPembelianUmum(),
            'produkList' => $this->produkTbProdukKategori1(),
            'akunDebitDefault' => $this->akunPersediaanUmumDefault(),
            'akunPembayaran' => $this->akunPembayaranUmumAktif(),
        ]);
    }

    public function storePembelianUmum(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'nomor_transaksi' => ['required', 'string', 'max:100'],
            'id_akun_pembayaran' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'keterangan_global' => ['nullable', 'string', 'max:255'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.id_produk' => ['required', 'exists:tb_produk,id_produk'],
            'detail.*.qty' => ['required', 'numeric', 'min:0.001'],
            'detail.*.satuan' => ['nullable', 'string', 'max:50'],
            'detail.*.harga_satuan' => ['required', 'numeric', 'min:0'],
            'detail.*.keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $akunDebit = $this->akunPersediaanUmumDefault();
        if (! $akunDebit) {
            return back()
                ->withErrors(['detail' => 'Akun Persediaan Umum (110406) tidak ditemukan / tidak aktif.'])
                ->withInput();
        }

        $detail = collect($validated['detail'])
            ->map(function ($item) {
                $qty = (float) $item['qty'];
                $harga = (float) $item['harga_satuan'];
                $subtotal = round($qty * $harga, 2);
                return [
                    'id_produk' => (int) $item['id_produk'],
                    'qty' => $qty,
                    'satuan' => trim($item['satuan'] ?? ''),
                    'harga_satuan' => $harga,
                    'subtotal' => $subtotal,
                    'keterangan' => trim($item['keterangan'] ?? ''),
                ];
            })
            ->filter(fn($item) => $item['subtotal'] > 0)
            ->values();

        $akunPembayaran = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_pembayaran'])
            ->where('aktif', 1)
            ->first();

        if ($detail->isEmpty() || ! $akunPembayaran) {
            return back()
                ->withErrors(['detail' => 'Item pembelian atau akun pembayaran belum valid / aktif.'])
                ->withInput();
        }

        $produkIds = $detail->pluck('id_produk')->unique()->values();
        $produkMap = DB::table('tb_produk')
            ->whereIn('id_produk', $produkIds)
            ->get()
            ->keyBy('id_produk');

        $total = round($detail->sum('subtotal'), 2);

        DB::transaction(function () use ($validated, $detail, $akunPembayaran, $akunDebit, $produkMap, $total) {
            $sekarang = now();

            $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                'nama_file' => 'Pembelian umum ' . $validated['nomor_transaksi'],
                'hash_file' => hash('sha256', 'pembelian-umum|' . $validated['nomor_transaksi'] . '|' . $sekarang->format('YmdHisv')),
                'periode_awal' => $validated['tanggal'],
                'periode_akhir' => $validated['tanggal'],
                'jumlah_transaksi' => 1,
                'jumlah_detail' => $detail->count() + 1,
                'total_debit' => $total,
                'total_kredit' => $total,
                'status' => 'aktif',
                'diimpor_oleh' => auth()->id(),
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);

            $rows = $detail->map(function ($item, $index) use ($batchId, $validated, $produkMap, $akunDebit, $sekarang) {
                $p = $produkMap[$item['id_produk']] ?? null;
                $nmProduk = $p ? $p->nm_produk : 'Produk #' . $item['id_produk'];
                $deskripsi = 'Pembelian ' . $nmProduk . ' (' . number_format($item['qty'], 2) . ' ' . $item['satuan'] . ' @ Rp ' . number_format($item['harga_satuan'], 0) . ')';
                if (! empty($item['keterangan'])) {
                    $deskripsi .= ' - ' . $item['keterangan'];
                }

                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunDebit->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $validated['nomor_transaksi'],
                    'tipe_transaksi' => 'Pembelian Umum',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => $deskripsi,
                    'debit' => $item['subtotal'],
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->push([
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunPembayaran->id_akun_perkiraan,
                'tanggal' => $validated['tanggal'],
                'nomor_transaksi' => $validated['nomor_transaksi'],
                'tipe_transaksi' => 'Pembelian Umum',
                'urutan_detail' => $detail->count() + 1,
                'deskripsi' => 'Pembayaran pembelian umum' . ($validated['keterangan_global'] ? ' (' . $validated['keterangan_global'] . ')' : '') . ' via ' . $akunPembayaran->nama,
                'debit' => 0,
                'kredit' => $total,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ])->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembelian-umum'])
            ->with('sukses', 'Pembelian umum berhasil disimpan.');
    }

    public function editPembelianUmum(string $nomor_transaksi): View|RedirectResponse
    {
        $jurnal = DB::table('jurnal_perkiraan as j')
            ->leftJoin('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->where('j.nomor_transaksi', $nomor_transaksi)
            ->where('j.tipe_transaksi', 'Pembelian Umum')
            ->orderBy('j.urutan_detail')
            ->get([
                'j.id_jurnal_perkiraan',
                'j.tanggal',
                'j.nomor_transaksi',
                'j.tipe_transaksi',
                'j.deskripsi',
                'j.debit',
                'j.kredit',
                'j.id_akun_perkiraan',
                'a.kode_perkiraan',
                'a.nama as nama_akun',
            ]);

        if ($jurnal->isEmpty()) {
            return redirect()
                ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembelian-umum'])
                ->with('error', 'Transaksi pembelian umum tidak ditemukan.');
        }

        $rowKredit = $jurnal->firstWhere('kredit', '>', 0);
        $rowsDebit = $jurnal->where('debit', '>', 0)->values();

        return view('pembukuan_baru.jurnal_umum.edit_pembelian_umum', [
            'title' => 'Edit Pembelian Umum',
            'nomorTransaksi' => $nomor_transaksi,
            'tanggal' => $jurnal->first()->tanggal,
            'keteranganGlobal' => $rowKredit ? $rowKredit->deskripsi : '',
            'idAkunPembayaran' => $rowKredit ? $rowKredit->id_akun_perkiraan : null,
            'rowsDebit' => $rowsDebit,
            'produkList' => $this->produkTbProdukKategori1(),
            'akunDebitDefault' => $this->akunPersediaanUmumDefault(),
            'akunPembayaran' => $this->akunPembayaranUmumAktif(),
        ]);
    }

    public function updatePembelianUmum(Request $request, string $nomor_transaksi): RedirectResponse
    {
        $validated = $request->validate([
            'tanggal' => ['required', 'date'],
            'id_akun_pembayaran' => ['required', 'exists:akun_perkiraan,id_akun_perkiraan'],
            'keterangan_global' => ['nullable', 'string', 'max:255'],
            'detail' => ['required', 'array', 'min:1'],
            'detail.*.id_produk' => ['required', 'exists:tb_produk,id_produk'],
            'detail.*.qty' => ['required', 'numeric', 'min:0.001'],
            'detail.*.satuan' => ['nullable', 'string', 'max:50'],
            'detail.*.harga_satuan' => ['required', 'numeric', 'min:0'],
            'detail.*.keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $akunDebit = $this->akunPersediaanUmumDefault();
        if (! $akunDebit) {
            return back()
                ->withErrors(['detail' => 'Akun Persediaan Umum (110406) tidak ditemukan / tidak aktif.'])
                ->withInput();
        }

        $detail = collect($validated['detail'])
            ->map(function ($item) {
                $qty = (float) $item['qty'];
                $harga = (float) $item['harga_satuan'];
                $subtotal = round($qty * $harga, 2);
                return [
                    'id_produk' => (int) $item['id_produk'],
                    'qty' => $qty,
                    'satuan' => trim($item['satuan'] ?? ''),
                    'harga_satuan' => $harga,
                    'subtotal' => $subtotal,
                    'keterangan' => trim($item['keterangan'] ?? ''),
                ];
            })
            ->filter(fn($item) => $item['subtotal'] > 0)
            ->values();

        $akunPembayaran = DB::table('akun_perkiraan')
            ->where('id_akun_perkiraan', $validated['id_akun_pembayaran'])
            ->where('aktif', 1)
            ->first();

        if ($detail->isEmpty() || ! $akunPembayaran) {
            return back()
                ->withErrors(['detail' => 'Item pembelian atau akun pembayaran belum valid / aktif.'])
                ->withInput();
        }

        $produkIds = $detail->pluck('id_produk')->unique()->values();
        $produkMap = DB::table('tb_produk')
            ->whereIn('id_produk', $produkIds)
            ->get()
            ->keyBy('id_produk');

        $total = round($detail->sum('subtotal'), 2);

        DB::transaction(function () use ($validated, $nomor_transaksi, $detail, $akunPembayaran, $akunDebit, $produkMap, $total) {
            $sekarang = now();

            $batchId = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembelian Umum')
                ->value('id_impor_jurnal_perkiraan');

            if ($batchId) {
                DB::table('impor_jurnal_perkiraan')
                    ->where('id_impor_jurnal_perkiraan', $batchId)
                    ->update([
                        'periode_awal' => $validated['tanggal'],
                        'periode_akhir' => $validated['tanggal'],
                        'jumlah_detail' => $detail->count() + 1,
                        'total_debit' => $total,
                        'total_kredit' => $total,
                        'updated_at' => $sekarang,
                    ]);
            } else {
                $batchId = DB::table('impor_jurnal_perkiraan')->insertGetId([
                    'nama_file' => 'Pembelian umum ' . $nomor_transaksi,
                    'hash_file' => hash('sha256', 'pembelian-umum|' . $nomor_transaksi . '|' . $sekarang->format('YmdHisv')),
                    'periode_awal' => $validated['tanggal'],
                    'periode_akhir' => $validated['tanggal'],
                    'jumlah_transaksi' => 1,
                    'jumlah_detail' => $detail->count() + 1,
                    'total_debit' => $total,
                    'total_kredit' => $total,
                    'status' => 'aktif',
                    'diimpor_oleh' => auth()->id(),
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }

            DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembelian Umum')
                ->delete();

            $rows = $detail->map(function ($item, $index) use ($batchId, $validated, $nomor_transaksi, $produkMap, $akunDebit, $sekarang) {
                $p = $produkMap[$item['id_produk']] ?? null;
                $nmProduk = $p ? $p->nm_produk : 'Produk #' . $item['id_produk'];
                $deskripsi = 'Pembelian ' . $nmProduk . ' (' . number_format($item['qty'], 2) . ' ' . $item['satuan'] . ' @ Rp ' . number_format($item['harga_satuan'], 0) . ')';
                if (! empty($item['keterangan'])) {
                    $deskripsi .= ' - ' . $item['keterangan'];
                }

                return [
                    'id_impor_jurnal_perkiraan' => $batchId,
                    'id_akun_perkiraan' => $akunDebit->id_akun_perkiraan,
                    'tanggal' => $validated['tanggal'],
                    'nomor_transaksi' => $nomor_transaksi,
                    'tipe_transaksi' => 'Pembelian Umum',
                    'urutan_detail' => $index + 1,
                    'deskripsi' => $deskripsi,
                    'debit' => $item['subtotal'],
                    'kredit' => 0,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            })->push([
                'id_impor_jurnal_perkiraan' => $batchId,
                'id_akun_perkiraan' => $akunPembayaran->id_akun_perkiraan,
                'tanggal' => $validated['tanggal'],
                'nomor_transaksi' => $nomor_transaksi,
                'tipe_transaksi' => 'Pembelian Umum',
                'urutan_detail' => $detail->count() + 1,
                'deskripsi' => 'Pembayaran pembelian umum' . ($validated['keterangan_global'] ? ' (' . $validated['keterangan_global'] . ')' : '') . ' via ' . $akunPembayaran->nama,
                'debit' => 0,
                'kredit' => $total,
                'created_at' => $sekarang,
                'updated_at' => $sekarang,
            ])->all();

            DB::table('jurnal_perkiraan')->insert($rows);
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembelian-umum'])
            ->with('sukses', 'Pembelian umum berhasil diperbarui.');
    }

    public function destroyPembelianUmum(string $nomor_transaksi): RedirectResponse
    {
        DB::transaction(function () use ($nomor_transaksi) {
            $batchIds = DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembelian Umum')
                ->pluck('id_impor_jurnal_perkiraan')
                ->filter()
                ->unique();

            DB::table('jurnal_perkiraan')
                ->where('nomor_transaksi', $nomor_transaksi)
                ->where('tipe_transaksi', 'Pembelian Umum')
                ->delete();

            if ($batchIds->isNotEmpty()) {
                DB::table('impor_jurnal_perkiraan')
                    ->whereIn('id_impor_jurnal_perkiraan', $batchIds)
                    ->delete();
            }
        });

        return redirect()
            ->route('pembukuan-baru.jurnal-umum.index', ['kelompok' => 'pembelian-umum'])
            ->with('sukses', 'Transaksi pembelian umum berhasil dihapus.');
    }

    private function generateNomorPembelianUmum(): string
    {
        $prefix = 'PU-' . now()->format('Ymd') . '-';
        $last = DB::table('jurnal_perkiraan')
            ->where('nomor_transaksi', 'like', $prefix . '%')
            ->orderByDesc('nomor_transaksi')
            ->value('nomor_transaksi');

        $next = $last ? ((int) substr($last, -3)) + 1 : 1;

        return $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function produkTbProdukKategori1()
    {
        return DB::table('tb_produk as p')
            ->leftJoin('tb_satuan as s', 's.id_satuan', '=', 'p.satuan_id')
            ->where('p.kategori_id', 1)
            ->select('p.id_produk', 'p.kd_produk', 'p.nm_produk', 'p.satuan_id', 's.nm_satuan')
            ->orderBy('p.nm_produk')
            ->get();
    }

    private function akunBebanUmumAktif()
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->whereIn('tipe_akun', ['EXPS', 'OEXP', 'COGS', 'INVT', 'OCAS', 'FASS'])
            ->whereNotNull('id_akun_induk')
            ->orderBy('kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama', 'tipe_akun']);
    }

    private function akunPembayaranUmumAktif()
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->where(function ($query) {
                $query->whereIn('tipe_akun', ['BANK', 'APAY', 'OCLI'])
                    ->orWhere('kode_perkiraan', 'like', '1101%')
                    ->orWhere('kode_perkiraan', 'like', '2101%')
                    ->orWhere('nama', 'like', '%kas%')
                    ->orWhere('nama', 'like', '%bank%')
                    ->orWhere('nama', 'like', '%hutang%');
            })
            ->whereNotNull('id_akun_induk')
            ->orderBy('kode_perkiraan')
            ->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama', 'tipe_akun']);
    }

    private function akunPersediaanUmumDefault(): ?object
    {
        return DB::table('akun_perkiraan')
            ->where('aktif', 1)
            ->where('kode_perkiraan', '110406')
            ->first(['id_akun_perkiraan', 'kode_perkiraan', 'nama']);
    }
}
