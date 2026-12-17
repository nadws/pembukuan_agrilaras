<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

/**
 * Jurnal penjualan dan piutang untuk program lain. Sama seperti jurnal umum, tetapi hanya transaksi yang
 * menyentuh akun pendapatan penjualan (kode 4...) atau piutang usaha (kode 1103...). Seluruh baris transaksi itu ikut dikirim.
 * Memakai token yang sama dengan jurnal umum (JURNAL_API_TOKEN). Hanya membaca.
 */
class JurnalPenjualanApiController extends JurnalApiController
{
    protected function batasi($query)
    {
        return $query->whereExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('jurnal_perkiraan as jp')
                ->join('akun_perkiraan as ap', 'ap.id_akun_perkiraan', '=', 'jp.id_akun_perkiraan')
                ->whereColumn('jp.tanggal', 'j.tanggal')
                ->whereColumn('jp.nomor_transaksi', 'j.nomor_transaksi')
                ->where(function ($w) {
                    $w->where('ap.kode_perkiraan', 'like', '4%')
                        ->orWhere('ap.kode_perkiraan', 'like', '1103%');
                });
        });
    }
}
