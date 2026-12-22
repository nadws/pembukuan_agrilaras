<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal umum untuk program lain (POMA). Hanya membaca: satu transaksi dengan semua barisnya, per rentang tanggal.
 * Memakai token di JURNAL_API_TOKEN (dikirim sebagai Bearer). Kalau token belum diisi, semua permintaan ditolak.
 */
class JurnalApiController extends Controller
{
    private const MAX_TRANSAKSI = 300;

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->tokenMatches($request), 401, 'Unauthenticated.');

        $validated = $request->validate([
            'tgl1' => ['required', 'date_format:Y-m-d'],
            'tgl2' => ['required', 'date_format:Y-m-d', 'after_or_equal:tgl1'],
        ]);

        $query = DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->whereBetween('j.tanggal', [$validated['tgl1'], $validated['tgl2']]);

        $rows = $this->batasi($query, $validated['tgl1'], $validated['tgl2'])
            ->orderBy('j.tanggal')
            ->orderBy('j.nomor_transaksi')
            ->orderBy('j.urutan_detail')
            ->get([
                'j.tanggal', 'j.nomor_transaksi', 'j.tipe_transaksi', 'j.urutan_detail', 'j.deskripsi',
                'j.debit', 'j.kredit', 'a.kode_perkiraan', 'a.nama',
            ]);

        // Satu transaksi = tanggal + nomor. Nomor saja bisa sama di tanggal lain.
        $kelompok = $rows->groupBy(fn ($row) => $row->tanggal.'|'.$row->nomor_transaksi);
        $maks = $this->maksTransaksi();

        $transaksi = ($maks === null ? $kelompok : $kelompok->take($maks))->map(function ($baris) {
            $pertama = $baris->first();
            $totalDebit = round((float) $baris->sum('debit'), 2);
            $totalKredit = round((float) $baris->sum('kredit'), 2);

            return [
                'nomor_transaksi' => $pertama->nomor_transaksi,
                'tanggal' => $pertama->tanggal,
                'tipe_transaksi' => $pertama->tipe_transaksi,
                'total_debit' => $totalDebit,
                'total_kredit' => $totalKredit,
                'seimbang' => $totalDebit === $totalKredit,
                'baris' => $baris->map(fn ($row) => [
                    'urutan' => (int) $row->urutan_detail,
                    'kode_perkiraan' => $row->kode_perkiraan,
                    'nama_akun' => $row->nama,
                    'deskripsi' => $row->deskripsi,
                    'debit' => round((float) $row->debit, 2),
                    'kredit' => round((float) $row->kredit, 2),
                ])->values(),
            ];
        })->values();

        return response()->json([
            'data' => $transaksi,
            'meta' => [
                'jumlah_transaksi' => $transaksi->count(),
                'terpotong' => $maks !== null && $kelompok->count() > $maks,
            ],
        ]);
    }

    /** Batas transaksi per respons. Null berarti tanpa batas. */
    protected function maksTransaksi(): ?int
    {
        return self::MAX_TRANSAKSI;
    }

    /** Dipakai turunan untuk membatasi transaksi yang dikirim. Default: semua transaksi. */
    protected function batasi($query, string $tgl1, string $tgl2)
    {
        return $query;
    }

    protected function tokenMatches(Request $request): bool
    {
        $expected = (string) config('services.jurnal_api.token');
        // Terima Authorization: Bearer {token} atau header x-api-key: {token}.
        $given = (string) ($request->bearerToken() ?: $request->header('x-api-key'));

        return $expected !== '' && hash_equals($expected, $given);
    }
}
