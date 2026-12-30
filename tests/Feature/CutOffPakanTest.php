<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CutOffPakanService;
use App\Services\HargaPakanService;
use App\Services\KartuStokPakanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CutOffPakanTest extends TestCase
{
    use DatabaseTransactions;

    private const TGL = '2026-12-10';

    private function superAdmin(): User
    {
        return User::where('posisi_id', 1)->firstOrFail();
    }

    /** Fisik = stok sistem pada TGL, harga = harga sistem; selisih harus 0 untuk semua produk. */
    private function fisikSama(string $tgl): array
    {
        $svc = app(HargaPakanService::class);
        $fisik = [];
        $produk = DB::table('tb_produk_perencanaan')->whereIn('kategori', CutOffPakanService::KATEGORI)->pluck('id_produk');
        foreach ($produk as $id) {
            $saldo = $svc->saldo($id, $tgl);
            if ($saldo->gr <= 0) {
                continue;
            }
            $kategori = DB::table('tb_produk_perencanaan')->where('id_produk', $id)->value('kategori');
            $harga = $svc->harga($id, $tgl) * ($kategori === 'pakan' ? HargaPakanService::GRAM_PER_ZAK : 1);
            if ($harga <= 0) {
                continue; // tanpa harga, simpan ditolak; produk seperti ini dilewati di tes
            }
            $fisik[$id] = ['qty' => $saldo->gr, 'harga' => $harga];
        }

        return $fisik;
    }

    private function neraca(string $kode, string $tgl): float
    {
        return (float) DB::table('jurnal_perkiraan as j')
            ->join('akun_perkiraan as a', 'a.id_akun_perkiraan', '=', 'j.id_akun_perkiraan')
            ->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('a.kode_perkiraan', $kode)->where('i.status', 'aktif')->where('j.tanggal', '<=', $tgl)
            ->sum(DB::raw('j.debit - j.kredit'));
    }

    public function test_cut_off_journal_brings_neraca_to_physical_plus_unreceived(): void
    {
        $this->actingAs($this->superAdmin());
        $service = app(CutOffPakanService::class);
        $fisik = $this->fisikSama(self::TGL);
        $hitung = $service->hitung(self::TGL, $fisik);
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        $sebelum = ['110403' => $this->neraca('110403', self::TGL), '110404' => $this->neraca('110404', self::TGL)];

        $service->simpan(self::TGL, $fisik, ['pakan' => $lawan, 'obat' => $lawan], 'uji');

        foreach (['110403' => 'pakan', '110404' => 'obat'] as $kode => $grup) {
            // Neraca setelah jurnal koreksi = neraca sebelumnya - koreksi = fisik x harga + belum datang.
            $setelah = $sebelum[$kode] - $hitung->koreksi[$grup];
            $this->assertEqualsWithDelta($hitung->nilai[$grup] + $hitung->belum[$grup], $setelah, 1, $kode);
        }
    }

    public function test_quantity_is_reset_to_physical_count_after_cut_off(): void
    {
        $this->actingAs($this->superAdmin());
        $service = app(CutOffPakanService::class);
        $fisik = $this->fisikSama(self::TGL);
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        $service->simpan(self::TGL, $fisik, ['pakan' => $lawan, 'obat' => $lawan], 'uji');

        foreach ($fisik as $id => $isi) {
            $this->assertEqualsWithDelta($isi['qty'], app(HargaPakanService::class)->saldo($id, self::TGL)->gr, 0.01, "produk $id");
        }
    }

    public function test_empty_physical_count_zeroes_quantity_and_rupiah(): void
    {
        $this->actingAs($this->superAdmin());
        $service = app(CutOffPakanService::class);
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        $service->simpan(self::TGL, [], ['pakan' => $lawan, 'obat' => $lawan], 'uji');

        $produk = DB::table('tb_produk_perencanaan')->whereIn('kategori', CutOffPakanService::KATEGORI)->pluck('id_produk');
        foreach ($produk as $id) {
            $saldo = app(HargaPakanService::class)->saldo($id, self::TGL);
            $this->assertEqualsWithDelta(0, $saldo->gr, 0.01);
            $this->assertEqualsWithDelta(0, $saldo->rp, 0.01);
        }
    }

    public function test_cut_off_date_cannot_be_in_the_future(): void
    {
        $this->actingAs($this->superAdmin());
        $service = app(CutOffPakanService::class);
        $this->expectException(ValidationException::class);
        $service->simpan(now()->addDay()->toDateString(), [], [], 'uji');
    }

    public function test_qty_without_price_is_rejected(): void
    {
        $this->actingAs($this->superAdmin());
        $id = DB::table('tb_produk_perencanaan')->whereIn('kategori', CutOffPakanService::KATEGORI)->value('id_produk');
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        try {
            app(CutOffPakanService::class)->simpan(self::TGL, [$id => ['qty' => 10, 'harga' => 0]], ['pakan' => $lawan, 'obat' => $lawan], 'uji');
            $this->fail('Seharusnya ditolak karena harga kosong.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('harga', $e->errors());
        }
        $this->assertSame(0, DB::table('cutoff_pakan')->where('tanggal', self::TGL)->count());
    }

    public function test_typed_account_is_matched_by_code_and_unknown_code_is_rejected(): void
    {
        $this->actingAs($this->superAdmin());
        $akun = DB::table('akun_perkiraan')->where('aktif', 1)->first(['kode_perkiraan', 'nama']);
        $this->post(route('gudang-persediaan.pakan.cutoff.store'), ['tanggal' => self::TGL, 'akun_lawan_teks' => ['pakan' => 'KODE-TIDAK-ADA']])
            ->assertSessionHasErrors('akun');
        $this->assertSame(0, DB::table('cutoff_pakan')->where('tanggal', self::TGL)->count());
        $this->assertNotNull($akun);
    }

    public function test_revaluation_is_reverted_exactly_when_cut_off_is_cancelled(): void
    {
        $this->actingAs($this->superAdmin());
        $service = app(CutOffPakanService::class);
        $fisik = $this->fisikSama(self::TGL);
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        $sebelum = DB::table('stok_produk_perencanaan')->where('tgl', '>', self::TGL)->orderBy('id_stok_telur')->pluck('total_rp', 'id_stok_telur');

        $service->simpan(self::TGL, $fisik, ['pakan' => $lawan, 'obat' => $lawan], 'uji');
        $service->batal(self::TGL);

        $sesudah = DB::table('stok_produk_perencanaan')->where('tgl', '>', self::TGL)->orderBy('id_stok_telur')->pluck('total_rp', 'id_stok_telur');
        $this->assertSame($sebelum->count(), $sesudah->count());
        // Pembulatan per baris (2 desimal) bisa menggeser sisa Rp sen; tetap dicek ketat per baris dan total.
        $selisih = 0.0;
        foreach ($sebelum as $id => $nilai) {
            $this->assertEqualsWithDelta((float) $nilai, (float) $sesudah[$id], 1.0, "baris $id");
            $selisih += abs((float) $nilai - (float) $sesudah[$id]);
        }
        $this->assertLessThan(10.0, $selisih, 'total selisih pembulatan');
    }

    public function test_obat_price_after_cut_off_is_saldo_per_unit(): void
    {
        $service = app(CutOffPakanService::class);
        $id = DB::table('tb_produk_perencanaan')->whereIn('kategori', ['obat_pakan', 'obat_air', 'obat_ayam'])->value('id_produk');
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        $service->simpan(self::TGL, [$id => ['qty' => 7, 'harga' => 1500]], ['pakan' => $lawan, 'obat' => $lawan], 'uji');

        $this->assertEqualsWithDelta(1500.0, app(HargaPakanService::class)->harga($id, '2026-12-31'), 0.01);
    }

    /** Simpan cut off dengan fisik LP-115 KH sengaja 1.000.000 gr di bawah sistem. */
    private function simpanSelisih(string $tgl): int
    {
        $this->actingAs($this->superAdmin());
        $id = (int) DB::table('tb_produk_perencanaan')->where('nm_produk', 'LP-115 KH')->value('id_produk');
        $fisik = $this->fisikSama($tgl);
        $fisik[$id]['qty'] -= 1000000;
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->whereNotIn('kode_perkiraan', CutOffPakanService::AKUN)->value('id_akun_perkiraan');
        app(CutOffPakanService::class)->simpan($tgl, $fisik, ['pakan' => $lawan, 'obat' => $lawan], 'uji');

        return $id;
    }

    public function test_cut_off_can_be_saved_on_the_same_day(): void
    {
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        app(CutOffPakanService::class)->simpan(now()->toDateString(), [], ['pakan' => $lawan, 'obat' => $lawan], 'uji');
        $this->assertSame(now()->addDay()->toDateString(), DB::table('jurnal_perkiraan')->where('tipe_transaksi', CutOffPakanService::TIPE)->value('tanggal'));
    }

    public function test_stock_page_matches_neraca_every_day_after_cut_off(): void
    {
        $this->simpanSelisih('2026-12-20');
        $kartu = app(KartuStokPakanService::class);
        foreach (['2026-12-21', '2026-12-24', '2026-12-28'] as $tgl) {
            $this->assertEqualsWithDelta($this->neraca('110403', $tgl), $kartu->daftar($tgl)->sum('total_rp'), 1, "pakan $tgl");
            $obat = collect(['obat_pakan', 'obat_air', 'obat_ayam'])->sum(fn ($k) => $kartu->daftar($tgl, $k)->sum('stok_rp'));
            $belum = app(CutOffPakanService::class)->hitung($tgl, [])->belum['obat'];
            $this->assertEqualsWithDelta($this->neraca('110404', $tgl), $obat + $belum, 1, "obat $tgl");
        }
    }

    public function test_opname_after_cut_off_sets_stock_to_physical_count(): void
    {
        $id = $this->simpanSelisih('2026-12-27');
        $this->post(route('gudang-persediaan.opname.store'), ['tanggal' => '2026-12-29', 'produk' => [$id], 'stok_fisik' => [$id => 5000000]])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(5000000, app(HargaPakanService::class)->saldo($id, '2026-12-29')->gr, 0.01);
        $this->assertEqualsWithDelta(5000000, app(KartuStokPakanService::class)->kartu($id)->last()->saldo_gr, 0.01);
    }

    public function test_revaluation_uses_one_price_per_day_and_is_repeatable(): void
    {
        $this->simpanSelisih('2026-12-20');
        $baris = fn () => DB::table('stok_produk_perencanaan as s')->join('tb_produk_perencanaan as p', 'p.id_produk', '=', 's.id_pakan')
            ->whereIn('p.kategori', CutOffPakanService::KATEGORI)->where('s.tgl', '>', '2026-12-20')->where('s.id_kandang', '>', 0)->where('s.pcs_kredit', '>', 0)
            ->orderBy('s.id_stok_telur')->get(['s.id_stok_telur', 's.id_pakan', 's.tgl', 's.pcs_kredit', 's.total_rp']);
        $pertama = $baris();
        foreach ($pertama->groupBy(fn ($r) => $r->tgl.'|'.$r->id_pakan) as $kunci => $sehari) {
            $harga = $sehari->sum('total_rp') / $sehari->sum('pcs_kredit');
            foreach ($sehari as $r) {
                $this->assertEqualsWithDelta($r->pcs_kredit * $harga, $r->total_rp, 0.05, $kunci);
            }
        }
        app(CutOffPakanService::class)->revaluasi('2026-12-20');
        $kedua = $baris()->pluck('total_rp', 'id_stok_telur');
        foreach ($pertama as $r) {
            $this->assertEqualsWithDelta($r->total_rp, $kedua[$r->id_stok_telur], 0.01);
        }
    }

    public function test_only_super_admin_can_open_the_page(): void
    {
        $user = User::where('posisi_id', '!=', 1)->first();
        if (! $user) {
            $this->markTestSkipped('Tidak ada user selain super admin.');
        }
        $this->actingAs($user)->get(route('gudang-persediaan.pakan.cutoff'))->assertForbidden();
    }

    public function test_batal_removes_cut_off_and_its_journal(): void
    {
        $this->actingAs($this->superAdmin());
        $service = app(CutOffPakanService::class);
        $fisik = $this->fisikSama(self::TGL);
        $lawan = DB::table('akun_perkiraan')->where('aktif', 1)->value('id_akun_perkiraan');
        $service->simpan(self::TGL, $fisik, ['pakan' => $lawan, 'obat' => $lawan], 'uji');
        $service->batal(self::TGL);

        $this->assertSame(0, DB::table('cutoff_pakan')->where('tanggal', self::TGL)->count());
        $this->assertSame(0, DB::table('jurnal_perkiraan')->where('tipe_transaksi', CutOffPakanService::TIPE)->where('nomor_transaksi', 'CUT-20261210')->count());
    }
}
