<x-theme.app title="{{ $title }}" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">Laporan Akhir Bulan</h5>
                <small class="text-muted">Ringkasan posisi piutang, penarikan uang, dan uang penjualan</small>
            </div>
            <a href="{{ route('laporan') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Daftar Laporan</a>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <style>
            .month-filter { padding: 16px; border: 1px solid #dce4f2; border-radius: 12px; background: #f7f9fd; }
            .month-filter.away { display: none; }
            .month-filter.away.open { display: block; position: fixed; right: 20px; bottom: 64px; z-index: 1040; width: 340px; background: #fff; box-shadow: 0 10px 28px rgba(35,60,115,.18); }
            .month-filter.away.open .row > div { flex: 0 0 100%; max-width: 100%; }
            .filter-toggle { display: none; position: fixed; right: 20px; bottom: 20px; z-index: 1041; padding: 6px 12px; font-size: 12px; border-radius: 20px; box-shadow: 0 4px 10px rgba(35,60,115,.2); }
            .filter-toggle.show { display: inline-block; }
            .summary-card { height: 100%; padding: 20px 24px; border: 1px solid #e1e7f2; border-radius: 15px; background: #fff; box-shadow: 0 7px 20px rgba(35,60,115,.07); }
            .summary-card small { display: block; color: #7583a0; font-size: 11px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; }
            .summary-card strong { display: block; margin: 8px 0; color: #18366f; font-size: 25px; }
            .summary-card span { color: #74829a; font-size: 12px; }
            .change-up { color: #c0392b !important; }
            .change-down { color: #16834b !important; }
            .withdrawal-report { overflow: hidden; border: 1px solid #dce4f2; border-radius: 14px; background: #fff; }
            .withdrawal-report table { width: 100%; min-width: 0; margin: 0; table-layout: fixed; }
            .withdrawal-report thead th { padding: 9px 7px; background: #304f9e; color: #fff; font-size: 11px; line-height: 1.25; white-space: normal; }
            .withdrawal-report th:first-child, .withdrawal-report td:first-child { width: 37%; }
            .withdrawal-report th.amount, .withdrawal-report td.amount { width: 21%; }
            .withdrawal-report td { padding: 9px 7px; font-size: 12px; }
            .withdrawal-report .amount { text-align: right; white-space: nowrap; font-size: 11px; font-variant-numeric: tabular-nums; }
            .withdrawal-report .detail-link { color: #3457b2; text-decoration: none; }
            .withdrawal-report .detail-link:hover { text-decoration: underline; }
            .withdrawal-report .amount .detail-link { border-bottom: 1px dotted #3457b2; }
            .withdrawal-report .total-row td { border-top: 2px solid #304f9e; background: #eef3ff; font-weight: 750; }

            .penjualan-report thead th { background: #198754; }
            .penjualan-report th:first-child, .penjualan-report td:first-child { width: 48%; }
            .penjualan-report th.amount, .penjualan-report td.amount { width: 26%; }
            .penjualan-report .total-row td { border-top: 2px solid #198754; background: #f0fdf4; }
            .bank-cost-report { border-color: #d8d2f0; }
            .bank-cost-report thead th { background: #6f42c1; }
            .bank-cost-report .total-row td { border-top: 2px solid #6f42c1; background: #f5f1ff; }
            .bank-project-report thead th { background: #0d6efd; }
            .bank-project-report .total-row td { border-top: 2px solid #0d6efd; background: #eef6ff; }

            .gear-button { display: inline-flex; width: 32px; height: 32px; align-items: center; justify-content: center; border-radius: 8px; font-size: 13px; }
            .transaction-check { padding: 10px 12px; border: 1px solid #e1e7f2; border-radius: 10px; background: #f9fbff; }
            .transaction-check + .transaction-check { margin-top: 8px; }
            .account-list { max-height: 260px; overflow-y: auto; padding-right: 4px; }
            .account-list .transaction-check { padding: 8px 10px; font-size: 13px; }
            @media(max-width: 991px) {
                .withdrawal-report { overflow-x: auto; }
                .withdrawal-report table { min-width: 600px; table-layout: auto; }
                .withdrawal-report th:first-child, .withdrawal-report td:first-child, .withdrawal-report th.amount, .withdrawal-report td.amount { width: auto; }
            }
        </style>

        {{-- Top Month Filter --}}
        <form method="get" class="month-filter mb-4">
            <div class="row g-2 align-items-end">
                @foreach($selectedTransactionTypes as $type)
                    <input type="hidden" name="tipe[]" value="{{ $type }}">
                @endforeach
                @foreach($selectedAccountIds as $accountId)
                    <input type="hidden" name="akun[]" value="{{ $accountId }}">
                @endforeach
                @if($allTransactionTypes)
                    <input type="hidden" name="semua_tipe" value="1">
                @endif

                @foreach($selectedPenjualanTypes as $type)
                    <input type="hidden" name="tipe_penjualan[]" value="{{ $type }}">
                @endforeach
                @foreach($selectedPenjualanAccountIds as $accountId)
                    <input type="hidden" name="akun_penjualan[]" value="{{ $accountId }}">
                @endforeach
                @if($allPenjualanTypes)
                    <input type="hidden" name="semua_tipe_penjualan" value="1">
                @endif

                <div class="col-sm-4">
                    <label class="form-label fw-semibold" for="tgl1">Dari tanggal</label>
                    <input type="date" id="tgl1" name="tgl1" class="form-control" value="{{ $startDate->toDateString() }}" required>
                </div>
                <div class="col-sm-3">
                    <label class="form-label fw-semibold" for="tgl2">Sampai tanggal</label>
                    <input type="date" id="tgl2" name="tgl2" class="form-control" value="{{ $currentCutoff->toDateString() }}" required>
                </div>
                <div class="col-sm-3">
                    <button class="btn btn-primary w-100"><i class="fas fa-filter me-1"></i> Tampilkan</button>
                </div>
            </div>
        </form>
        <button type="button" class="btn btn-primary filter-toggle" id="filterToggle"><i class="fas fa-calendar-alt me-1"></i> Filter tanggal</button>
        <script>
            (function () {
                var panel = document.querySelector('.month-filter');
                var toggle = document.getElementById('filterToggle');
                // Posisi filter asli di halaman (dihitung saat load, sebelum di-scroll).
                var batasBawah = panel.getBoundingClientRect().bottom + (window.pageYOffset || 0);
                toggle.addEventListener('click', function () {
                    panel.classList.toggle('open');
                    toggle.textContent = panel.classList.contains('open') ? 'Tutup filter' : 'Filter tanggal';
                });
                // Saat filter asli sudah lewat dari layar: sembunyikan, lalu tombol memunculkannya sebagai panel melayang.
                function cekScroll() {
                    var y = window.pageYOffset || document.documentElement.scrollTop || 0;
                    var lewat = y > batasBawah;
                    panel.classList.toggle('away', lewat);
                    toggle.classList.toggle('show', lewat);
                    if (!lewat) {
                        panel.classList.remove('open');
                        toggle.textContent = 'Filter tanggal';
                    }
                }
                window.addEventListener('scroll', cekScroll, { passive: true });
                cekScroll();
            })();
        </script>

        @php 
            $fmt = fn($value) => 'Rp ' . number_format((float)$value, 0, ',', '.'); 
            $difference = $currentTotal - $previousTotal; 
        @endphp

        {{-- Piutang KPI Cards --}}
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="summary-card">
                    <small>Saldo Piutang Awal</small>
                    <strong>{{ $fmt($previousTotal) }}</strong>
                    <span>Posisi s.d. {{ $previousCutoff->translatedFormat('d F Y') }}</span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="summary-card">
                    <small>Saldo Piutang Akhir</small>
                    <strong>{{ $fmt($currentTotal) }}</strong>
                    <span>Posisi s.d. {{ $currentCutoff->translatedFormat('d F Y') }}</span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="summary-card">
                    <small>Perubahan Saldo</small>
                    <strong class="{{ $difference > 0 ? 'change-up' : ($difference < 0 ? 'change-down' : '') }}">{{ $fmt($difference) }}</strong>
                    <span>{{ $difference > 0 ? 'Piutang bertambah' : ($difference < 0 ? 'Piutang berkurang' : 'Tidak ada perubahan') }}</span>
                </div>
            </div>
        </div>

        {{-- Dual Tables: Laporan Penarikan Uang & Laporan Uang Penjualan --}}
        <div class="row g-3 mb-4">
            {{-- 1. Laporan Penarikan Uang --}}
            <div class="col-lg-6">
                <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-2">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="mb-0">Laporan Penarikan Uang</h5>
                            <button type="button" class="btn btn-outline-primary gear-button" data-bs-toggle="modal" data-bs-target="#filterTipeTransaksi" title="{{ $kodeAkun['aktif'] ? 'Nonaktif: sedang pakai mode Kode Akun' : 'Setting Akun & Tipe Transaksi Penarikan Uang' }}" @disabled($kodeAkun['aktif'])>
                                <i class="fas fa-cog"></i>
                            </button>
                            <button type="button" class="btn {{ $kodeAkun['aktif'] ? 'btn-primary' : 'btn-outline-primary' }} gear-button gap-1 px-2" style="width: auto;" data-bs-toggle="modal" data-bs-target="#settingKodeAkun" title="Setting Kode Akun Penarikan Uang">
                                <i class="fas fa-cog"></i> Kode Akun
                            </button>
                        </div>
                        <small class="text-muted">
                            Periode {{ $startDate->translatedFormat('d F Y') }} – {{ $currentCutoff->translatedFormat('d F Y') }} · {{ $kodeAkun['aktif'] ? 'Mode Kode Akun' : ($selectedTransactionTypes ? collect($selectedTransactionTypes)->map(fn($type) => $transactionTypeOptions[$type]['label'])->implode(', ') : 'Semua tipe transaksi') }}
                        </small>
                    </div>
                    <div class="text-end">
                        <small class="text-muted d-block">Total Uang Ditarik</small>
                        <strong class="text-primary fs-5">{{ $fmt($withdrawalTotal) }}</strong>
                    </div>
                </div>
                <div class="withdrawal-report table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Nama Akun</th>
                                <th class="amount">Debit</th>
                                <th class="amount">Kredit</th>
                                <th class="amount">Total Uang Ditarik</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($withdrawalRows as $row)
                                @php 
                                    $detailUrl = route('laporan.akhir-bulan.penarikan-detail', [
                                        'akun' => $row->id_akun_perkiraan,
                                        'tgl1' => $startDate->toDateString(),
                                        'tgl2' => $currentCutoff->toDateString(),
                                        'tipe' => $selectedTransactionTypes,
                                        'akun_filter' => $selectedAccountIds,
                                        'semua_tipe' => $allTransactionTypes ? 1 : null,
                                        'tipe_penjualan' => $selectedPenjualanTypes,
                                        'akun_penjualan' => $selectedPenjualanAccountIds,
                                        'semua_tipe_penjualan' => $allPenjualanTypes ? 1 : null,
                                    ]); 
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ $detailUrl }}" class="detail-link"><strong>{{ $row->nama }}</strong></a>
                                        <small class="d-block text-muted">{{ $row->kode_perkiraan }}</small>
                                    </td>
                                    <td class="amount">{{ $fmt($row->debit) }}</td>
                                    <td class="amount">{{ $fmt($row->kredit) }}</td>
                                    <td class="amount fw-semibold">
                                        <a href="{{ $detailUrl }}" class="detail-link" title="Lihat detail transaksi">{{ $fmt($row->total) }}</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-3">Tidak ada transaksi pada periode ini.</td>
                                </tr>
                            @endforelse
                            @if($withdrawalRows->isNotEmpty())
                                <tr class="total-row">
                                    <td>Total</td>
                                    <td class="amount">{{ $fmt($withdrawalDebit) }}</td>
                                    <td class="amount">{{ $fmt($withdrawalCredit) }}</td>
                                    <td class="amount">{{ $fmt($withdrawalTotal) }}</td>
                                </tr>
                            @endif
                            @if($kodeAkun['aktif'])
                                <tr>
                                    <td colspan="4" class="small text-muted">
                                        Mode Kode Akun: jurnal yang isinya hanya akun kas/bank terpilih dan akun bukan pendapatan
                                        ({{ $availableAccounts->whereIn('id_akun_perkiraan', $kodeAkun['akun'])->map(fn($a) => $a->kode_perkiraan . ' ' . $a->nama)->implode(', ') ?: '-' }})
                                        tidak dihitung. Kata pengecualian & tipe transaksi tidak dipakai.
                                    </td>
                                </tr>
                            @elseif(!empty($penarikanExclusions))
                                <tr>
                                    <td colspan="4" class="small text-muted">
                                        Dikecualikan dari tabel ini:
                                        <ul class="mb-0 ps-3">
                                            @foreach($penarikanExclusions as $exc)
                                                <li><code>{{ $exc['pola'] }}</code> — {{ $exc['keterangan'] }}</li>
                                            @endforeach
                                        </ul>
                                        <span class="d-block mt-1">(Diatur lewat tombol gir di atas, tanpa ubah database)</span>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 2. Laporan Uang Penjualan --}}
            <div class="col-lg-6">
                <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-2">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="mb-0">Laporan Uang Penjualan</h5>
                            <button type="button" class="btn btn-outline-success gear-button" data-bs-toggle="modal" data-bs-target="#filterTipePenjualan" title="{{ $kodeAkunPenjualan['aktif'] ? 'Nonaktif: sedang pakai mode Kode Akun' : 'Setting Akun & Tipe Transaksi Uang Penjualan' }}" @disabled($kodeAkunPenjualan['aktif'])>
                                <i class="fas fa-cog"></i>
                            </button>
                            <button type="button" class="btn {{ $kodeAkunPenjualan['aktif'] ? 'btn-success' : 'btn-outline-success' }} gear-button gap-1 px-2" style="width: auto;" data-bs-toggle="modal" data-bs-target="#settingKodeAkunPenjualan" title="Setting Kode Akun Uang Penjualan">
                                <i class="fas fa-cog"></i> Kode Akun
                            </button>
                        </div>
                        <small class="text-muted">
                            Periode {{ $startDate->translatedFormat('d F Y') }} – {{ $currentCutoff->translatedFormat('d F Y') }} · {{ $kodeAkunPenjualan['aktif'] ? 'Mode Kode Akun' : ($selectedPenjualanTypes ? collect($selectedPenjualanTypes)->map(fn($type) => $transactionTypeOptions[$type]['label'])->implode(', ') : 'Semua tipe transaksi') }}
                        </small>
                    </div>
                </div>
                <div class="withdrawal-report penjualan-report table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Nama Akun</th>
                                <th class="amount">Debit</th>
                                <th class="amount">Kredit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($penjualanRows as $row)
                                @php 
                                    $detailPenjualanUrl = route('laporan.akhir-bulan.penjualan-detail', [
                                        'akun' => $row->id_akun_perkiraan,
                                        'tgl1' => $startDate->toDateString(),
                                        'tgl2' => $currentCutoff->toDateString(),
                                        'tipe' => $selectedTransactionTypes,
                                        'akun_filter' => $selectedAccountIds,
                                        'semua_tipe' => $allTransactionTypes ? 1 : null,
                                        'tipe_penjualan' => $selectedPenjualanTypes,
                                        'akun_penjualan' => $selectedPenjualanAccountIds,
                                        'semua_tipe_penjualan' => $allPenjualanTypes ? 1 : null,
                                    ]); 
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ $detailPenjualanUrl }}" class="detail-link"><strong>{{ $row->nama }}</strong></a>
                                        <small class="d-block text-muted">{{ $row->kode_perkiraan }}</small>
                                    </td>
                                    <td class="amount">
                                        <a href="{{ $detailPenjualanUrl }}" class="detail-link" title="Lihat detail transaksi">{{ $fmt($row->debit) }}</a>
                                    </td>
                                    <td class="amount">
                                        <a href="{{ $detailPenjualanUrl }}" class="detail-link" title="Lihat detail transaksi">{{ $fmt($row->kredit) }}</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-3">Tidak ada transaksi pada periode ini.</td>
                                </tr>
                            @endforelse
                            @if($penjualanRows->isNotEmpty())
                                <tr class="total-row">
                                    <td>Total</td>
                                    <td class="amount">{{ $fmt($penjualanDebit) }}</td>
                                    <td class="amount">{{ $fmt($penjualanCredit) }}</td>
                                </tr>
                            @endif
                            @if($kodeAkunPenjualan['aktif'])
                                <tr>
                                    <td colspan="3" class="small text-muted">
                                        Mode Kode Akun: transfer antar akun kas/bank &amp; akun bukan pendapatan (diatur di gear Kode Akun Penarikan) tidak dihitung. Kata pengecualian &amp; tipe transaksi tidak dipakai.
                                    </td>
                                </tr>
                            @elseif(!empty($penjualanExclusions))
                                <tr>
                                    <td colspan="3" class="small text-muted">
                                        Dikecualikan dari tabel ini:
                                        <ul class="mb-0 ps-3">
                                            @foreach($penjualanExclusions as $exc)
                                                <li><code>{{ $exc['pola'] }}</code> — {{ $exc['keterangan'] }}</li>
                                            @endforeach
                                        </ul>
                                        <span class="d-block mt-1">(Diatur di <code>config/laporan_akhir_bulan.php</code>, tanpa ubah database)</span>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        @php
            $bb = fn ($row) => route('pembukuan-baru.buku-besar.detail', ['id' => $row->id_akun_perkiraan, 'tgl1' => $startDate->toDateString(), 'tgl2' => $currentCutoff->toDateString()]);
        @endphp
        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100 bank-cost-report">
                    <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div><h5 class="mb-0">Laporan Bank Cost</h5><small class="text-muted">Akun 110102, 110113, 210101 · tanpa utang usaha · saldo s/d akhir periode = buku besar</small></div>
                    <div class="d-flex align-items-center gap-2"><strong class="text-primary">{{ $fmt($bankCostTotal) }}</strong><button type="button" class="btn btn-outline-secondary gear-button" data-bs-toggle="modal" data-bs-target="#kecualiBankCost" title="Kecualikan keterangan tertentu dari Laporan Bank Cost"><i class="fas fa-cog"></i></button></div>
                </div>
                <div class="withdrawal-report bank-cost-report table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Nama Akun</th><th class="amount">Debit</th><th class="amount">Kredit</th><th class="amount">Saldo</th></tr></thead><tbody>
                @forelse($bankCostRows as $row)<tr><td><a href="{{ $bb($row) }}" class="detail-link"><strong>{{ $row->nama }}</strong></a><small class="d-block text-muted">{{ $row->kode_perkiraan }}</small></td><td class="amount"><a href="{{ $bb($row) }}" class="detail-link" title="Lihat detail buku besar">{{ $fmt($row->debit) }}</a></td><td class="amount"><a href="{{ $bb($row) }}" class="detail-link" title="Lihat detail buku besar">{{ $fmt($row->kredit) }}</a></td><td class="amount"><a href="{{ $bb($row) }}" class="detail-link" title="Saldo awal + debit - kredit, lihat detail buku besar">{{ $fmt($row->total) }}</a></td></tr>@empty<tr><td colspan="4" class="text-center text-muted">Tidak ada transaksi bank cost.</td></tr>@endforelse
                @if($bankCostRows->isNotEmpty())<tr class="total-row"><td>Saldo</td><td class="amount">{{ $fmt($bankCostDebit) }}</td><td class="amount">{{ $fmt($bankCostCredit) }}</td><td class="amount">{{ $fmt($bankCostTotal) }}</td></tr>@endif
                </tbody></table></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100 bank-project-report"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2"><div><h5 class="mb-0">Laporan Bank Proyek</h5><small class="text-muted">Akun 110101 dan 110114 · saldo s/d akhir periode = buku besar</small></div><div class="d-flex align-items-center gap-2"><strong class="text-primary">{{ $fmt($bankProjectTotal) }}</strong><button type="button" class="btn btn-outline-secondary gear-button" data-bs-toggle="modal" data-bs-target="#kecualiBankProject" title="Kecualikan keterangan tertentu dari Laporan Bank Proyek"><i class="fas fa-cog"></i></button></div></div>
                    <div class="withdrawal-report bank-project-report table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Nama Akun</th><th class="amount">Debit</th><th class="amount">Kredit</th><th class="amount">Saldo</th></tr></thead><tbody>
                    @forelse($bankProjectRows as $row)<tr><td><a href="{{ $bb($row) }}" class="detail-link"><strong>{{ $row->nama }}</strong></a><small class="d-block text-muted">{{ $row->kode_perkiraan }}</small></td><td class="amount"><a href="{{ $bb($row) }}" class="detail-link" title="Lihat detail buku besar">{{ $fmt($row->debit) }}</a></td><td class="amount"><a href="{{ $bb($row) }}" class="detail-link" title="Lihat detail buku besar">{{ $fmt($row->kredit) }}</a></td><td class="amount"><a href="{{ $bb($row) }}" class="detail-link" title="Saldo awal + debit - kredit, lihat detail buku besar">{{ $fmt($row->total) }}</a></td></tr>@empty<tr><td colspan="4" class="text-center text-muted">Tidak ada transaksi bank proyek.</td></tr>@endforelse
                    @if($bankProjectRows->isNotEmpty())<tr class="total-row"><td>Saldo</td><td class="amount">{{ $fmt($bankProjectDebit) }}</td><td class="amount">{{ $fmt($bankProjectCredit) }}</td><td class="amount">{{ $fmt($bankProjectTotal) }}</td></tr>@endif
                    </tbody></table></div>
                </div></div>
            </div>
        </div>
        </div>

        {{-- Ringkasan Telur: format laporan kepala akunting (MASUK / KELUAR / SALDO), satu periode. Angka bergaris bisa diklik ke detail. --}}
        @php
            $n = fn($value) => round((float) $value) == 0 ? '-' : number_format((float) $value, 0);
            $d = fn($jenis, $extra = []) => route('laporan.akhir-bulan.telur-detail', ['jenis' => $jenis, 'tgl1' => $startDate->toDateString(), 'tgl2' => $currentCutoff->toDateString()] + $extra);
            $saldoJalan = $telur['saldo_awal'] + $telur['produksi'];
            $f = fn ($v) => number_format((float) $v, 0, ',', '.');
            $perKg = fn ($v) => $telur['produksi'] > 0 ? number_format($v / $telur['produksi'], 0, ',', '.') : '0';
            $tipAkun = fn ($rows) => $rows->isEmpty() ? 'Tidak ada jurnal' : $rows->map(fn ($r) => e($r->kode_perkiraan . ' ' . $r->nama) . ': Rp ' . $f($r->total))->implode('<br>');
        @endphp
        <style>
            .lap-telur { width: 100%; max-width: 700px; border-collapse: collapse; font-family: Calibri, Arial, sans-serif; font-size: 14px; color: #000; text-transform: uppercase; }
            .lap-telur td { padding: 2px 6px; white-space: normal; border: 1px solid #000; }
            .lap-telur td.num { white-space: nowrap; }
            .lap-telur td:nth-child(5), .lap-telur td[colspan], .lap-telur td:has(+ td[colspan]), .lap-telur td.ket, .lap-telur tr.sp td { border: none; }
            .lap-telur tr.head td, .lap-telur tr.bold td { font-weight: 700; }
            .lap-telur .num { text-align: right; }
            .lap-telur .head td.num { text-align: center; border: 1px solid #000; }
            .lap-telur .garis { border-bottom: 1px solid #000; }
            .lap-telur .sp td { height: 18px; }
            .lap-telur .ket { padding-left: 12px; text-transform: none; }
            .lap-telur a { color: inherit; text-decoration: underline dotted; }
            .lap-telur td.wrap { white-space: normal; }

            .lap-telur a:hover { color: #198754; }
        </style>
        <div class="card border-0 shadow-sm mb-4 ringkasan-telur-card">
            <div class="card-body table-responsive">
             <div class="row g-3 mb-4">
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body table-responsive">
                        <h5 class="mb-0">Ringkasan Telur</h5>
                        <small class="text-muted d-block mb-3">Klik angka bergaris titik untuk melihat detail dan sumber datanya.</small>
                        <table class="lap-telur">
                    <tr class="head"><td>PERIODE : {{ $startDate->translatedFormat('d M') }} - {{ $currentCutoff->translatedFormat('d M Y') }} (KG)</td><td class="num">MASUK</td><td class="num">KELUAR</td><td class="num">SALDO</td><td></td></tr>
                    <tr><td>OPENING BAL (SALDO AWAL)</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Stok awal (kg) = stok fisik opname terakhir + mutasi sesudahnya: ' . $f($telur['saldo_awal']) . ' kg.' }}"><a href="{{ $d('stok_awal') }}">{{ $n($telur['saldo_awal']) }}</a></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo awal (kg): ' . $f($telur['saldo_awal']) . ' kg.' }}">{{ $n($telur['saldo_awal']) }}</td><td></td></tr>
                    <tr><td>PRODUK TELUR AYAM</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Telur masuk dari kandang selama periode: ' . $f($telur['produksi']) . ' kg.' }}"><a href="{{ $d('produksi') }}">{{ $n($telur['produksi']) }}</a></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo = awal ' . $f($telur['saldo_awal']) . ' + produksi ' . $f($telur['produksi']) . ' = ' . $f($saldoJalan) . ' kg.' }}">{{ $n($saldoJalan) }}</td><td></td></tr>
                    <tr class="fw-bold"><td class="garis">PENJUALAN TELUR</td><td class="garis"></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Total kg terjual dari nota faktur: ' . $f($telur['total_jual']) . ' kg.' }}"><a href="{{ $d('jual') }}">{{ $n($telur['total_jual']) }}</a></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo = awal ' . $f($telur['saldo_awal']) . ' + produksi ' . $f($telur['produksi']) . ' - jual ' . $f($telur['total_jual']) . ' = ' . $f($saldoJalan - $telur['total_jual']) . ' kg.' }}">{{ $n($saldoJalan - $telur['total_jual']) }}</td><td></td></tr>
                    <tr><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo = awal ' . $f($telur['saldo_awal']) . ' + produksi ' . $f($telur['produksi']) . ' = ' . $f($saldoJalan) . ' kg.' }}">{{ $n($saldoJalan) }}</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Total kg terjual semua jenis: ' . $f($telur['total_jual']) . ' kg.' }}">{{ $n($telur['total_jual']) }}</td><td></td><td></td></tr>
                    <tr class="sp"><td colspan="5"></td></tr>
                    <tr class="bold d-none"><td>PENJUALAN BULAN INI</td><td colspan="4"></td></tr>
                    @foreach($telur['penjualan'] as $row)
                        <tr class="d-none d-none"><td>JUAL TELUR {{ $row->nm_telur }}</td><td></td><td class="num {{ $loop->last ? 'garis' : '' }}" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Jual telur ' . $row->nm_telur . ': ' . $f($row->kg) . ' kg dari nota faktur (tidak void).' }}"><a href="{{ $d('jual', ['telur' => $row->id_produk_telur]) }}">{{ $n($row->kg) }}</a></td><td></td><td></td></tr>
                    @endforeach
                    <tr class="d-none d-none"><td></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Total kg terjual semua jenis: ' . $f($telur['total_jual']) . ' kg.' }}">{{ $n($telur['total_jual']) }}</td><td></td><td></td></tr>
                    </table>
<table class="lap-telur mt-3">
<tr><td>PENYESUAIAN STOK (OPNAME/KOREKSI)</td><td></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Penyesuaian = closing ' . $f($telur['saldo_akhir']) . ' - (awal ' . $f($telur['saldo_awal']) . ' + produksi ' . $f($telur['produksi']) . ' - jual ' . $f($telur['total_jual']) . ') = ' . $f($telur['penyesuaian']) . ' kg.' }}"><a href="{{ $d('penyesuaian') }}">{{ $n($telur['penyesuaian']) }}</a></td><td></td></tr>
                    <tr class="bold"><td>CLOSING BAL (SALDO AKHIR)</td><td></td><td class="num">-</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Stok akhir menurut stok sistem: ' . $f($telur['saldo_akhir']) . ' kg.' }}"><a href="{{ $d('stok_akhir') }}">{{ $n($telur['saldo_akhir']) }}</a></td><td></td></tr>
                    <tr class="sp d-none"><td colspan="5"></td></tr>
                    @forelse($telur['tunai'] as $row)
                        <tr class="d-none d-none"><td>PENJUALAN TUNAI → {{ $row->nama }}</td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Penjualan tunai telur ke ' . $row->nama . ': Rp ' . $f($row->total) . ' (jurnal Penjualan Telur)' }}"><a href="{{ $d('tunai', ['akun' => $row->id_akun_perkiraan]) }}">{{ $n($row->total) }}</a></td><td></td><td></td></tr>
                    @empty
                        <tr class="d-none d-none"><td>PENJUALAN TUNAI (CASH/BANK)</td><td></td><td class="num">-</td><td></td><td></td></tr>
                    @endforelse
                    <tr class="d-none d-none"><td class="garis">PENJUALAN A/R (PIUTANG) BULAN INI</td><td class="garis"></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Piutang telur = penjualan telur belum dibayar (kredit akun 110301): Rp ' . $f($telur['piutang']) . '.' }}"><a href="{{ $d('piutang') }}">{{ $n($telur['piutang']) }}</a></td><td></td><td></td></tr>
                    <tr class="bold d-none"><td>TOTAL PENJUALAN CASH/BANK/A/R</td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'a = tunai ' . $f($telur['cash']) . ' + bank ' . $f($telur['bank']) . ' + piutang ' . $f($telur['piutang']) . ' = Rp ' . $f($telur['total_penjualan']) }}">{{ $n($telur['total_penjualan']) }}</td><td class="ket">a</td><td></td></tr>
                    <tr class="sp d-none"><td colspan="5"></td></tr>
                    @foreach($telur['penerimaan'] as $row)
                        <tr class="d-none d-none"><td>PENERIMAAN A/R → {{ $row->nama }}</td><td></td><td class="num {{ $loop->last ? 'garis' : '' }}" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Pelunasan piutang telur masuk ke ' . $row->nama . ': Rp ' . $f($row->total) }}"><a href="{{ $d('penerimaan', ['akun' => $row->id_akun_perkiraan]) }}">{{ $n($row->total) }}</a></td><td></td><td></td></tr>
                    @endforeach
                    <tr class="bold d-none"><td>TOTAL PENERIMAAN A/R (PELUNASAN PIUTANG)</td><td></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'b = pelunasan piutang telur masuk semua kas/bank: Rp ' . $f($telur['penerimaan_piutang']) }}"><a href="{{ $d('penerimaan') }}">{{ $n($telur['penerimaan_piutang']) }}</a></td><td class="ket">b</td><td></td></tr>
                    <tr class="bold d-none"><td class="ps-5">TOTAL CASH IN FLOW</td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'c = tunai ' . $f($telur['cash'] + $telur['bank']) . ' + b ' . $f($telur['penerimaan_piutang']) . ' = Rp ' . $f($telur['cash_in_flow']) }}">{{ $n($telur['cash_in_flow']) }}</td><td class="ket">c = tunai + b</td><td></td></tr>
                    <tr class="sp d-none"><td colspan="5"></td></tr>
                    </table>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body table-responsive">
                        <h5 class="mb-0">Harga &amp; HPP Telur</h5>
                        <small class="text-muted d-block mb-3">Angka bergaris titik bisa diklik ke detail. Semua angka punya penjelasan saat disorot.</small>
                        <div class="d-flex justify-content-end mb-2"><a href="{{ route('laporan.akhir-bulan.telur-excel', request()->query()) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel me-1"></i> Export Excel (Ringkasan Telur &amp; HPP)</a></div>
<table class="lap-telur">@php $piutangBerjalan = $telur['piutang_awal']; @endphp
                    <tr class="head bold d-none"><td>REKONSILIASI PIUTANG (SESUAI CARD)</td><td class="num">MASUK</td><td class="num">KELUAR</td><td class="num">SALDO</td><td></td></tr>
                    <tr class="d-none d-none"><td>SALDO PIUTANG AWAL (CARD) s.d. {{ $previousCutoff->translatedFormat('d F Y') }}</td><td></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo piutang card s.d. akhir bulan sebelumnya: Rp ' . $f($telur['piutang_awal']) }}">{{ $n($piutangBerjalan) }}</td><td></td></tr>
                    <tr class="d-none d-none"><td>+ PIUTANG TELUR BULAN INI</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Piutang telur (kredit akun 110301): Rp ' . $f($telur['piutang']) }}"><a href="{{ $d('piutang') }}">{{ $n($telur['piutang']) }}</a></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo = awal ' . $f($telur['piutang_awal']) . ' + piutang telur ' . $f($telur['piutang']) . ' = Rp ' . $f($telur['piutang_awal'] + $telur['piutang']) }}">{{ $n($piutangBerjalan += $telur['piutang']) }}</td><td></td></tr>
                    <tr class="d-none d-none"><td>+ PIUTANG AYAM, UMUM & LAINNYA</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Mutasi card - piutang telur + pelunasan = ' . $f($telur['piutang_akhir'] - $telur['piutang_awal']) . ' - ' . $f($telur['piutang']) . ' + ' . $f($telur['pelunasan_piutang']) . ' = Rp ' . $f($telur['piutang_lain']) }}">{{ $n($telur['piutang_lain']) }}</td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo = Rp ' . $f($telur['piutang_awal'] + $telur['piutang'] + $telur['piutang_lain']) . ' (saldo sebelumnya + piutang ayam, umum & lainnya)' }}">{{ $n($piutangBerjalan += $telur['piutang_lain']) }}</td><td></td></tr>
                    <tr class="d-none d-none"><td class="garis">− PELUNASAN PIUTANG TELUR</td><td class="garis"></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Pelunasan piutang telur (kredit akun 110301): Rp ' . $f($telur['pelunasan_piutang']) }}"><a href="{{ $d('penerimaan') }}">{{ $n($telur['pelunasan_piutang']) }}</a></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo = Rp ' . $f($telur['piutang_akhir']) . ' (saldo sebelumnya - pelunasan)' }}">{{ $n($piutangBerjalan -= $telur['pelunasan_piutang']) }}</td><td></td></tr>
                    <tr class="bold d-none"><td>SALDO PIUTANG AKHIR (CARD) s.d. {{ $currentCutoff->translatedFormat('d F Y') }}</td><td></td><td></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Saldo piutang card s.d. akhir periode: Rp ' . $f($telur['piutang_akhir']) }}">{{ $n($telur['piutang_akhir']) }}</td><td></td></tr>
                    @php $selisihCard = round($piutangBerjalan - $telur['piutang_akhir']); @endphp
                    <tr class="d-none d-none"><td colspan="5" class="small wrap">CEK: {{ $selisihCard == 0 ? 'SALDO HITUNG SAMA DENGAN CARD (cocok)' : 'SELISIH Rp ' . $f($selisihCard) . ' dengan card' }}</td></tr>
                    <tr class="d-none d-none"><td colspan="5" class="small wrap">SUMBER CARD: akun 110301 Piutang Usaha IDR, jumlah debit - kredit jurnal batch aktif s.d. tanggal di atas. Saldo awal = posisi sebelum periode; saldo akhir = posisi akhir periode.</td></tr>
                    <tr class="sp d-none"><td colspan="5"></td></tr>
                    <tr class="head bold"><td>HARGA PERJENIS RATA-RATA JUAL</td><td class="num">KG BERSIH</td><td class="num">RUPIAH</td><td class="num">RP/KG</td><td></td></tr>
                    @foreach($telur['penjualan'] as $row)
                        @if($row->pcs > 0 && $row->n_kg == 0)
                        <tr><td>TELUR {{ $row->nm_telur }} (PER PCS)</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Jumlah pcs terjual: ' . $f($row->pcs) }}">{{ $f($row->pcs) }} pcs</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Rupiah nota per pcs: ' . $f($row->rp_pcs) }}"><a href="{{ $d('jual', ['telur' => $row->id_produk_telur]) }}">{{ $n($row->rp_pcs) }}</a></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Rp/pcs = ' . $f($row->rp_pcs) . ' / ' . $f($row->pcs) . ' pcs' }}">{{ $n($row->pcs > 0 ? $row->rp_pcs / $row->pcs : 0) }}/pcs</td><td></td></tr>
                        @else
                        <tr><td>TELUR {{ $row->nm_telur }}</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Kg terjual ' . $row->nm_telur . ': ' . $f($row->kg) . ' kg.' }}">{{ $n($row->kg) }}</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Rupiah faktur ' . $row->nm_telur . ': Rp ' . $f($row->rp) }}"><a href="{{ $d('jual', ['telur' => $row->id_produk_telur]) }}">{{ $n($row->rp) }}</a></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Rp/kg = rupiah ' . $f($row->rp) . ' / kg ' . $f($row->kg) . ' = Rp ' . $n($row->kg > 0 ? $row->rp / $row->kg : 0) }}">{{ $n($row->kg > 0 ? $row->rp / $row->kg : 0) }}</td><td></td></tr>
                        @endif
                    @endforeach
                    <tr class="fw-bold"><td>RATA-RATA SEMUA TELUR</td><td class="num" style="border-top:1px solid #000" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Total kg terjual: ' . $f($telur['total_jual']) . ' kg.' }}">{{ $n($telur['total_jual']) }}</td><td class="num" style="border-top:1px solid #000" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Total rupiah faktur: Rp ' . $f($telur['rp_jual']) }}"><a href="{{ $d('jual') }}">{{ $n($telur['rp_jual']) }}</a></td><td class="num" style="border-top:1px solid #000" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Rata-rata = total rupiah ' . $f($telur['rp_jual']) . ' / total kg ' . $f($telur['total_jual']) . ' = Rp ' . $n($telur['harga_rata']) . '/kg' }}">{{ $n($telur['harga_rata']) }}</td><td></td></tr>
                    <tr class="sp"><td colspan="5"></td></tr>
                    <tr class="head bold"><td>HPP & MODAL TELUR (PRODUKSI {{ $n($telur['produksi']) }} KG)</td><td class="num">RUPIAH</td><td class="num">RP/KG</td><td></td><td></td></tr>
                    <tr><td>HPP TELUR (PAKAN, OBAT, AYAM, RAK, TALI)</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-html="true" title="{!! $tipAkun($telur['hpp_akun']) !!}"><a href="{{ $d('hpp') }}">{{ $n($telur['hpp']) }}</a></td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'HPP/kg = HPP ' . $f($telur['hpp']) . ' / produksi ' . $f($telur['produksi']) . ' kg = Rp ' . $f($telur['hpp_kg']) }}">{{ $n($telur['hpp_kg']) }}</td><td></td><td></td></tr>
                    <tr><td class="garis">BIAYA OPERASIONAL</td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-html="true" title="{!! $tipAkun($telur['operasional_akun']) !!}"><a href="{{ $d('operasional') }}">{{ $n($telur['operasional']) }}</a></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Operasional/kg = ' . $f($telur['operasional']) . ' / produksi ' . $f($telur['produksi']) . ' kg = Rp ' . $perKg($telur['operasional']) }}">{{ $n($telur['modal_kg'] - $telur['hpp_kg']) }}</td><td></td><td></td></tr>
                    <tr><td class="garis">PENYUSUTAN AKTIVA</td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Penyusutan aktiva (akun 600040): Rp ' . $f($telur['penyusutan']) . '. Nol berarti belum diposting.' }}"><a href="{{ $d('penyusutan') }}">{{ $n($telur['penyusutan']) }}</a></td><td class="num garis" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Penyusutan/kg = ' . $f($telur['penyusutan']) . ' / produksi ' . $f($telur['produksi']) . ' kg = Rp ' . $perKg($telur['penyusutan']) }}">{{ $n($telur['modal_kg_susut'] - $telur['modal_kg']) }}</td><td></td><td></td></tr>
                    <tr class="fw-bold bold"><td>MODAL SESUDAH PENYUSUTAN</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Modal = HPP ' . $f($telur['hpp']) . ' + operasional ' . $f($telur['operasional']) . ' + penyusutan ' . $f($telur['penyusutan']) . ' = Rp ' . $f($telur['biaya'] + $telur['penyusutan']) }}">{{ $n($telur['biaya'] + $telur['penyusutan']) }}</td><td class="num" data-bs-toggle="tooltip" data-bs-placement="top" title="{{ 'Modal/kg = ' . $f($telur['biaya'] + $telur['penyusutan']) . ' / produksi ' . $f($telur['produksi']) . ' kg = Rp ' . $f($telur['modal_kg_susut']) }}">{{ $n($telur['modal_kg_susut']) }}</td><td></td><td></td></tr>
                </table>
                @if($telur['penyusutan'] == 0)
                    <small class="text-warning d-block mt-2">Penyusutan aktiva periode ini belum diposting, jadi modal sesudah penyusutan masih sama.</small>
                @endif
                <small class="text-muted d-block mt-2">Sumber: stok = <code>stok_telur</code> (gudang Martadah + Alpa, kg); penjualan kg & rupiah = <code>invoice_telur</code>; uang, HPP, biaya, penyusutan = <code>jurnal_perkiraan</code> batch aktif. Penjualan tunai = transaksi Penjualan Telur yang langsung masuk kas/bank; uang pelunasan piutang ada di Penerimaan A/R. Penerimaan A/R per akun + penjualan tunai per akun = debit akun kas/bank itu dari transaksi telur (bisa dicocokkan dengan Laporan Uang Penjualan; selisihnya transaksi bukan telur seperti penjualan umum/jurnal manual). HPP & modal per kg dibagi kg produksi; harga rata-rata jual = rupiah faktur ÷ kg terjual.</small>
                    </div>
                </div>
            </div>
        </div>

        an</code> pada batch jurnal berstatus aktif.
        </p>

        {{-- Modal Kecualikan: keterangan jurnal yang cocok tidak dihitung di Laporan Bank Cost / Bank Proyek --}}
        @foreach([['kecualiBankCost', 'kecuali_bank_cost', 'Laporan Bank Cost', $kecualiBankCostText], ['kecualiBankProject', 'kecuali_bank_project', 'Laporan Bank Proyek', $kecualiBankProjectText]] as [$modalId, $field, $judul, $teks])
        <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="post" action="{{ route('laporan.akhir-bulan.kecuali-save') }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Kecualikan dari {{ $judul }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label">Kata di keterangan jurnal (satu per baris)</label>
                            <textarea name="{{ $field }}" class="form-control" rows="4">{{ $teks }}</textarea>
                            <small class="text-muted">Jurnal yang keterangannya mengandung kata ini tidak dihitung di tabel dan total. Kosongkan untuk menghitung semua lagi.</small>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endforeach

        {{-- Modal Setting: Filter Penarikan Uang --}}
        <div class="modal fade" id="filterTipeTransaksi" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="get" id="formPenarikan">
                        <input type="hidden" name="tgl1" value="{{ $startDate->toDateString() }}">
                        <input type="hidden" name="tgl2" value="{{ $currentCutoff->toDateString() }}">

                        {{-- Preserve Penjualan Filter --}}
                        @foreach($selectedPenjualanTypes as $type)
                            <input type="hidden" name="tipe_penjualan[]" value="{{ $type }}">
                        @endforeach
                        @foreach($selectedPenjualanAccountIds as $accountId)
                            <input type="hidden" name="akun_penjualan[]" value="{{ $accountId }}">
                        @endforeach
                        @if($allPenjualanTypes)
                            <input type="hidden" name="semua_tipe_penjualan" value="1">
                        @endif

                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Filter Laporan Penarikan Uang</h5>
                                <small class="text-muted">Pilih tipe transaksi dan akun kas / bank</small>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <h6 class="text-primary mb-2">Tipe Transaksi</h6>
                            @foreach($transactionTypeOptions as $key => $option)
                                <label class="transaction-check d-flex align-items-center gap-3">
                                    <input class="form-check-input mt-0" type="checkbox" name="tipe[]" value="{{ $key }}" @checked(in_array($key, $selectedTransactionTypes, true))>
                                    <span>{{ $option['label'] }}</span>
                                </label>
                            @endforeach

                            <div class="border-top mt-3 pt-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="text-primary mb-0">Akun Kas / Bank (multi-pilih)</h6>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-link p-0 text-decoration-none small btn-check-all" data-target="#accountListPenarikan">Pilih Semua</button>
                                        <span class="text-muted">·</span>
                                        <button type="button" class="btn btn-link p-0 text-decoration-none small text-danger btn-uncheck-all" data-target="#accountListPenarikan">Kosongkan</button>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <input type="text" class="form-control form-control-sm search-account" data-target="#accountListPenarikan" placeholder="Cari kode atau nama akun...">
                                </div>
                                <div class="account-list" id="accountListPenarikan">
                                    @foreach($availableAccounts as $account)
                                        <label class="transaction-check d-flex align-items-center gap-3 account-item">
                                            <input class="form-check-input mt-0" type="checkbox" name="akun[]" value="{{ $account->id_akun_perkiraan }}" @checked(in_array((int)$account->id_akun_perkiraan, $selectedAccountIds, true))>
                                            <span class="account-label">{{ $account->kode_perkiraan }} - {{ $account->nama }}</span>
                                        </label>
                                    @endforeach
                                    <div class="no-accounts text-center text-muted py-3 d-none"><small>Akun tidak ditemukan</small></div>
                                </div>
                            </div>
                            <small class="text-muted d-block mt-3">Centang akun-akun kas/bank yang ingin ditampilkan pada tabel Penarikan Uang.</small>
                            <div class="border-top mt-3 pt-3">
                                <h6 class="text-primary mb-2">Kata yang dikecualikan (Penarikan Uang)</h6>
                                <textarea id="kecualiPenarikan" class="form-control" rows="3">{{ $kecualiPenarikanText }}</textarea>
                                <small class="text-muted d-block mt-2">Tulis kata biasa per baris, mis. <code>kas besar</code> — tanpa tanda persen. Berlaku untuk tabel + halaman detail.</small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <a href="{{ route('laporan.akhir-bulan', [
                                'tgl1' => $startDate->toDateString(),
                                'tgl2' => $currentCutoff->toDateString(),
                                'semua_tipe' => 1,
                                'akun' => $selectedAccountIds,
                                'tipe_penjualan' => $selectedPenjualanTypes,
                                'akun_penjualan' => $selectedPenjualanAccountIds,
                                'semua_tipe_penjualan' => $allPenjualanTypes ? 1 : null,
                            ]) }}" class="btn btn-light">Tampilkan Semua Tipe</a>
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button class="btn btn-primary"><i class="fas fa-filter me-1"></i> Terapkan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal Setting: Kode Akun Penarikan Uang --}}
        <div class="modal fade" id="settingKodeAkun" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="post" action="{{ route('laporan.akhir-bulan.kode-akun-save') }}">
                        @csrf
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Setting Kode Akun Penarikan Uang</h5>
                                <small class="text-muted">Hanya pakai kode akun, tanpa kata pengecualian</small>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="aktif" value="0">
                            <label class="transaction-check d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="checkbox" name="aktif" value="1" @checked($kodeAkun['aktif'])>
                                <span class="fw-semibold">Pakai mode Kode Akun</span>
                            </label>
                            <small class="text-muted d-block">Saat aktif, gear lama (tipe transaksi & kata) dinonaktifkan.</small>

                            @foreach([
                                ['name' => 'kasbank', 'id' => 'accountListKasBank', 'title' => '1. Akun kas / bank yang dihitung', 'checked' => $kodeAkun['kasbank'], 'hint' => 'Uang yang masuk ke akun ini dihitung sebagai penarikan.'],
                                ['name' => 'bukan_pendapatan', 'id' => 'accountListBukanPendapatan', 'title' => '2. Akun bukan pendapatan', 'checked' => $kodeAkun['akun'], 'hint' => 'Mis. Kas Besar, hutang/pinjaman. Jurnal yang isinya hanya akun 1 & 2 (setor kas ke bank, tarik ke Kas Besar, pinjaman) tidak dihitung.'],
                            ] as $list)
                                <div class="border-top mt-3 pt-3">
                                    <h6 class="text-primary mb-1">{{ $list['title'] }}</h6>
                                    <small class="text-muted d-block mb-2">{{ $list['hint'] }}</small>
                                    <div class="mb-2">
                                        <input type="text" class="form-control form-control-sm search-account" data-target="#{{ $list['id'] }}" placeholder="Cari kode atau nama akun...">
                                    </div>
                                    <div class="account-list" id="{{ $list['id'] }}">
                                        @foreach($availableAccounts as $account)
                                            <label class="transaction-check d-flex align-items-center gap-3 account-item">
                                                <input class="form-check-input mt-0" type="checkbox" name="{{ $list['name'] }}[]" value="{{ $account->id_akun_perkiraan }}" @checked(in_array((int) $account->id_akun_perkiraan, $list['checked'], true))>
                                                <span class="account-label">{{ $account->kode_perkiraan }} - {{ $account->nama }}</span>
                                            </label>
                                        @endforeach
                                        <div class="no-accounts text-center text-muted py-3 d-none"><small>Akun tidak ditemukan</small></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button class="btn btn-primary"><i class="fas fa-save me-1"></i> Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal Setting: Kode Akun Uang Penjualan --}}
        <div class="modal fade" id="settingKodeAkunPenjualan" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="post" action="{{ route('laporan.akhir-bulan.kode-akun-save') }}">
                        @csrf
                        <input type="hidden" name="bagian" value="penjualan">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Setting Kode Akun Uang Penjualan</h5>
                                <small class="text-muted">Hanya pakai kode akun, tanpa kata pengecualian</small>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="aktif" value="0">
                            <label class="transaction-check d-flex align-items-center gap-3">
                                <input class="form-check-input mt-0" type="checkbox" name="aktif" value="1" @checked($kodeAkunPenjualan['aktif'])>
                                <span class="fw-semibold">Pakai mode Kode Akun</span>
                            </label>
                            <small class="text-muted d-block">Saat aktif, gear lama (tipe transaksi & kata) dinonaktifkan. Transfer antar kas/bank, tarik ke Kas Besar &amp; pinjaman mengikuti daftar akun di gear Kode Akun Penarikan.</small>
                            <div class="border-top mt-3 pt-3">
                                <h6 class="text-success mb-2">Akun yang ditampilkan</h6>
                                <div class="mb-2">
                                    <input type="text" class="form-control form-control-sm search-account" data-target="#accountListKodeAkunPenjualan" placeholder="Cari kode atau nama akun...">
                                </div>
                                <div class="account-list" id="accountListKodeAkunPenjualan">
                                    @foreach($availableAccounts as $account)
                                        <label class="transaction-check d-flex align-items-center gap-3 account-item">
                                            <input class="form-check-input mt-0" type="checkbox" name="akun[]" value="{{ $account->id_akun_perkiraan }}" @checked(in_array((int) $account->id_akun_perkiraan, $kodeAkunPenjualan['akun'], true))>
                                            <span class="account-label">{{ $account->kode_perkiraan }} - {{ $account->nama }}</span>
                                        </label>
                                    @endforeach
                                    <div class="no-accounts text-center text-muted py-3 d-none"><small>Akun tidak ditemukan</small></div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button class="btn btn-success"><i class="fas fa-save me-1"></i> Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal Setting: Filter Uang Penjualan --}}
        <div class="modal fade" id="filterTipePenjualan" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="get" id="formPenjualan">
                        <input type="hidden" name="tgl1" value="{{ $startDate->toDateString() }}">
                        <input type="hidden" name="tgl2" value="{{ $currentCutoff->toDateString() }}">

                        {{-- Preserve Penarikan Filter --}}
                        @foreach($selectedTransactionTypes as $type)
                            <input type="hidden" name="tipe[]" value="{{ $type }}">
                        @endforeach
                        @foreach($selectedAccountIds as $accountId)
                            <input type="hidden" name="akun[]" value="{{ $accountId }}">
                        @endforeach
                        @if($allTransactionTypes)
                            <input type="hidden" name="semua_tipe" value="1">
                        @endif

                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title">Filter Laporan Uang Penjualan</h5>
                                <small class="text-muted">Pilih tipe transaksi dan akun kas / bank / penjualan</small>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <h6 class="text-success mb-2">Tipe Transaksi</h6>
                            @foreach($transactionTypeOptions as $key => $option)
                                <label class="transaction-check d-flex align-items-center gap-3">
                                    <input class="form-check-input mt-0" type="checkbox" name="tipe_penjualan[]" value="{{ $key }}" @checked(in_array($key, $selectedPenjualanTypes, true))>
                                    <span>{{ $option['label'] }}</span>
                                </label>
                            @endforeach

                            <div class="border-top mt-3 pt-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="text-success mb-0">Akun Kas / Bank (multi-pilih)</h6>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-link p-0 text-decoration-none small text-success btn-check-all" data-target="#accountListPenjualan">Pilih Semua</button>
                                        <span class="text-muted">·</span>
                                        <button type="button" class="btn btn-link p-0 text-decoration-none small text-danger btn-uncheck-all" data-target="#accountListPenjualan">Kosongkan</button>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <input type="text" class="form-control form-control-sm search-account" data-target="#accountListPenjualan" placeholder="Cari kode atau nama akun...">
                                </div>
                                <div class="account-list" id="accountListPenjualan">
                                    @foreach($availableAccounts as $account)
                                        <label class="transaction-check d-flex align-items-center gap-3 account-item">
                                            <input class="form-check-input mt-0" type="checkbox" name="akun_penjualan[]" value="{{ $account->id_akun_perkiraan }}" @checked(in_array((int)$account->id_akun_perkiraan, $selectedPenjualanAccountIds, true))>
                                            <span class="account-label">{{ $account->kode_perkiraan }} - {{ $account->nama }}</span>
                                        </label>
                                    @endforeach
                                    <div class="no-accounts text-center text-muted py-3 d-none"><small>Akun tidak ditemukan</small></div>
                                </div>
                            </div>
                            <small class="text-muted d-block mt-3">Centang akun-akun kas/bank yang ingin ditampilkan pada tabel Uang Penjualan.</small>
                            <div class="border-top mt-3 pt-3">
                                <h6 class="text-success mb-2">Kata yang dikecualikan (Uang Penjualan)</h6>
                                <textarea id="kecualiPenjualan" class="form-control" rows="3">{{ $kecualiPenjualanText }}</textarea>
                                <small class="text-muted d-block mt-2">Tulis kata biasa per baris, mis. <code>tagihan</code> — tanpa tanda persen. Berlaku untuk tabel + halaman detail.</small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <a href="{{ route('laporan.akhir-bulan', [
                                'tgl1' => $startDate->toDateString(),
                                'tgl2' => $currentCutoff->toDateString(),
                                'tipe' => $selectedTransactionTypes,
                                'akun' => $selectedAccountIds,
                                'semua_tipe' => $allTransactionTypes ? 1 : null,
                                'semua_tipe_penjualan' => 1,
                                'akun_penjualan' => $selectedPenjualanAccountIds,
                            ]) }}" class="btn btn-light">Tampilkan Semua Tipe</a>
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                            <button class="btn btn-success"><i class="fas fa-filter me-1"></i> Terapkan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </x-slot>

    @section('scripts')
        <script>
            $(function() {
                $('.search-account').on('input', function() {
                    var q = $(this).val().toLowerCase().trim();
                    var target = $(this).data('target');
                    var visibleCount = 0;

                    $(target + ' .account-item').each(function() {
                        var text = $(this).find('.account-label').text().toLowerCase();
                        if (text.indexOf(q) > -1) {
                            $(this).removeClass('d-none').addClass('d-flex');
                            visibleCount++;
                        } else {
                            $(this).addClass('d-none').removeClass('d-flex');
                        }
                    });

                    if (visibleCount === 0) {
                        $(target + ' .no-accounts').removeClass('d-none');
                    } else {
                        $(target + ' .no-accounts').addClass('d-none');
                    }
                });

                $('.btn-check-all').on('click', function() {
                    var target = $(this).data('target');
                    $(target + ' .account-item:not(.d-none) input[type="checkbox"]').prop('checked', true);
                });

                $('.btn-uncheck-all').on('click', function() {
                    var target = $(this).data('target');
                    $(target + ' .account-item:not(.d-none) input[type="checkbox"]').prop('checked', false);
                });

                $('.modal').on('hidden.bs.modal', function() {
                    $(this).find('.search-account').val('').trigger('input');
                });

                // Satu tombol Terapkan: simpan kata yang dikecualikan dulu, baru terapkan filter.
                $('#formPenarikan, #formPenjualan').on('submit', function(e) {
                    var form = this;
                    if (form.dataset.saving === '1') return;
                    e.preventDefault();
                    form.dataset.saving = '1';
                    var token = document.querySelector('meta[name="csrf-token"]');
                    fetch("{{ route('laporan.akhir-bulan.kecuali-save') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token ? token.content : '',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            kecuali_penarikan: $('#kecualiPenarikan').val() || '',
                            kecuali_penjualan: $('#kecualiPenjualan').val() || ''
                        })
                    }).then(function(res) {
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        form.submit();
                    }).catch(function() {
                        alert('Kata yang dikecualikan gagal disimpan. Filter tetap diterapkan tanpa menyimpan kata.');
                        form.submit();
                    }).finally(function() {
                        form.dataset.saving = '';
                    });
                });
            });
        </script>
    @endsection
</x-theme.app>
