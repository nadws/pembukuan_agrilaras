@php
    $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.');
    $lokasiLabel = fn ($k) => ['alpa' => 'BJM', 'mtd' => 'MTD'][$k] ?? '-';
    $totalOmset = $omset['telur'] + $omset['umum'] + $omset['ayam'];
    $totalKas = (float) $kas->sum();
    $totalBelum = (float) $belumBayar->sum();
    // Warna per jenis telur (bukan per kolom): Coklat per kg/pcs/bungkus sama warnanya. Header lebih tua, isi lebih muda.
@endphp
<x-theme.app title="{{ $title }}" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">Omset {{ $lokasiOptions[$lokasi] }}</h5>
                <small class="text-muted">{{ $tglLabel }}</small>
            </div>
            <a href="{{ route('laporan.closing', ['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2]) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Kembali ke closing</a>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <style>
            .om-wrap { font-family: Inter, 'Segoe UI', system-ui, sans-serif; color: #1e2a44; }
            .month-filter { padding: 16px; border: 1px solid #dce4f2; border-radius: 12px; background: #f7f9fd; }
            .om-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 16px; }
            .om-card { background: #fff; border: 1px solid #e5e9f2; border-radius: 14px; padding: 14px 16px; }
            .om-card .lbl { font-size: 12px; color: #6b7692; }
            .om-card .val { font-size: 20px; font-weight: 700; margin-top: 4px; }
            .om-card .sub { font-size: 11px; color: #8b93a8; margin-top: 2px; }
            .om-panels { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
            .om-panel h6 { font-size: 14px; font-weight: 700; margin: 0 0 10px; }
            .om-row { display: flex; justify-content: space-between; align-items: baseline; padding: 7px 0; border-bottom: 1px solid #f0f2f7; font-size: 13px; }
            .om-row:last-child { border-bottom: 0; }
            .om-row .nm { color: #3b4560; }
            .om-row .nm small { display: block; color: #8b93a8; font-size: 11px; }
            .om-row .nl { font-variant-numeric: tabular-nums; font-weight: 600; }
            .om-row.total { font-weight: 700; border-top: 1px solid #1e2a44; border-bottom: 0; margin-top: 4px; padding-top: 10px; }
            .om-table { width: 100%; border-collapse: collapse; font-size: 13px; border: 1px solid #5b6478; }
            .om-table th { font-size: 12px; color: #6b7692 !important; background: #fff !important; font-weight: 600; text-align: left; padding: 8px 10px; border-bottom: 1px solid #5b6478; border-right: 1px solid #5b6478; }
            .om-table td { padding: 8px 10px; border-bottom: 1px solid #8a92a6; border-right: 1px solid #8a92a6; vertical-align: top; color: #1e2a44; background: #fff; }
            .om-table th:last-child, .om-table td:last-child { border-right: 0; }
            .om-table th + th, .om-table td + td { border-left: 1px solid #8a92a6; }
            .om-table .r { text-align: right; font-variant-numeric: tabular-nums; }
            .om-table td.beda { background: #fff8e6; }
            .om-table a, .om-row a { color: inherit; border-bottom: 1px dotted #8b93a8; text-decoration: none; }
            @media (max-width: 768px) { .om-stats { grid-template-columns: 1fr 1fr; } .om-panels { grid-template-columns: 1fr; } }
        </style>
        <div class="om-wrap">
            {{-- Lokasi & filter: sama dengan halaman Closing --}}
            <ul class="nav nav-pills mb-3">
                @foreach($lokasiOptions as $kode => $label)
                    <li class="nav-item">
                        <a class="nav-link {{ $lokasi === $kode ? 'active' : '' }}"
                           href="{{ request()->fullUrlWithQuery(['lokasi' => $kode]) }}">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
            <form method="get" class="month-filter mb-4">
                <input type="hidden" name="lokasi" value="{{ $lokasi }}">
                <div class="row g-2 align-items-end">
                    <div class="col-sm-3">
                        <label class="form-label fw-semibold" for="tgl1">Dari tanggal</label>
                        <input type="date" id="tgl1" name="tgl1" class="form-control" value="{{ $tgl1 }}" required>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label fw-semibold" for="tgl2">Sampai tanggal</label>
                        <input type="date" id="tgl2" name="tgl2" class="form-control" value="{{ $tgl2 }}" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label fw-semibold" for="pelanggan">Pelanggan</label>
                        <select id="pelanggan" name="pelanggan" class="form-select">
                            <option value="">Semua pelanggan</option>
                            @foreach($daftarPelanggan as $pl)
                                <option value="{{ $pl->id_customer }}" @selected((string) $pelanggan === (string) $pl->id_customer)>{{ $pl->nm_customer }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-2">
                        <button class="btn btn-primary w-100"><i class="fas fa-filter me-1"></i> Tampilkan</button>
                    </div>
                </div>
            </form>

            <div class="om-stats">
                <div class="om-card"><div class="lbl">Total omset</div><div class="val">{{ $rp($totalOmset) }}</div><div class="sub">telur, umum & ayam</div></div>
                <div class="om-card"><div class="lbl">Masuk kas</div><div class="val">{{ $rp($totalKas) }}</div><div class="sub">semua akun bank hari itu</div></div>
                <div class="om-card"><div class="lbl">Belum dibayar</div><div class="val">{{ $rp($totalBelum) }}</div><div class="sub">nota telur belum lunas</div></div>
                <div class="om-card"><div class="lbl">Dibayar tanggal lain</div><div class="val">{{ $rp($dibayarLain) }}</div><div class="sub">nota lunas di hari lain</div></div>
            </div>

            <div class="om-panels">
                <div class="om-card om-panel">
                    <h6>Rincian omset</h6>
                    <div class="om-row"><span class="nm">Telur</span><span class="nl">{{ $rp($omset['telur']) }}</span></div>
                    <div class="om-row"><span class="nm">Umum</span><span class="nl">{{ $rp($omset['umum']) }}</span></div>
                    <div class="om-row"><span class="nm">Ayam</span><span class="nl">{{ $rp($omset['ayam']) }}</span></div>
                    <div class="om-row total"><span>Total omset</span><span>{{ $rp($totalOmset) }}</span></div>
                </div>
                <div class="om-card om-panel">
                    <h6>Kas / bank hari itu</h6>
                    @forelse($kas as $nama => $nilai)
                        <div class="om-row"><span class="nm">{{ $nama }}</span><span class="nl">{{ $rp($nilai) }}</span></div>
                    @empty
                        <div class="om-row"><span class="nm">Tidak ada uang masuk</span><span class="nl">-</span></div>
                    @endforelse
                    <div class="om-row total"><span>Total masuk kas</span><span>{{ $rp($totalKas) }}</span></div>
                    <div class="om-row"><span class="nm">Belum dibayar (nota)</span><span class="nl"><a href="{{ route('laporan.closing.detail', ['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2, 'jenis' => 'bills', 'status' => 'unpaid']) }}" target="_blank">{{ $rp($totalBelum) }}</a></span></div>
                </div>
            </div>

            <div class="om-card">
                @include('laporan.closing_harga')
            </div>
        </div>
    </x-slot>
</x-theme.app>
