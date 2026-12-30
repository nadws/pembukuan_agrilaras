<?php

namespace Tests\Feature;

use App\Services\KartuStokPakanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KartuStokPakanTest extends TestCase
{
    use DatabaseTransactions;

    private int $pakan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pakan = (int) DB::table('tb_produk_perencanaan')->insertGetId([
            'nm_produk' => 'Pakan Uji', 'kategori' => 'pakan', 'tgl' => '2026-01-01', 'admin' => 'uji',
        ]);
    }

    private function stok(string $tgl, float $masuk, float $keluar, float $rp, int $kandang = 0, string $nota = 'UJI', string $opname = 'T'): void
    {
        DB::table('stok_produk_perencanaan')->insert([
            'id_kandang' => $kandang, 'id_pakan' => $this->pakan, 'tgl' => $tgl, 'pcs' => $masuk, 'pcs_kredit' => $keluar,
            'admin' => 'uji', 'check' => 'Y', 'cek_admin' => 'uji', 'opname' => 'T', 'total_rp' => $rp,
            'biaya_dll' => 0, 'no_nota' => $nota, 'h_opname' => $opname, 'penyesuaian' => 'T',
        ]);
    }

    public function test_qty_habis_tetap_tampil_bila_masih_ada_rupiah(): void
    {
        $this->stok('2026-01-01', 100000, 0, 1000000);
        $this->stok('2026-01-02', 0, 100000, 900000, 1);

        $baris = app(KartuStokPakanService::class)->daftar()->firstWhere('id_produk', $this->pakan);

        $this->assertEquals(0, $baris->stok_gr);
        $this->assertEquals(100000, $baris->stok_rp);
    }

    public function test_rupiah_pemakaian_mengikuti_nilai_tersimpan_yang_dijurnal(): void
    {
        $this->stok('2026-01-01', 100, 0, 1000);
        $this->stok('2026-01-02', 0, 30, 300, 900001);
        $this->stok('2026-01-02', 0, 20, 200, 900002);
        $this->stok('2026-01-03', 50, 0, 500);
        $this->stok('2026-01-04', 0, 10, 99, 0, 'OPG-UJI', 'Y');
        $this->stok('2026-01-05', 0, 90, 900, 900001);

        $kartu = app(KartuStokPakanService::class)->kartu($this->pakan);

        $this->assertSame(['masuk', 'dipakai', 'masuk', 'opname', 'dipakai'], $kartu->pluck('jenis')->all());
        $this->assertEquals([100, 50, 100, 90, 0], $kartu->pluck('saldo_gr')->all());
        $this->assertEquals([1000, 500, 1000, 901, 1], $kartu->pluck('saldo_rp')->all());
        $this->assertEquals([30, 20], $kartu[1]->kandang->pluck('gr')->all());
        $this->assertEquals(500, $kartu[1]->kredit);
        $this->assertEquals($kartu[1]->kredit, $kartu[1]->kandang->sum('rp'));
        $this->assertSame('PPH-20260102-900001', $kartu[1]->kandang[0]->jurnal);
    }

    public function test_koreksi_keluar_negatif_tetap_dihitung(): void
    {
        $this->stok('2026-01-01', 0, 40, 0, 900001);
        $this->stok('2026-01-02', 0, -40, 0);

        $kartu = app(KartuStokPakanService::class)->kartu($this->pakan);

        $this->assertSame(['dipakai', 'opname'], $kartu->pluck('jenis')->all());
        $this->assertEquals(0, $kartu->last()->saldo_gr);
    }

    public function test_belum_datang_adalah_sisa_faktur(): void
    {
        $faktur = DB::table('faktur_pembelian')->insertGetId([
            'no_faktur' => 'FP-UJI-KARTU', 'jenis_faktur' => 'pakan', 'tanggal_faktur' => '2026-01-01', 'supplier_id' => 1, 'total_hutang' => 4000000,
        ]);
        DB::table('faktur_pembelian_detail')->insert([
            'faktur_pembelian_id' => $faktur, 'pakan_id' => $this->pakan, 'sumber_produk' => 'perencanaan',
            'qty' => 10, 'satuan' => 'zak', 'harga_satuan' => 400000, 'subtotal' => 4000000,
        ]);
        $this->stok('2026-01-02', 200000, 0, 1600000, 0, 'FP-UJI-KARTU');

        $baris = app(KartuStokPakanService::class)->daftar()->firstWhere('id_produk', $this->pakan);

        $this->assertEquals([200000, 300000, 500000], [$baris->stok_gr, $baris->belum_gr, $baris->total_gr]);
        $this->assertEquals([1600000, 2400000, 4000000], [$baris->stok_rp, $baris->belum_rp, $baris->total_rp]);
    }

    public function test_konversi_satuan_dan_rp_per_sak(): void
    {
        $this->assertSame('1,50', \App\Services\KartuStokPakanService::angka(75000, 'sak'));
        $this->assertSame('75,00', \App\Services\KartuStokPakanService::angka(75000, 'kg'));
        $this->assertSame('75.000', \App\Services\KartuStokPakanService::angka(75000, 'gr'));
        $this->assertSame('300.000', \App\Services\KartuStokPakanService::rpPerSak(3000000, 500000));
        $this->assertSame('-', \App\Services\KartuStokPakanService::rpPerSak(1000, 0));
    }

    public function test_ringkasan_menghitung_dokumen_dan_total_gr(): void
    {
        $baris = collect([
            (object) ['jenis' => 'masuk', 'masuk_gr' => 1000, 'keluar_gr' => 0, 'notas' => ['FP-1'], 'kandang' => collect()],
            (object) ['jenis' => 'masuk', 'masuk_gr' => 500, 'keluar_gr' => 0, 'notas' => ['FP-2'], 'kandang' => collect()],
            (object) ['jenis' => 'dipakai', 'masuk_gr' => 0, 'keluar_gr' => 300, 'notas' => [], 'kandang' => collect([(object) ['jurnal' => 'PPH-20261201-1'], (object) ['jurnal' => 'PPH-20261201-2']])],
            (object) ['jenis' => 'opname', 'masuk_gr' => 0, 'keluar_gr' => 200, 'notas' => ['OPG-20261210-000009'], 'kandang' => collect()],
            (object) ['jenis' => 'opname', 'masuk_gr' => 0, 'keluar_gr' => 50, 'notas' => ['1000'], 'kandang' => collect()],
            (object) ['jenis' => 'koreksi', 'masuk_gr' => 0, 'keluar_gr' => 999, 'notas' => ['PAKVITOPN-1107'], 'kandang' => collect()],
        ]);

        $r = app(KartuStokPakanService::class)->ringkasan($baris);

        $this->assertSame(2, $r['masuk']['kali']);
        $this->assertSame(1500.0, $r['masuk']['gr']);
        $this->assertSame(2, $r['dipakai']['kali']);
        $this->assertSame(300.0, $r['dipakai']['gr']);
        $this->assertSame(1, $r['opname']['kali']);
        $this->assertSame(-200.0, $r['opname']['gr']);
    }
}
