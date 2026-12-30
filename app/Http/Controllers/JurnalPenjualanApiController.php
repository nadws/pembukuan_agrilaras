<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

/**
 * Jurnal penjualan dan piutang, digabung dengan jurnal penyesuaian, untuk program lain. Hanya membaca.
 * Transaksi ikut jika menyentuh akun pendapatan penjualan (kode 4...) atau piutang usaha (kode 1103...),
 * atau jika tipenya termasuk jurnal penyesuaian (Stok Opname, Penyusutan Aktiva, Penyesuaian Aktiva).
 * Seluruh baris transaksi itu ikut dikirim. Memakai token yang sama dengan jurnal umum (JURNAL_API_TOKEN).
 */
class JurnalPenjualanApiController extends JurnalApiController
{
    // Sama dengan kelompok "penyesuaian" di PembukuanBaruJurnalUmumController.
    private const TIPE_PENYESUAIAN = [
        'Stok Opname', 'Cut Off Persediaan Pakan', 'Penyusutan Aktiva', 'Penyesuaian Aktiva', 'Penyesuaian Ayam',
        'Pemakaian Pakan', 'Pemakaian Pakan Harian', 'Pemakaian Vitamin', 'Pemakaian Vaksin',
    ];

    /** Tanpa batas jumlah transaksi per respons. */
    protected function maksTransaksi(): ?int
    {
        return null;
    }

    protected function batasi($query, string $tgl1, string $tgl2)
    {
        // Kunci transaksi (tanggal + nomor) yang lolos filter, dihitung sekali dalam rentang tanggal.
        $kunci = DB::table('jurnal_perkiraan as jp')
            ->leftJoin('akun_perkiraan as ap', 'ap.id_akun_perkiraan', '=', 'jp.id_akun_perkiraan')
            ->whereBetween('jp.tanggal', [$tgl1, $tgl2])
            ->where(function ($w) {
                $w->where('ap.kode_perkiraan', 'like', '4%')
                    ->orWhere('ap.kode_perkiraan', 'like', '1103%')
                    ->orWhereIn('jp.tipe_transaksi', self::TIPE_PENYESUAIAN);
            })
            ->groupBy('jp.tanggal', 'jp.nomor_transaksi')
            ->select('jp.tanggal', 'jp.nomor_transaksi');

        return $query->joinSub($kunci, 'k', function ($join) {
            $join->on('k.tanggal', '=', 'j.tanggal')
                ->on('k.nomor_transaksi', '=', 'j.nomor_transaksi');
        });
    }
}
