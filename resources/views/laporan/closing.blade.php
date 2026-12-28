@php $det = fn (array $q) => route('laporan.closing.detail', array_merge(['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2], $q)); @endphp
<x-theme.app title="{{ $title }}" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">Laporan Closing {{ $lokasiOptions[$lokasi] }}</h5>
                <small class="text-muted">Closing penjualan telur harian untuk owner. Default hari ini.</small>
            </div>
            <a href="{{ route('laporan') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Daftar Laporan</a>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <style>
            .month-filter { padding: 16px; border: 1px solid #dce4f2; border-radius: 12px; background: #f7f9fd; }

            /* Laporan utama: lebar penuh, huruf besar, enak dibaca dan di-screenshot */
            .closing-report { background: #fff; border-radius: 18px; overflow: hidden; box-shadow: 0 4px 18px rgba(20,40,80,.08); font-family: 'Segoe UI', Arial, sans-serif; color: #2b3a4f; font-size: 17px; }
            .closing-head { padding: 28px 32px; background: linear-gradient(135deg, #3c8d7a, #5aa796); color: #fff; display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 12px; }
            .closing-head .brand { font-size: 13px; letter-spacing: 2px; opacity: .85; text-transform: uppercase; }
            .closing-head h2 { margin: 4px 0 0; font-size: 30px; font-weight: 700; }
            .closing-head .tgl { font-size: 18px; font-weight: 600; }
            .closing-kpi { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; padding: 22px 32px; background: #f6f9f8; }
            .closing-kpi div { padding: 16px 18px; border-radius: 12px; background: #fff; border: 1px solid #e3ebe9; }
            .closing-kpi small { display: block; font-size: 12px; color: #6f7f8f; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; }
            .closing-kpi strong { display: block; margin-top: 6px; font-size: 22px; font-weight: 700; color: #2f5d57; font-variant-numeric: tabular-nums; }
            .closing-kpi div.utama { background: #3c8d7a; border-color: #3c8d7a; }
            .closing-kpi div.utama small { color: #dcefe9; }
            .closing-kpi div.utama strong { color: #fff; }
            .closing-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 28px; padding: 28px 32px; }
            .closing-sec h4 { margin: 0 0 10px; font-size: 14px; font-weight: 700; color: #3c8d7a; text-transform: uppercase; letter-spacing: .6px; border-bottom: 2px solid #e6efec; padding-bottom: 8px; }
            .closing-row { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 12px 0; border-bottom: 1px solid #eef2f1; }
            .closing-row .nama { font-weight: 600; font-size: 17px; }
            .closing-row .sub { display: block; margin-top: 3px; font-size: 13px; color: #7d8a99; font-weight: 400; }
            .closing-row .nilai { font-weight: 600; font-size: 17px; white-space: nowrap; font-variant-numeric: tabular-nums; color: #2b3a4f; }
            .closing-row.total { border-bottom: 0; border-top: 2px solid #3c8d7a; margin-top: 6px; padding-top: 14px; }
            .closing-row.total .nilai { color: #2f5d57; font-size: 20px; font-weight: 700; }
            .closing-kosong { color: #8a97a8; font-style: italic; padding: 10px 0; }
            @media (max-width: 991px) {
                .closing-kpi { grid-template-columns: repeat(2, 1fr); }
                .closing-grid { grid-template-columns: 1fr; }
            }

            .bill-table thead th { background: #304f9e; color: #fff; font-size: 13px; white-space: nowrap; }
            .bill-table td { font-size: 14px; vertical-align: middle; }
            .bill-table .amount { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        </style>

        {{-- Lokasi: BJM dan MTD dipisah, tidak dijumlah --}}
        <ul class="nav nav-pills mb-3">
            @foreach($lokasiOptions as $kode => $label)
                <li class="nav-item">
                    <a class="nav-link {{ $lokasi === $kode ? 'active' : '' }}"
                       href="{{ request()->fullUrlWithQuery(['lokasi' => $kode]) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        {{-- Filter: sama dengan Laporan Akhir Bulan --}}
        <form method="get" class="month-filter mb-4">
            <input type="hidden" name="lokasi" value="{{ $lokasi }}">
            <div class="row g-2 align-items-end">
                <div class="col-sm-4">
                    <label class="form-label fw-semibold" for="tgl1">Dari tanggal</label>
                    <input type="date" id="tgl1" name="tgl1" class="form-control" value="{{ $tgl1 }}" required>
                </div>
                <div class="col-sm-3">
                    <label class="form-label fw-semibold" for="tgl2">Sampai tanggal</label>
                    <input type="date" id="tgl2" name="tgl2" class="form-control" value="{{ $tgl2 }}" required>
                </div>
                <div class="col-sm-3">
                    <button class="btn btn-primary w-100"><i class="fas fa-filter me-1"></i> Tampilkan</button>
                </div>
            </div>
        </form>

        {{-- Laporan utama: satu halaman penuh, untuk screenshot --}}
        <div class="closing-report mb-4">
            <div class="closing-head">
                <div>
                    <div class="brand">CV Agri Laras</div>
                    <h2>Laporan Closing {{ $lokasiOptions[$lokasi] }}</h2>
                </div>
                <div class="tgl">{{ $tglLabel }}</div>
            </div>

            <div class="closing-grid">
                <div class="closing-sec">
                    <h4>Per jenis telur</h4>
                    @forelse($items as $row)
                        <div class="closing-row">
                            <div>
                                <span class="nama">{{ $row->nm_telur }}</span>
                                <span class="sub">
                                    @if($row->bungkus > 0)
                                        {{ number_format($row->bungkus, 0, ',', '.') }} bungkus ({{ number_format($row->pcs, 0, ',', '.') }} pcs) · Rp {{ number_format($row->harga_bungkus, 0, ',', '.') }}/bungkus · Rp {{ number_format($row->harga_pcs, 0, ',', '.') }}/pcs
                                    @elseif($row->pcs > 0)
                                        {{ number_format($row->pcs, 0, ',', '.') }} pcs · Rp {{ number_format($row->harga_pcs, 0, ',', '.') }}/pcs
                                    @endif
                                    @if($row->gram > 0)
                                        @if($row->pcs > 0) · @endif {{ number_format($row->gram, 0, ',', '.') }} gr · Rp {{ number_format($row->harga_kg, 0, ',', '.') }}/kg
                                    @endif
                                    @if($lokasi === 'gabungan')
                                        <br>BJM Rp {{ number_format($row->rp_alpa, 0, ',', '.') }} · MTD Rp {{ number_format($row->rp_mtd, 0, ',', '.') }}
                                    @endif
                                </span>
                            </div>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'item', 'id' => $row->id_produk_telur]) }}">Rp {{ number_format($row->rp, 0, ',', '.') }}</a></span>
                        </div>
                    @empty
                        <div class="closing-kosong">Tidak ada penjualan pada tanggal ini.</div>
                    @endforelse
                    <div class="closing-row total">
                        <span class="nama">Total</span>
                        <span class="nilai">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</span>
                    </div>

                    <div class="closing-sec" style="margin-top: 28px;">
                        <h4>Uang masuk bank</h4>
                        @forelse($pelunasanAkun as $row)
                            <div class="closing-row">
                                <span class="nama">{{ $row->kode_perkiraan }} {{ $row->nama }}</span>
                                <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'akun', 'kode' => $row->kode_perkiraan]) }}">Rp {{ number_format($row->total, 0, ',', '.') }}</a></span>
                            </div>
                        @empty
                            <div class="closing-kosong">Belum ada uang masuk tercatat.</div>
                        @endforelse
                    </div>
                </div>

                <div class="closing-sec">
                    <h4>Piutang per orang (sampai tanggal akhir)</h4>
                    @forelse($piutangOrang as $row)
                        <div class="closing-row">
                            <div>
                                <span class="nama">{{ $row->customer }}</span>
                                <span class="sub">Awal Rp {{ number_format($row->awal, 0, ',', '.') }} · Penjualan Rp {{ number_format($row->penjualan, 0, ',', '.') }} · Lunas Rp {{ number_format($row->pelunasan, 0, ',', '.') }}</span>
                            </div>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'orang', 'id' => $row->id_customer, 'customer' => $row->customer]) }}">Rp {{ number_format($row->sisa, 0, ',', '.') }}</a></span>
                        </div>
                    @empty
                        <div class="closing-kosong">Tidak ada piutang.</div>
                    @endforelse
                    <div class="closing-row total">
                        <span class="nama">Total piutang</span>
                        <span class="nilai">Rp {{ number_format($ringkasan['piutang_akhir'], 0, ',', '.') }}</span>
                    </div>
                </div>
            </div>
            <div class="closing-kpi">
                <div class="utama">
                    <small>Total penjualan</small>
                    <strong><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'bills']) }}">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</a></strong>
                </div>
                @if($lokasi === 'gabungan')
                <div>
                    <small>Total BJM</small>
                    <strong>Rp {{ number_format($ringkasan['total_bjm'], 0, ',', '.') }}</strong>
                </div>
                <div>
                    <small>Total MTD</small>
                    <strong>Rp {{ number_format($ringkasan['total_mtd'], 0, ',', '.') }}</strong>
                </div>
                @endif
                <div>
                    <small>Jumlah bill</small>
                    <strong><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'bills']) }}">{{ $ringkasan['jumlah_bill'] }}</a></strong>
                </div>
                <div>
                    <small>Rata-rata / bill</small>
                    <strong>Rp {{ number_format($ringkasan['rata_per_bill'], 0, ',', '.') }}</strong>
                </div>
                <div>
                    <small>Lunas langsung</small>
                    <strong><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'bills', 'status' => 'paid']) }}">Rp {{ number_format($ringkasan['lunas'], 0, ',', '.') }}</a></strong>
                </div>
                <div>
                    <small>Piutang baru</small>
                    <strong><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'bills', 'status' => 'unpaid']) }}">Rp {{ number_format($ringkasan['piutang_baru'], 0, ',', '.') }}</a></strong>
                </div>
            </div>
        </div>

        {{-- Daftar bill --}}
        <h5 class="fw-bold mb-3">Daftar bill</h5>
        <div class="table-responsive">
            <table class="table table-bordered table-sm bill-table">
                <thead>
                    <tr>
                        <th>No nota</th>
                        <th>Lokasi</th>
                        <th>Tanggal</th>
                        <th>Customer</th>
                        <th>Tipe</th>
                        <th>Status</th>
                        <th>Cek</th>
                        <th class="amount">Total Rp</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($bills as $row)
                        <tr>
                            <td>{{ $row->no_nota }}</td>
                            <td>{{ $row->lokasi === 'alpa' ? 'BJM' : 'MTD' }}</td>
                            <td>{{ $row->tgl }}</td>
                            <td>{{ $row->customer }}</td>
                            <td>{{ $row->tipe }}</td>
                            <td>{{ $row->status === 'paid' ? 'Lunas' : 'Piutang' }}</td>
                            <td>{{ $row->cek === 'Y' ? 'Sudah' : 'Belum' }}</td>
                            <td class="amount">Rp {{ number_format($row->ttl_rp, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">Tidak ada bill pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-slot>
</x-theme.app>
