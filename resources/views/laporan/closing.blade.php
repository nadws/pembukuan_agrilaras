@php $det = fn (array $q) => route('laporan.closing.detail', array_merge(['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2], $q)); @endphp
<x-theme.app title="{{ $title }}" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">Laporan Closing {{ $lokasiOptions[$lokasi] }}</h5>
                <small class="text-muted">Closing penjualan telur harian untuk owner. Default hari ini.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('laporan.closing.omset', ['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2]) }}" class="btn btn-outline-success btn-sm"><i class="fas fa-chart-line me-1"></i> Omset</a>
                <a href="{{ route('laporan') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Daftar Laporan</a>
            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <style>
            .month-filter { padding: 16px; border: 1px solid #dce4f2; border-radius: 12px; background: #f7f9fd; }

            /* Laporan utama: gaya rapi seperti Rincian penjualan / Pembayaran diterima (resto) */
            .closing-report { background: #f5f7fa; border: 1px solid #e5e9ef; border-radius: 16px; overflow: hidden; font-family: 'Segoe UI', Arial, sans-serif; color: #1f2937; font-size: 14px; }
            .closing-head { padding: 18px 22px; background: #fff; border-bottom: 1px solid #e5e9ef; }
            .closing-head .tgl { font-size: 16px; font-weight: 600; color: #111827; }
            .closing-kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; padding: 16px 22px; background: #fff; border-bottom: 1px solid #e5e9ef; }
            .closing-kpi div { padding: 12px 14px; border-radius: 12px; background: #fff; border: 1px solid #e5e9ef; }
            .closing-kpi small { display: block; font-size: 11px; color: #6b7280; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; }
            .closing-kpi strong { display: block; margin-top: 6px; font-size: 18px; font-weight: 700; color: #111827; font-variant-numeric: tabular-nums; }
            .closing-kpi div.utama { background: #2f7d6d; border-color: #2f7d6d; }
            .closing-kpi .sub { display: block; margin-top: 4px; font-size: 11px; color: #6b7280; font-weight: 400; }
            .closing-kpi div.utama small { color: #d1ebe4; }
            .closing-kpi div.utama strong { color: #fff; }
            .closing-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; padding: 16px 22px 22px; align-items: start; }
            .closing-sec { background: #fff; border: 1px solid #e5e9ef; border-radius: 12px; padding: 16px 18px; }
            .closing-sec h4.band { margin: -16px -18px 6px; padding: 10px 18px; border-bottom: 0; border-radius: 12px 12px 0 0; }
            .closing-sec h4.telur { background: #e6f2ee; color: #2f6f60; }
            .closing-sec h4.umum { background: #e8eefb; color: #2f4f9e; }
            .closing-sec h4.ayam { background: #fbf1e1; color: #8a5a12; }
            .closing-sec h4 { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; margin: 0 0 4px; font-size: 14px; font-weight: 700; color: #111827; padding-bottom: 8px; border-bottom: 1px solid #e5e9ef; }
            .closing-sec h4 .cap { font-size: 12px; font-weight: 400; color: #9ca3af; }
            .closing-row { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 10px 0; border-bottom: 1px solid #f1f3f6; }
            .closing-row:last-child { border-bottom: 0; }
            .closing-row .nama { font-weight: 500; font-size: 14px; color: #111827; }
            .closing-row .sub { display: block; margin-top: 2px; font-size: 12px; color: #6b7280; font-weight: 400; }
            .closing-row .nilai { font-weight: 500; font-size: 14px; white-space: nowrap; font-variant-numeric: tabular-nums; color: #111827; }
            .closing-row.total { border-bottom: 0; border-top: 1px solid #d1d5db; margin-top: 6px; padding-top: 12px; }
            .closing-row.total .nama, .closing-row.total .nilai { font-weight: 500; font-size: 15px; color: #111827; }
            .closing-row.total.besar { border-top: 2px solid #111827; }
            .closing-row.total.besar .nama, .closing-row.total.besar .nilai { font-weight: 600; font-size: 17px; }
            .closing-kosong { color: #9ca3af; padding: 10px 0; font-size: 13px; }
            .closing-piutang { margin-top: 14px; border: 1px dashed #d6dbe3; border-radius: 12px; padding: 4px 16px; background: #fff; }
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
                <div class="tgl">{{ $tglLabel }} · {{ $lokasiOptions[$lokasi] }}</div>
            </div>

            <div class="closing-kpi">
                <div class="utama">
                    <small>Total penjualan</small>
                    <strong>Rp {{ number_format($ringkasan['total_semua'], 0, ',', '.') }}</strong>
                </div>
                <div>
                    <small>Telur</small>
                    <strong><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'bills']) }}">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</a></strong>
                    @if($lokasi === 'gabungan')
                        <span class="sub">BJM Rp {{ number_format($ringkasan['total_bjm'], 0, ',', '.') }} · MTD Rp {{ number_format($ringkasan['total_mtd'], 0, ',', '.') }}</span>
                    @endif
                </div>
                <div>
                    <small>Umum</small>
                    <strong>Rp {{ number_format($ringkasan['total_umum'], 0, ',', '.') }}</strong>
                </div>
                <div>
                    <small>Ayam</small>
                    <strong>Rp {{ number_format($ringkasan['total_ayam'], 0, ',', '.') }}</strong>
                </div>
            </div>
            <div class="closing-grid">
                <div class="closing-sec">
                    <h4 class="band telur">Penjualan telur</h4>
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
                        <div class="closing-kosong">Tidak ada penjualan telur pada tanggal ini.</div>
                    @endforelse
                    <div class="closing-row total">
                        <span class="nama">Total telur</span>
                        <span class="nilai">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</span>
                    </div>

                    @if($umum->isNotEmpty())
                        <h4 class="band umum" style="margin-top: 18px;">Penjualan umum</h4>
                        @foreach($umum as $row)
                            <div class="closing-row">
                                <div>
                                    <span class="nama">{{ $row->nama }}</span>
                                    <span class="sub">{{ number_format($row->qty, 0, ',', '.') }} · Rp {{ number_format($row->harga, 0, ',', '.') }}/satuan</span>
                                </div>
                                <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'umum', 'id' => $row->id_produk]) }}">Rp {{ number_format($row->rp, 0, ',', '.') }}</a></span>
                            </div>
                        @endforeach
                        <div class="closing-row total">
                            <span class="nama">Total umum</span>
                            <span class="nilai">Rp {{ number_format($ringkasan['total_umum'], 0, ',', '.') }}</span>
                        </div>
                    @endif

                    @if($ayam->isNotEmpty())
                        <h4 class="band ayam" style="margin-top: 18px;">Penjualan ayam</h4>
                        @foreach($ayam as $row)
                            <div class="closing-row">
                                <div>
                                    <span class="nama">{{ $row->nama }}</span>
                                    <span class="sub">{{ number_format($row->qty, 0, ',', '.') }} · Rp {{ number_format($row->harga, 0, ',', '.') }}/satuan</span>
                                </div>
                                <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'ayam']) }}">Rp {{ number_format($row->rp, 0, ',', '.') }}</a></span>
                            </div>
                        @endforeach
                        <div class="closing-row total">
                            <span class="nama">Total ayam</span>
                            <span class="nilai">Rp {{ number_format($ringkasan['total_ayam'], 0, ',', '.') }}</span>
                        </div>
                    @endif

                    <div class="closing-row total besar">
                        <span class="nama">Total keseluruhan</span>
                        <span class="nilai">Rp {{ number_format($ringkasan['total_semua'], 0, ',', '.') }}</span>
                    </div>
                </div>

                <div>
                    <div class="closing-sec">
                        <h4>Uang masuk hari ini</h4>
                        @forelse($pelunasanAkun as $row)
                            <div class="closing-row">
                                <div>
                                    <span class="nama">{{ $row->nama }}</span>
                                </div>
                                <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'akun', 'kode' => $row->kode_perkiraan]) }}">Rp {{ number_format($row->total, 0, ',', '.') }}</a></span>
                            </div>
                        @empty
                            <div class="closing-kosong">Belum ada uang masuk.</div>
                        @endforelse
                        <div class="closing-row total">
                            <span class="nama">Total uang masuk <i class="fas fa-info-circle text-muted" data-bs-toggle="tooltip" data-bs-placement="top" title="Semua pembayaran yang masuk di tanggal yang dipilih, termasuk pelunasan nota lama."></i></span>
                            <span class="nilai">Rp {{ number_format($ringkasan['pelunasan'], 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="closing-sec" style="margin-top: 16px;">
                        <h4>Dari uang masuk ke total penjualan</h4>
                        <div class="closing-row">
                            <span class="nama">Total uang masuk</span>
                            <span class="nilai">Rp {{ number_format($ringkasan['pelunasan'], 0, ',', '.') }}</span>
                        </div>
                        @if (round($ringkasan['piutang_baru']) != 0)
                        <div class="closing-row">
                            <span class="nama">+ Piutang baru</span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'bills', 'status' => 'unpaid']) }}">Rp {{ number_format($ringkasan['piutang_baru'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        @if (round($ringkasan['dibayar_lain']) != 0)
                        <div class="closing-row">
                            <span class="nama">+ Dibayar tanggal lain</span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'lunaslain']) }}">Rp {{ number_format($ringkasan['dibayar_lain'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        @if (round($ringkasan['belum_masuk_umum']) != 0)
                        <div class="closing-row">
                            <span class="nama">+ Umum belum masuk kas <i class="fas fa-info-circle text-muted" data-bs-toggle="tooltip" data-bs-placement="top" title="Penjualan umum dikurangi yang sudah masuk kas umum."></i></span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'umum']) }}">Rp {{ number_format($ringkasan['belum_masuk_umum'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        @if (round($ringkasan['belum_masuk_ayam']) != 0)
                        <div class="closing-row">
                            <span class="nama">+ Ayam belum masuk kas <i class="fas fa-info-circle text-muted" data-bs-toggle="tooltip" data-bs-placement="top" title="Penjualan ayam dikurangi yang sudah masuk kas ayam."></i></span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'ayam']) }}">Rp {{ number_format($ringkasan['belum_masuk_ayam'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        @if (round($ringkasan['selisih_lama']) != 0)
                        <div class="closing-row">
                            <span class="nama">− Bayaran nota lama <span class="sub">bukan penjualan hari ini</span></span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'selisih']) }}">− Rp {{ number_format($ringkasan['selisih_lama'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        @if (round($ringkasan['selisih_lebih']) != 0)
                        <div class="closing-row">
                            <span class="nama">− Kelebihan bayar</span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'selisih']) }}">− Rp {{ number_format($ringkasan['selisih_lebih'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        @if (round($ringkasan['selisih_sisa']) != 0)
                        <div class="closing-row">
                            <span class="nama">− Belum terjelaskan</span>
                            <span class="nilai"><a class="text-reset" target="_blank" href="{{ $det(['jenis' => 'selisih']) }}">− Rp {{ number_format($ringkasan['selisih_sisa'], 0, ',', '.') }}</a></span>
                        </div>
                        @endif
                        <div class="closing-row total besar">
                            <span class="nama">= Total penjualan</span>
                            <span class="nilai">Rp {{ number_format($ringkasan['total_semua'], 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Gambar laporan: salin untuk di-paste ke WA, atau unduh PNG --}}
        <div class="d-flex justify-content-end px-4 mb-4">
        <div class="btn-group">
            <button type="button" class="btn btn-success btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="fas fa-image me-1"></i> Gambar laporan</button>
            <ul class="dropdown-menu">
                <li><button type="button" class="dropdown-item" id="btnSalinGambar"><i class="fas fa-copy me-2"></i>Salin gambar</button></li>
                <li><button type="button" class="dropdown-item" id="btnUnduhGambar"><i class="fas fa-download me-2"></i>Unduh PNG</button></li>
            </ul>
        </div>
        </div>
        <div class="px-4 mb-4">
            @include('laporan.closing_harga')
        </div>
        <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
        <script>
            if (window.bootstrap) {
                document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
            }
            (function () {
                const namaFile ='closing-{{ $tgl1 }}-{{ $lokasi }}.png';

                function unduh(blob) {
                    const a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = namaFile;
                    a.click();
                    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
                }

                // Clipboard modern (HTTPS/localhost), lalu cara lama: pilih gambar lalu copy.
                async function salin(blob, dataUrl) {
                    if (navigator.clipboard && window.ClipboardItem) {
                        try {
                            await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                            return true;
                        } catch (e) { /* lanjut ke cara lama */ }
                    }
                    const box = document.createElement('div');
                    box.contentEditable = true;
                    box.style.cssText = 'position:fixed;left:-9999px;top:0';
                    const img = new Image();
                    img.src = dataUrl;
                    await img.decode();
                    box.appendChild(img);
                    document.body.appendChild(box);
                    const range = document.createRange();
                    range.selectNodeContents(box);
                    const sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                    const ok = document.execCommand('copy');
                    sel.removeAllRanges();
                    document.body.removeChild(box);
                    return ok;
                }

                async function buatGambar() {
                    const canvas = await html2canvas(document.querySelector('.closing-report'), { scale: 2, backgroundColor: '#f5f7fa' });
                    return {
                        dataUrl: canvas.toDataURL('image/png'),
                        blob: await new Promise(r => canvas.toBlob(r, 'image/png')),
                    };
                }

                document.getElementById('btnSalinGambar').addEventListener('click', async function () {
                    try {
                        const g = await buatGambar();
                        alert(await salin(g.blob, g.dataUrl)
                            ? 'Gambar tersalin. Tinggal Ctrl+V di chat WA.'
                            : 'Browser ini tidak bisa menyalin gambar. Pakai Unduh PNG.');
                    } catch (e) {
                        alert('Gagal membuat gambar: ' + e.message);
                    }
                });

                document.getElementById('btnUnduhGambar').addEventListener('click', async function () {
                    try {
                        unduh((await buatGambar()).blob);
                    } catch (e) {
                        alert('Gagal membuat gambar: ' + e.message);
                    }
                });
            })();
        </script>

    </x-slot>
</x-theme.app>
