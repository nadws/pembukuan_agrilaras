<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KartuStokPakanService
{
    public const GRAM_PER_ZAK = 50000;
    public const SATUAN = ['gr', 'kg', 'sak'];

    /** Ubah gram ke satuan tampilan. Data tetap gram. */
    public static function konversi(float $gr, string $satuan): float
    {
        return match ($satuan) {
            'kg' => $gr / 1000,
            'sak' => $gr / self::GRAM_PER_ZAK,
            default => $gr,
        };
    }

    public static function angka(float $gr, string $satuan): string
    {
        $desimal = $satuan === 'gr' ? 0 : 2;

        return number_format(round(self::konversi($gr, $satuan), $desimal), $desimal, ',', '.');
    }

    /** Rp per sak dari nilai rupiah dan gram. '-' jika gram nol. */
    public static function rpPerSak(float $rp, float $gr): string
    {
        if (abs($gr) < 0.0001) {
            return '-';
        }

        return number_format(round($rp / ($gr / self::GRAM_PER_ZAK)), 0, ',', '.');
    }

    public function __construct(private HargaPakanService $harga)
    {
    }

    public function daftar(?string $sampai = null, string $kategori = 'pakan'): Collection
    {
        $mutasi = $this->mutasi(null, $sampai, $kategori)->groupBy('id_pakan');
        $belumDatang = $this->belumDatang(null, $sampai)->groupBy('id_pakan');
        $cutOff = $this->cutOff(null, $sampai)->groupBy('id_produk');

        return DB::table('tb_produk_perencanaan as p')
            ->leftJoin('tb_satuan as su', 'su.id_satuan', '=', 'p.dosis_satuan')
            ->where('p.kategori', $kategori)
            ->orderBy('p.nm_produk')
            ->get(['p.id_produk', 'p.nm_produk', 'su.nm_satuan as satuan'])
            ->map(function ($pakan) use ($mutasi, $belumDatang, $cutOff) {
                $akhir = $this->hitungKartu($mutasi->get($pakan->id_produk, collect()), $cutOff->get($pakan->id_produk))->last();
                $pending = $belumDatang->get($pakan->id_produk, collect());

                $pakan->stok_gr = $akhir->saldo_gr ?? 0;
                $pakan->stok_rp = $akhir->saldo_rp ?? 0;
                $pakan->belum_gr = $pending->sum('sisa_gr');
                $pakan->belum_rp = $pending->sum('sisa_rp');
                $pakan->total_gr = $pakan->stok_gr + $pakan->belum_gr;
                $pakan->total_rp = $pakan->stok_rp + $pakan->belum_rp;

                return $pakan;
            })
            ->filter(fn ($pakan) => round($pakan->stok_gr, 2) != 0 || round($pakan->stok_rp) != 0 || $pakan->belum_gr != 0)
            ->values();
    }

    /** Seluruh baris kartu sejak awal, agar saldo periode mana pun tetap benar. */
    public function kartu(int $idPakan): Collection
    {
        return $this->hitungKartu($this->mutasi($idPakan), $this->cutOff($idPakan));
    }

    /**
     * Sisa faktur yang belum diterima, dinilai sama dengan jurnalnya (termasuk ongkir).
     * Minus = barang sudah datang tetapi tanggal fakturnya sesudah $sampai, jadi belum ada di neraca.
     */
    public function belumDatang(?int $idPakan = null, ?string $sampai = null): Collection
    {
        $sampai ??= '9999-12-31';
        $diterima = DB::table('stok_produk_perencanaan')
            ->where('tgl', '<=', $sampai)
            ->select('no_nota', 'id_pakan')
            ->selectRaw('SUM(pcs) as gr')
            ->groupBy('no_nota', 'id_pakan');

        return DB::table('faktur_pembelian as f')
            ->join('faktur_pembelian_detail as d', 'd.faktur_pembelian_id', '=', 'f.id')
            ->leftJoinSub($diterima, 's', function ($join) {
                $join->on('s.no_nota', '=', 'f.no_faktur')->on('s.id_pakan', '=', 'd.pakan_id');
            })
            ->where('f.jenis_faktur', 'pakan')
            ->where(fn ($query) => $query->where('f.tanggal_faktur', '<=', $sampai)->orWhereNotNull('s.gr'))
            ->when($idPakan, fn ($query) => $query->where('d.pakan_id', $idPakan))
            ->groupBy('f.id', 'f.no_faktur', 'f.tanggal_faktur', 'd.pakan_id', 's.gr')
            ->orderBy('f.tanggal_faktur')->orderBy('f.id')
            ->select('f.id as id_faktur', 'f.no_faktur', 'f.tanggal_faktur', 'd.pakan_id as id_pakan')
            ->selectRaw('SUM(d.qty) * ? as pesan_gr, SUM(d.subtotal) as pesan_rp, COALESCE(s.gr, 0) as terima_gr', [self::GRAM_PER_ZAK])
            ->get()
            ->map(function ($row) use ($sampai) {
                $sudahFaktur = $row->tanggal_faktur <= $sampai;
                $row->sisa_gr = $sudahFaktur
                    ? max(0, round((float) $row->pesan_gr - (float) $row->terima_gr, 2))
                    : -round((float) $row->terima_gr, 2);

                return $row;
            })
            ->filter(fn ($row) => $row->sisa_gr != 0)
            ->map(function ($row) {
                $totalFaktur = (float) DB::table('faktur_pembelian_detail')->where('faktur_pembelian_id', $row->id_faktur)->sum('subtotal');
                $rasio = $totalFaktur > 0 ? 1 + ($this->harga->biayaTambahanFaktur($row->no_faktur, $totalFaktur) ?? 0) / $totalFaktur : 1;
                $row->sisa_rp = $row->pesan_gr > 0 ? round($row->sisa_gr * $row->pesan_rp * $rasio / $row->pesan_gr, 2) : 0;

                return $row;
            })
            ->values();
    }

    /** Jumlah dokumen (nota masuk, batch pemakaian, nomor opname) dan total gr per jenis di periode. */
    public function ringkasan(Collection $baris): array
    {
        $masuk = $baris->where('jenis', 'masuk');
        $dipakai = $baris->where('jenis', 'dipakai');
        // Hanya opname fisik (OPG); koreksi lama dan koreksi lain tidak dihitung di kotak ini.
        $opname = $baris->where('jenis', 'opname')->filter(fn ($r) => collect($r->notas)->contains(fn ($n) => str_starts_with($n, 'OPG-')));

        return [
            'masuk' => ['kali' => $masuk->flatMap(fn ($r) => $r->notas)->unique()->count(), 'gr' => (float) $masuk->sum('masuk_gr')],
            'dipakai' => ['kali' => $dipakai->flatMap(fn ($r) => $r->kandang->pluck('jurnal'))->unique()->count(), 'gr' => (float) $dipakai->sum('keluar_gr')],
            'opname' => [
                'kali' => $opname->flatMap(fn ($r) => $r->notas)->filter(fn ($n) => str_starts_with($n, 'OPG-'))->unique()->count(),
                'gr' => (float) $opname->sum('masuk_gr') - (float) $opname->sum('keluar_gr'),
            ],
        ];
    }

    private function mutasi(?int $idPakan = null, ?string $sampai = null, ?string $kategori = null): Collection
    {
        return DB::table('stok_produk_perencanaan as s')
            ->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->leftJoin('kandang as k', 'k.id_kandang', '=', 's.id_kandang')
            ->when($kategori, fn ($query) => $query->where('p.kategori', $kategori))
            ->when($idPakan, fn ($query) => $query->where('s.id_pakan', $idPakan))
            ->when($sampai, fn ($query) => $query->where('s.tgl', '<=', $sampai))
            ->where(fn ($query) => $query->where('s.pcs', '<>', 0)->orWhere('s.pcs_kredit', '<>', 0))
            ->orderBy('s.id_stok_telur')
            ->get(['s.id_stok_telur', 's.id_pakan', 's.id_kandang', 'k.nm_kandang', 's.tgl', 's.pcs', 's.pcs_kredit', 's.total_rp', 's.biaya_dll', 's.no_nota', 's.h_opname']);
    }

    /**
     * Satu baris per tanggal dan jenis. Nilai Rp memakai total_rp yang tersimpan,
     * yaitu nilai yang sudah dijurnal saat transaksi disimpan. Saldo Rp berjalan
     * = saldo sebelumnya + debit - kredit.
     */
    /** Saldo awal hasil cut off. Kosong bila belum pernah cut off, sehingga kartu dihitung seperti biasa. */
    private function cutOff(?int $idPakan = null, ?string $sampai = null): Collection
    {
        if (! Schema::hasTable('cutoff_pakan')) {
            return collect();
        }

        return DB::table('cutoff_pakan')
            ->when($idPakan, fn ($query) => $query->where('id_produk', $idPakan))
            ->when($sampai, fn ($query) => $query->where('tanggal', '<=', $sampai))
            ->get(['id_produk', 'tanggal', 'qty_gr', 'nilai']);
    }

    private function hitungKartu(Collection $mutasi, ?Collection $cutOff = null): Collection
    {
        $urutan = ['masuk' => 1, 'dipakai' => 2, 'opname' => 3, 'koreksi' => 3];
        $grup = $mutasi
            ->groupBy(function ($row) use ($urutan) {
                // Keluar tanpa kandang (termasuk koreksi saldo 2023 bernilai negatif) bukan pemakaian.
                $jenis = match (true) {
                    str_starts_with((string) $row->no_nota, 'PAKVITOPN') => 'koreksi',
                    $row->h_opname === 'Y' => 'opname',
                    $row->pcs > 0 => 'masuk',
                    (int) $row->id_kandang === 0 => 'opname',
                    default => 'dipakai',
                };

                return $row->tgl.'|'.$urutan[$jenis].'|'.$jenis;
            });
        // Baris cut off selalu paling akhir di tanggalnya: saldo diganti hasil hitung fisik.
        foreach ($cutOff ?? [] as $c) {
            $grup->put($c->tanggal.'|9|opname', collect([$c]));
        }
        $grup = $grup->sortKeys();

        $saldoGr = $saldoRp = 0.0;

        return $grup->map(function (Collection $rows, string $kunci) use (&$saldoGr, &$saldoRp) {
            [$tgl, $urut, $jenis] = explode('|', $kunci);
            if ($urut === '9') {
                $selisihGr = round((float) $rows->first()->qty_gr - $saldoGr, 4);
                $selisihRp = round((float) $rows->first()->nilai - $saldoRp, 2);
                $saldoGr = (float) $rows->first()->qty_gr;
                $saldoRp = (float) $rows->first()->nilai;
                $nomor = 'CUT-'.str_replace('-', '', $tgl);

                return (object) [
                    'tgl' => $tgl, 'jenis' => $jenis, 'nota' => $nomor, 'notas' => [$nomor],
                    'masuk_gr' => max(0, $selisihGr), 'keluar_gr' => max(0, -$selisihGr),
                    'debit' => max(0, $selisihRp), 'kredit' => max(0, -$selisihRp),
                    'saldo_gr' => $saldoGr, 'saldo_rp' => $saldoRp, 'kandang' => collect(),
                ];
            }
            $masukGr = (float) $rows->sum('pcs');
            $keluarGr = (float) $rows->sum('pcs_kredit');
            // total_rp faktur (FP-) sudah termasuk biaya tambahan; data lama belum, jadi ditambah biaya_dll.
            $debit = (float) $rows->filter(fn ($r) => (float) $r->pcs > 0)
                ->sum(fn ($r) => $r->total_rp + (str_starts_with((string) $r->no_nota, 'FP-') ? 0 : $r->biaya_dll));
            $kredit = (float) $rows->filter(fn ($r) => (float) $r->pcs_kredit > 0)->sum('total_rp');

            $saldoGr = round($saldoGr + $masukGr - $keluarGr, 4);
            $saldoRp = round($saldoRp + $debit - $kredit, 2);

            return (object) [
                'tgl' => $tgl,
                'jenis' => $jenis,
                'nota' => $jenis === 'dipakai' ? '' : $rows->pluck('no_nota')->filter()->unique()->implode(', '),
                'notas' => $jenis === 'dipakai' ? [] : $rows->pluck('no_nota')->filter()->unique()->values()->all(),
                'masuk_gr' => $masukGr,
                'keluar_gr' => $keluarGr,
                'debit' => $debit,
                'kredit' => $kredit,
                'saldo_gr' => $saldoGr,
                'saldo_rp' => $saldoRp,
                'kandang' => $jenis !== 'dipakai' ? collect() : $rows->where('pcs_kredit', '>', 0)
                    ->groupBy('id_kandang')->map(fn ($baris) => (object) [
                        'id_kandang' => (int) $baris->first()->id_kandang,
                        'nama' => $baris->first()->nm_kandang ?: 'Tanpa kandang',
                        'gr' => (float) $baris->sum('pcs_kredit'),
                        'rp' => (float) $baris->sum('total_rp'),
                        'jurnal' => (int) $baris->first()->id_kandang > 0
                            ? 'PPH-'.str_replace('-', '', $tgl).'-'.(int) $baris->first()->id_kandang
                            : '-',
                        'nota' => $baris->pluck('no_nota')->filter()->unique()->implode(', '),
                        'notas' => $baris->pluck('no_nota')->filter()->unique()->values()->all(),
                    ])->sortBy('nama', SORT_NATURAL)->values(),
            ];
        })->values();
    }
}
