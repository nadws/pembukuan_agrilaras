<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PenjualanAyamTransaksiController extends Controller
{
    public function index(Request $request)
    {
        $awal = $request->input('tanggal_awal', date('Y-m-01'));
        $akhir = $request->input('tanggal_akhir', date('Y-m-d'));
        $cari = trim((string) $request->input('cari', ''));
        $penjualan = DB::table('invoice_ayam as i')
            ->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')
            ->where('i.lokasi', 'alpa')->whereBetween('i.tgl', [$awal, $akhir])
            ->when($cari !== '', fn ($q) => $q->where(fn ($s) => $s->where('i.no_nota', 'like', "%{$cari}%")->orWhere('c.nm_customer', 'like', "%{$cari}%")))
            ->select('i.no_nota', 'i.tgl', 'i.qty', 'i.h_satuan', 'i.status', 'c.nm_customer', DB::raw('SUM(i.qty * i.h_satuan) as total_rp'))
            ->groupBy('i.no_nota', 'i.tgl', 'i.qty', 'i.h_satuan', 'i.status', 'c.nm_customer')
            ->orderByDesc('i.urutan')->get();

        $btnBuat = \SettingHal::btnHal(186, auth()->id());
        $btnDetail = \SettingHal::btnHal(187, auth()->id());
        $btnEdit = \SettingHal::btnHal(188, auth()->id());
        $btnHapus = \SettingHal::btnHal(189, auth()->id());

        return view('transaksi.penjualan_ayam.index', compact('penjualan', 'awal', 'akhir', 'cari', 'btnBuat', 'btnDetail', 'btnEdit', 'btnHapus'));
    }

    public function create()
    {
        $last = DB::table('invoice_ayam')->where('lokasi', 'alpa')->orderByDesc('urutan')->value('urutan');
        return view('transaksi.penjualan_ayam.create', [
            'customers' => DB::table('customer')->orderBy('nm_customer')->get(),
            'akunPembayaran' => $this->akunPembayaran(),
            'nota' => ((int) $last) + 1,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'tgl' => ['required', 'date'], 'id_customer' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1'], 'total_harga' => ['required', 'numeric', 'min:0'], 'keterangan' => ['nullable', 'string', 'max:1000'],
            'id_akun_pembayaran' => ['required', 'integer', 'exists:akun_perkiraan,id_akun_perkiraan'],
        ]);
        // Total dibulatkan ke rupiah supaya pelunasan tidak menyisakan sen.
        $data['total_harga'] = round((float) $data['total_harga']);
        $data['h_satuan'] = $data['total_harga'] / $data['qty'];
        $urutan = ((int) DB::table('invoice_ayam')->where('lokasi', 'alpa')->max('urutan')) + 1;
        $nota = 'PA-' . $urutan;
        $urutanCustomer = ((int) DB::table('invoice_ayam')->where('lokasi', 'alpa')->where('id_customer', $data['id_customer'])->max('urutan_customer')) + 1;
        $data['status'] = $this->statusPembayaran((int) $data['id_akun_pembayaran']);
        DB::transaction(function () use ($data, $urutan, $nota, $urutanCustomer) {
            DB::table('invoice_ayam')->insert($this->invoiceRow($data, $urutan, $nota, $urutanCustomer));
            $this->syncStok($nota, $data['tgl'], (int) $data['qty']);
            $this->syncJurnal($nota, $data['tgl'], $data['id_customer'], (int) $data['id_akun_pembayaran']);
        });
        return redirect()->route('transaksi.penjualan-ayam.index')->with('sukses', 'Penjualan ayam berhasil disimpan.');
    }

    public function detail(string $noNota) { return view('transaksi.penjualan_ayam.detail', $this->notaData($noNota)); }

    public function edit(string $noNota)
    {
        $data = $this->notaData($noNota);
        $data['customers'] = DB::table('customer')->orderBy('nm_customer')->get();
        $data['akunPembayaran'] = $this->akunPembayaran();
        $data['idAkunPembayaran'] = DB::table('jurnal_perkiraan as j')->join('impor_jurnal_perkiraan as i', 'i.id_impor_jurnal_perkiraan', '=', 'j.id_impor_jurnal_perkiraan')
            ->where('i.nama_file', 'Penjualan ayam ' . $noNota)->where('j.tipe_transaksi', 'Penjualan Ayam')->where('j.debit', '>', 0)->value('j.id_akun_perkiraan');
        return view('transaksi.penjualan_ayam.edit', $data);
    }

    public function update(Request $request, string $noNota)
    {
        $data = $request->validate([
            'tgl' => ['required', 'date'], 'id_customer' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1'], 'total_harga' => ['required', 'numeric', 'min:0'], 'keterangan' => ['nullable', 'string', 'max:1000'],
            'id_akun_pembayaran' => ['required', 'integer', 'exists:akun_perkiraan,id_akun_perkiraan'],
        ]);
        // Total dibulatkan ke rupiah supaya pelunasan tidak menyisakan sen.
        $data['total_harga'] = round((float) $data['total_harga']);
        $data['h_satuan'] = $data['total_harga'] / $data['qty'];
        $old = DB::table('invoice_ayam')->where('no_nota', $noNota)->where('lokasi', 'alpa')->first();
        abort_unless($old, 404);
        $data['status'] = $this->statusPembayaran((int) $data['id_akun_pembayaran']);
        DB::transaction(function () use ($data, $noNota, $old) {
            DB::table('invoice_ayam')->where('no_nota', $noNota)->where('lokasi', 'alpa')->delete();
            $this->hapusStok($noNota);
            DB::table('invoice_ayam')->insert($this->invoiceRow($data, $old->urutan, $noNota, $old->urutan_customer));
            $this->syncStok($noNota, $data['tgl'], (int) $data['qty']);
            $this->syncJurnal($noNota, $data['tgl'], $data['id_customer'], (int) $data['id_akun_pembayaran']);
        });
        return redirect()->route('transaksi.penjualan-ayam.index')->with('sukses', 'Penjualan ayam berhasil diperbarui.');
    }

    public function destroy(string $noNota)
    {
        DB::transaction(function () use ($noNota) {
            $deleted = DB::table('invoice_ayam')->where('no_nota', $noNota)->where('lokasi', 'alpa')->delete();
            abort_unless($deleted, 404); $this->hapusStok($noNota); $this->hapusJurnal($noNota);
        });
        return redirect()->route('transaksi.penjualan-ayam.index')->with('sukses', 'Penjualan ayam berhasil dihapus.');
    }

    private function invoiceRow(array $data, int $urutan, string $nota, int $urutanCustomer): array
    {
        return ['tgl' => $data['tgl'], 'id_customer' => $data['id_customer'], 'customer' => DB::table('customer')->where('id_customer', $data['id_customer'])->value('nm_customer') ?? '', 'no_nota' => $nota, 'qty' => $data['qty'], 'h_satuan' => $data['h_satuan'], 'keterangan' => $data['keterangan'] ?? null, 'admin' => auth()->user()->name, 'urutan' => $urutan, 'lokasi' => 'alpa', 'status' => $data['status'], 'cek' => 'T', 'urutan_customer' => $urutanCustomer, 'id_customer2' => 0, 'id_kandang' => 0];
    }

    private function notaData(string $noNota): array
    {
        $items = DB::table('invoice_ayam as i')->leftJoin('customer as c', 'c.id_customer', '=', 'i.id_customer')->where('i.no_nota', $noNota)->where('i.lokasi', 'alpa')->select('i.*', 'c.nm_customer')->get();
        abort_unless($items->isNotEmpty(), 404);
        return ['nota' => $items->first(), 'items' => $items];
    }

    private function syncJurnal(string $noNota, string $tanggal, int $idCustomer, int $idAkunPembayaran): void
    {
        $item = DB::table('invoice_ayam')->where('no_nota', $noNota)->where('lokasi', 'alpa')->first();
        $total = round((float) $item->qty * (float) $item->h_satuan, 2);
        $akunBayar = DB::table('akun_perkiraan')->where('id_akun_perkiraan', $idAkunPembayaran)->where('aktif', 1)->whereIn('tipe_akun', ['BANK', 'AREC'])->first();
        $akunJual = DB::table('akun_perkiraan')->where('kode_perkiraan', '400002')->where('aktif', 1)->first();
        abort_unless($akunBayar && $akunJual, 422, 'Akun pembayaran atau Penjualan Ayam belum tersedia.');
        $customer = DB::table('customer')->where('id_customer', $idCustomer)->value('nm_customer') ?? 'Customer'; $this->hapusJurnal($noNota); $now = now();
        $batch = DB::table('impor_jurnal_perkiraan')->insertGetId(['nama_file' => 'Penjualan ayam ' . $noNota, 'hash_file' => hash('sha256', 'penjualan-ayam|' . $noNota), 'periode_awal' => $tanggal, 'periode_akhir' => $tanggal, 'jumlah_transaksi' => 1, 'jumlah_detail' => 2, 'total_debit' => $total, 'total_kredit' => $total, 'status' => 'aktif', 'diimpor_oleh' => auth()->id(), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('jurnal_perkiraan')->insert([
            ['id_impor_jurnal_perkiraan' => $batch, 'id_akun_perkiraan' => $akunBayar->id_akun_perkiraan, 'tanggal' => $tanggal, 'nomor_transaksi' => $noNota, 'tipe_transaksi' => 'Penjualan Ayam', 'urutan_detail' => 1, 'deskripsi' => 'Penerimaan penjualan ayam dari ' . $customer, 'debit' => $total, 'kredit' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['id_impor_jurnal_perkiraan' => $batch, 'id_akun_perkiraan' => $akunJual->id_akun_perkiraan, 'tanggal' => $tanggal, 'nomor_transaksi' => $noNota, 'tipe_transaksi' => 'Penjualan Ayam', 'urutan_detail' => 2, 'deskripsi' => 'Pendapatan penjualan ayam kepada ' . $customer, 'debit' => 0, 'kredit' => $total, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    private function syncStok(string $noNota, string $tanggal, int $qty): void
    {
        $saldo = (float) DB::table('stok_ayam')->where('id_gudang', 2)->where('jenis', 'ayam')->sum(DB::raw('debit - kredit'));
        abort_if($qty > $saldo, 422, 'Stok ayam tidak mencukupi.');
        DB::table('stok_ayam')->insert(['tgl' => $tanggal, 'debit' => 0, 'kredit' => $qty, 'id_gudang' => 2, 'admin' => auth()->user()->name, 'jenis' => 'ayam', 'no_nota' => $noNota, 'transfer' => 'Y']);
    }

    private function hapusStok(string $noNota): void
    {
        // Gudang 2 = stok penjualan alpa; nota Martadah lama bernomor sama ada di gudang 1.
        DB::table('stok_ayam')->where('no_nota', $noNota)->where('id_gudang', 2)->delete();
    }

    private function hapusJurnal(string $noNota): void
    {
        // Hanya batch milik nota alpa; jurnal Martadah bernomor sama tidak boleh ikut terhapus.
        $ids = DB::table('impor_jurnal_perkiraan')->where('nama_file', 'Penjualan ayam ' . $noNota)->pluck('id_impor_jurnal_perkiraan');
        DB::table('jurnal_perkiraan')->whereIn('id_impor_jurnal_perkiraan', $ids)->where('tipe_transaksi', 'Penjualan Ayam')->delete();
        if ($ids->isNotEmpty()) DB::table('impor_jurnal_perkiraan')->whereIn('id_impor_jurnal_perkiraan', $ids)->delete();
    }

    private function akunPembayaran() { return DB::table('akun_perkiraan')->where('aktif', 1)->whereIn('tipe_akun', ['BANK', 'AREC'])->orderBy('kode_perkiraan')->get(['id_akun_perkiraan', 'kode_perkiraan', 'nama']); }

    private function statusPembayaran(int $idAkun): string
    {
        return DB::table('akun_perkiraan')->where('id_akun_perkiraan', $idAkun)->value('tipe_akun') === 'AREC'
            ? 'unpaid'
            : 'paid';
    }
}
