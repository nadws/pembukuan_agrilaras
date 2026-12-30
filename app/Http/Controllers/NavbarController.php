<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NavbarController extends Controller
{
    /**
     * Saring ubin menu sesuai hak akses role user yang login.
     */
    private function saringAkses(array $data): array
    {
        $posisiId = (int) auth()->user()->posisi_id;
        $routeBoleh = \Illuminate\Support\Facades\DB::table('permission_role as pr')
            ->join('permission_button as b', 'b.id_permission_button', '=', 'pr.id_permission_button')
            ->join('permission as p', 'p.id_permission', '=', 'b.permission_id')
            ->where('pr.posisi_id', $posisiId)
            ->pluck('p.url');

        return collect($data)->filter(fn($d) => $routeBoleh->contains($d['route']))->values()->all();
    }

    public function data_master()
    {
        $data = [
            [
                'judul' => 'Role & Access',
                'route' => 'akses.index',
                'img' => 'team.png',
                'deskripsi' => 'Mengelola hak akses halaman untuk setiap user.',
            ],
            [
                'judul' => 'Data User',
                'route' => 'user.index',
                'img' => 'team.png',
                'deskripsi' => 'ini adalah data user',
            ],

            [
                'judul' => 'Data Suplier',
                'route' => 'suplier.index',
                'img' => 'suplier.png',
                'deskripsi' => 'membuat dan menyunting data rekening',
            ],
            [
                'judul' => 'Data Customer',
                'route' => 'customer.index',
                'img' => 'customer-feedback.png',
                'deskripsi' => 'Membuat, mengimpor, dan menyunting data customer.',
            ],
            [
                'judul' => 'Produk Perencanaan',
                'route' => 'produk-perencanaan.index',
                'img' => 'product.png',
                'deskripsi' => 'Mengelola produk pakan, obat, satuan dosis, dan kegunaannya.',
            ],
            [
                'judul' => 'Barang Umum',
                'route' => 'barang-umum.index',
                'img' => 'product.png',
                'deskripsi' => 'Mengelola barang umum, satuan, gudang, dan kontrol stok untuk pembelian umum.',
            ],
            [
                'judul' => 'Produk Telur',
                'route' => 'produk-telur-master.index',
                'img' => 'eggs.png',
                'deskripsi' => 'Mengelola kode dan nama produk telur untuk stok serta penjualan.',
            ],

        ];

        $data = $this->saringAkses($data);

        $title = 'Data Master';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function persediaan_barang()
    {
        $data = [
            [
                'judul' => 'Data Atk',
                'route' => 'produk.index',
                'img' => 'product.png',
                'deskripsi' => 'mengelola data barang atk',
            ],
            // [
            //     'judul' => 'Data Bahan Baku',
            //     'route' => 'bahan_baku.index',
            //     'img' => 'bahan_baku.png',
            //     'deskripsi' => 'mengelola data barang atk dan peralatan',
            // ],
            // [
            //     'judul' => 'Data Barang Dagangan',
            //     'route' => 'barang_dagangan.index',
            //     'img' => 'penjualan.png',
            //     'deskripsi' => 'mengelola data barang atk dan peralatan',
            // ],
            [
                'judul' => 'Data Peralatan',
                'route' => 'peralatan.index',
                'img' => 'peralatan.png',
                'deskripsi' => 'mengelola data barang peralatan',
            ],
            [
                'judul' => 'Aktiva',
                'route' => 'aktiva',
                'img' => 'buildings.png',
                'deskripsi' => 'Mengelola harta tetap, akun berkaitan, dan penyusutannya menurut metode yang tersedia.',
            ],
            [
                'judul' => 'Jurnal Penyesuaian',
                'route' => 'penyesuaian.index',
                'img' => 'journalism.png',
                'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
            ],
        ];
        $title = 'Persediaan Barang';
        return view('navbar.data_master', compact(['data', 'title']));
    }
    // public function buku_besar()
    // {
    //     $data = [
    //         [
    //             'judul' => 'Dashboard',
    //             'route' => 'controlflow',
    //             'img' => 'dashboard.png',
    //             'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
    //         ],
    //         [
    //             'judul' => 'Budget',
    //             'route' => 'budget.index',
    //             'img' => 'budget.png',
    //             'deskripsi' => 'Mencatat budgeting.',
    //         ],
    //         [
    //             'judul' => 'Daftar Akun',
    //             'route' => 'akun',
    //             'img' => 'accounting.png',
    //             'deskripsi' => 'membuat dan menyunting data rekening',
    //         ],
    //         [
    //             'judul' => 'Saldo Awal',
    //             'route' => 'saldo_awal',
    //             'img' => 'report.png',
    //             'deskripsi' => 'membuat dan menyunting data rekening',
    //         ],
    //         [
    //             'judul' => 'Buku Besar',
    //             'route' => 'summary_buku_besar.index',
    //             'img' => 'ledger.png',
    //             'deskripsi' => 'Menampilkan ikhtisar jurnal dan perubahannya pada berbagai rekening.',
    //         ],
    //         [
    //             'judul' => 'Jurnal Umum',
    //             'route' => 'jurnal',
    //             'img' => 'newspaper.png',
    //             'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
    //         ],
    //         // [
    //         //     'judul' => 'Profit & Loss',
    //         //     'route' => 'profit',
    //         //     'img' => 'profit.png',
    //         //     'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
    //         // ],

    //         // [
    //         //     'judul' => 'Laporan Neraca',
    //         //     'route' => 'neraca',
    //         //     'img' => 'law-book.png',
    //         //     'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
    //         // ],

    //         [
    //             'judul' => 'Jurnal Penutup',
    //             'route' => 'penutup.index',
    //             'img' => 'penutup.png',
    //             'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
    //         ],
    //         [
    //             'judul' => 'Saldo Penutup',
    //             'route' => 'saldo_penutup',
    //             'img' => 'legislation.png',
    //             'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
    //         ],

    //     ];
    //     $title = 'Buku Besar';
    //     return view('navbar.data_master', compact(['data', 'title']));
    // }

    public function transaksi()
    {
        $data = [
            [
                'judul' => 'Pembelian stok',
                'route' => 'transaksi.faktur-pembelian.index',
                'img' => 'invoice.png',
                'deskripsi' => 'Mencatat dan mengelola faktur pembelian dari pemasok.',
            ],
            [
                'judul' => 'Pembelian Pullet',
                'route' => 'pembelian-pullet.index',
                'params' => [],
                'img' => 'buy.png',
                'deskripsi' => 'Mencatat pembelian dan biaya pullet melalui jurnal pembelian pullet.',
            ],
            [
                'judul' => 'Penerimaan Stok',
                'route' => 'transaksi.penerimaan.index',
                'img' => 'gudang.png',
                'deskripsi' => 'Menerima stok pakan dan vitamin dari beberapa nota pembelian.',
            ],
            [
                'judul' => 'Buku Hutang',
                'route' => 'transaksi.buku-hutang.index',
                'img' => 'payment.png',
                'deskripsi' => 'Melihat hutang faktur pembelian dan mencatat pelunasannya.',
            ],
            [
                'judul' => 'Piutang',
                'route' => 'transaksi.piutang.index',
                'img' => 'piutang.png',
                'deskripsi' => 'Melihat piutang penjualan telur dan ayam.',
            ],
            [
                'judul' => 'Penjualan Telur',
                'route' => 'transaksi.penjualan-telur.index',
                'img' => 'egg.png',
                'deskripsi' => 'Membuat penjualan telur dengan beberapa jenis produk dalam satu nota.',
            ],
            [
                'judul' => 'Penjualan Ayam',
                'route' => 'transaksi.penjualan-ayam.index',
                'img' => 'penjualan.png',
                'deskripsi' => 'Mencatat dan mengelola penjualan ayam.',
            ],
            [
                'judul' => 'Penjualan Umum',
                'route' => 'transaksi.penjualan-umum.index',
                'img' => 'shop.png',
                'deskripsi' => 'Mencatat penjualan produk umum dari kategori produk umum.',
            ],
            [
                'judul' => 'Setoran Kas',
                'route' => 'transaksi.setoran-kas.index',
                'img' => 'deposit.png',
                'deskripsi' => 'Menyetorkan penerimaan kas penjualan ke rekening bank atau kas tujuan.',
            ],

        ];
        $title = 'Transaksi';
        $data = $this->saringAkses($data);

        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function gudang_persediaan()
    {
        $data = [
            [
                'judul' => 'Stok Pakan , Vitamin & Vaksin',
                'route' => 'gudang-persediaan.index',
                'img' => 'gudang.png',
                'deskripsi' => 'Melihat saldo berjalan seluruh produk pakan dan obat di gudang.',
            ],
            [
                'judul' => 'Stok Telur',
                'route' => 'gudang-persediaan.telur',
                'img' => 'egg.png',
                'deskripsi' => 'Melihat saldo telur dalam pcs dan kilogram berdasarkan gudang masing-masing.',
            ],
            [
                'judul' => 'Stok Barang Umum',
                'route' => 'gudang-persediaan.barang-umum',
                'img' => 'gudang.png',
                'deskripsi' => 'Melihat saldo barang umum per gudang serta menuju pengisian stok awal dan stok opname.',
            ],

        ];
        $data = $this->saringAkses($data);

        $title = 'Gudang';

        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function history_perencanaan()
    {
        $data = [
            [
                'judul' => 'History Pakan',
                'route' => 'history_perencanaan_pakan',
                'params' => ['kategori' => 'pakan'],
                'img' => 'gudang.png',
                'deskripsi' => 'Melihat data pakan dari kandang dan koreksi per tanggal/kandang.',
            ],
            [
                'judul' => 'History Vitamin & Vaksin',
                'route' => 'history_perencanaan_pakan',
                'params' => ['kategori' => 'vitamin'],
                'img' => 'report.png',
                'deskripsi' => 'Melihat riwayat perencanaan pemakaian vitamin, obat, dan vaksin.',
            ],
        ];
        $title = 'History Perencanaan';
        $data = $this->saringAkses($data);

        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function penjualan_martadah()
    {
        $data = [
            [
                'judul' => 'Penjualan Telur',
                'route' => 'penjualan_martadah_telur',
                'img' => 'egg.png',
                'deskripsi' => 'Melihat dan mengelola penjualan telur Martadah.',
            ],
            [
                'judul' => 'Penjualan Ayam',
                'route' => 'penjualan_ayam.index',
                'img' => 'penjualan.png',
                'deskripsi' => 'Melihat, memeriksa, dan mengelola penjualan ayam Martadah.',
            ],
            [
                'judul' => 'Penjualan Umum',
                'route' => 'penjualan_martadah_umum',
                'img' => 'penjualan.png',
                'deskripsi' => 'Melihat dan memeriksa penjualan umum Martadah.',
            ],
        ];
        $title = 'Penjualan Martadah';
        $data = $this->saringAkses($data);

        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function penjualan_martadah_telur()
    {
        return redirect()->route('penjualan_martadah_cek', ['lokasi' => 'mtd']);
    }

    public function laporan()
    {
        $data = [
            [
                'judul' => 'Laporan Layer',
                'route' => 'laporan_layer',
                'img' => 'report.png',
                'deskripsi' => 'Melihat laporan produksi, populasi, pakan, dan performa layer.',
            ],
            [
                'judul' => 'Laporan Laba Rugi',
                'route' => 'jurnal-perkiraan.laba-rugi',
                'img' => 'finance.png',
                'deskripsi' => 'Melihat laporan laba rugi dari jurnal dan master akun perkiraan.',
            ],
            [
                'judul' => 'Laporan Neraca',
                'route' => 'jurnal-perkiraan.neraca',
                'img' => 'ledger.png',
                'deskripsi' => 'Melihat posisi aset, kewajiban, dan ekuitas berdasarkan jurnal perkiraan.',
            ],
            [
                'judul' => 'Laporan Arus Kas',
                'route' => 'jurnal-perkiraan.arus-kas',
                'img' => 'money-flow.png',
                'deskripsi' => 'Melihat aliran masuk dan keluar setiap rekening kas atau bank menurut akun lawannya.',
            ],
            [
                'judul' => 'Laporan Akhir Bulan',
                'route' => 'laporan.akhir-bulan',
                'img' => 'evaluation.png',
                'deskripsi' => 'Ringkasan saldo piutang bulan lalu dan saldo piutang bulan yang dipilih.',
            ],
            [
                'judul' => 'Laporan Closing',
                'route' => 'laporan.closing',
                'img' => 'report.png',
                'deskripsi' => 'Closing penjualan telur harian per BJM dan MTD untuk owner.',
            ],
            [
                'judul' => 'Laporan Pendapatan',
                'route' => 'laporan.pendapatan',
                'img' => 'invoice.png',
                'deskripsi' => 'Gabungan pendapatan penjualan telur, umum, dan ayam per nota.',
            ],
            [
                'judul' => 'Laporan Faktur Pajak',
                'route' => 'laporan.faktur-pajak',
                'img' => 'invoice.png',
                'deskripsi' => 'Melihat daftar faktur pajak penjualan telur per nota beserta DPP dan PPN.',
            ],
            [
                'judul' => 'Tagihan Customer',
                'route' => 'laporan.tagihan-customer',
                'img' => 'invoice.png',
                'deskripsi' => 'Export tagihan customer sesuai periode dan format yang dipilih.',
            ],
            [
                'judul' => 'Laporan Populasi Ayam',
                'route' => 'laporan.populasi-ayam',
                'img' => 'report.png',
                'deskripsi' => 'Sisa ayam hidup per kandang di akhir tiap bulan, termasuk kandang yang sudah selesai.',
            ],
            [
                'judul' => 'Laporan Stok Persediaan',
                'route' => 'laporan.stok-persediaan',
                'img' => 'warehouse.png',
                'deskripsi' => 'Melihat stok pakan, vitamin, vaksin, serta riwayat pembelian dan pemakaian.',
            ],
        ];
        $title = 'Laporan';
        $data = $this->saringAkses($data);

        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function pembelian()
    {
        $data = [
            [
                'judul' => 'Pembelian',
                'route' => 'pembelian_bk',
                'img' => 'buy.png',
                'deskripsi' => 'membuat pengajuan pembelian ke pemasok',
            ]

        ];
        $title = 'Pembelian';

        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function accurate()
    {
        $data = [
            [
                'judul' => 'Import Transaksi Accurate',
                'route' => 'akun_perkiraan',
                'img' => 'accounting.png',
                'deskripsi' => 'Import biaya, HPP, dan penjualan dari Accurate.',
            ],
            [
                'judul' => 'Biaya',
                'route' => 'akun_perkiraan.biaya',
                'img' => 'accounting.png',
                'deskripsi' => 'Import dan data dari accurate',
            ],
            [
                'judul' => 'Biaya Hpp dan Penjualan Pokok',
                'route' => 'akun_perkiraan.biaya_hpp',
                'img' => 'accounting.png',
                'deskripsi' => 'Import dan data dari accurate',
            ],
            [
                'judul' => 'Kandang',
                'route' => 'akun_perkiraan.kandang',
                'img' => 'accounting.png',
                'deskripsi' => 'Import dan data dari accurate',
            ],

        ];
        $title = 'Pembelian';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function akuntansi_baru()
    {
        $data = [
            [
                'judul' => 'COA',
                'route' => 'master.akun-perkiraan.index',
                'img' => 'accounting.png',
                'deskripsi' => 'Mengelola master akun perkiraan baru.',
            ],
            [
                'judul' => 'Jurnal',
                'route' => 'pembukuan-baru.jurnal-umum.index',
                'img' => 'newspaper.png',
                'deskripsi' => 'Mencatat transaksi jurnal umum baru dengan alur per step.',
            ],
            [
                'judul' => 'Aktiva',
                'route' => 'aktiva',
                'img' => 'buildings.png',
                'deskripsi' => 'Melihat aktiva hasil pembalikan aktiva gantung dan memasukkan data aktiva lama.',
            ],
            [
                'judul' => 'Aktiva Gantung',
                'route' => 'pembukuan-baru.aktiva-gantung.index',
                'img' => 'buildings.png',
                'deskripsi' => 'Mengelola aktiva dalam proses dan memasukkan saldo awal tanpa membuat jurnal ganda.',
            ],
            [
                'judul' => 'Buku Besar',
                'route' => 'pembukuan-baru.buku-besar.index',
                'img' => 'ledger.png',
                'deskripsi' => 'Ringkasan dan detail transaksi dari akun perkiraan serta jurnal perkiraan.',
            ],
        ];
        $title = 'Pembukuan Baru';
        $data = $this->saringAkses($data);
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function pembayaran()
    {
        $data = [
            [
                'judul' => 'Pembayaran',
                'route' => 'pembayaranbk',
                'img' => 'finance.png',
                'deskripsi' => 'membuat pengajuan pembelian ke pemasok',
            ],

        ];
        $title = 'Pembayaran';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function penjualan_umum()
    {
        $data = [
            [
                'judul' => 'Penjualan',
                'route' => 'penjualan2.index',
                'img' => 'shop.png',
                'deskripsi' => 'membuat nota penjualan dari produk dagangan',
            ],
            [
                'judul' => 'Piutang',
                'route' => 'piutang.index',
                'img' => 'piutang.png',
                'deskripsi' => 'membuat nota piutang dari produk dagangan',
            ],
            [
                'judul' => 'Penyetoran',
                'route' => 'penyetoran.index',
                'img' => 'deposit.png',
                'deskripsi' => 'membuat nota piutang dari produk dagangan',
            ],

        ];
        $title = 'Penjualan Umum';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function penjualan()
    {
        $data = [
            [
                'judul' => 'Penjualan',
                'route' => 'penjualan_agrilaras',
                'img' => 'invoice.png',
                'deskripsi' => 'membuat nota penjualan dari produk dagangan',
            ],

        ];
        $title = 'Penjualan Telur';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function kandang()
    {
        $data = [
            [
                'judul' => 'Dashboard Kandang',
                'route' => 'dashboard_kandang.index',
                'img' => 'kandang.png',
                'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
            ],

        ];
        $title = 'Kandang AGL';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function penjualan_agl()
    {
        $data = [
            [
                'judul' => 'Dashboard Telur',
                'route' => 'produk_telur',
                'img' => 'egg.png',
                'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
            ],
            // [
            //     'judul' => 'Penjualan Telur',
            //     'route' => 'penjualan_agrilaras',
            //     'img' => 'online-shopping.png',
            //     'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
            // ],
            // [
            //     'judul' => 'Piutang Telur',
            //     'route' => 'piutang_telur',
            //     'img' => 'online-payment.png',
            //     'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
            // ],
            // [
            //     'judul' => 'Penyetoran Telur',
            //     'route' => 'penyetoran_telur',
            //     'img' => 'exchange.png',
            //     'deskripsi' => 'Mencatat berbagai transaksi keuangan dengan menetapkan langsung rekening di sisi debit dan kredit.',
            // ],

        ];
        $title = 'Penjualan';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function asset()
    {
        $data = [
            []

        ];
        $title = 'Asset';
        return view('navbar.data_master', compact(['data', 'title']));
    }

    public function testing(Request $r)
    {
        return view('testing');
    }
}
