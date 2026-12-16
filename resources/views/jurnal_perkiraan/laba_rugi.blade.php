<x-theme.app title="{{ $title }}" table="Y" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div><h5 class="mb-0">CV AGRI LARAS</h5><small>{{ $title }}</small></div>
            <div class="d-flex gap-2 report-actions">
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#parameterLaporan"><i class="fas fa-calendar-alt me-1"></i> Parameter Laporan</button>
                @if ($result)
                    <a href="{{ route('jurnal-perkiraan.laba-rugi.export', ['bulan_dari'=>$start->month, 'tahun_dari'=>$start->year, 'bulan_sampai'=>$end->month, 'tahun_sampai'=>$end->year]) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                @endif
                <a href="{{ route('jurnal-perkiraan.index') }}" class="btn btn-light btn-sm">Riwayat Import</a>
            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @if ($result)
            <style>.laporan-accurate .budget-column{background:#fff9e8}.laporan-accurate .variance-good{color:#16834b;font-weight:700}.laporan-accurate .variance-bad{color:#d33a42;font-weight:700}</style>
            @php
                $periods = $result['periods'];
                $formatNumber = function ($value) {
                    $number = (float) $value;
                    $formatted = rtrim(rtrim(number_format(abs($number), 2, ',', '.'), '0'), ',');
                    return ($number < 0 ? '-' : '') . ($formatted === '' ? '0' : $formatted);
                };
                $totalPeriods = fn ($values) => array_reduce($values, fn ($carry, $value) => bcadd($carry, $value, 12), '0.000000000000');
            @endphp
            <div class="text-center mb-4">
                <h5 class="mb-1">Laba/Rugi (Multi Periode)</h5>
                <div>Dari Periode {{ $months[$start->month] }} {{ $start->year }} s/d {{ $months[$end->month] }} {{ $end->year }}</div>
            </div>
            <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-2">
                <div style="width:min(100%, 420px)">
                    <label for="cariAkunLabaRugi" class="form-label mb-1">Cari Nama Akun</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input id="cariAkunLabaRugi" type="search" class="form-control" placeholder="Ketik nama akun..." autocomplete="off">
                    </div>
                </div>
                <small id="hasilCariAkun" class="text-muted"></small>
            </div>
            <div class="btn-group mb-3 laporan-view-tabs" role="tablist" aria-label="Tampilan laporan laba rugi">
                <button type="button" class="btn btn-primary btn-sm active" data-laporan-view="standar" role="tab" aria-selected="true">
                    <i class="fas fa-list me-1"></i> Standar
                </button>
                <button type="button" class="btn btn-outline-primary btn-sm" data-laporan-view="multi" role="tab" aria-selected="false">
                    <i class="fas fa-table me-1"></i> Multi Periode
                </button>
            </div>
            <div class="table-responsive laporan-scroll">
                <table class="table table-sm laporan-accurate laporan-view-standar align-middle">
                    <thead><tr><th style="min-width:360px">Deskripsi</th>@foreach ($periods as $period)<th class="text-end period-column" style="min-width:145px">{{ $months[$period->month] }} {{ $period->year }} (IDR)</th>@endforeach<th class="text-end period-total-column" style="min-width:155px">Total Aktual</th></tr></thead>
                    <tbody>
                        <tr class="section-row"><td colspan="{{ $periods->count() + 2 }}">PENDAPATAN</td></tr>
                        @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['revenueRows']])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Pendapatan', 'values' => $result['revenue'], 'budget'=>$result['revenueBudget'], 'isIncome'=>true])

                        <tr class="section-row"><td colspan="{{ $periods->count() + 2 }}">BIAYA POKOK PENJUALAN</td></tr>
                        @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['cogsRows']])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Biaya Pokok Penjualan', 'values' => $result['cogs'], 'budget'=>$result['cogsBudget'], 'isIncome'=>false])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'LABA KOTOR', 'values' => $result['gross'], 'budget'=>$result['grossBudget'], 'isIncome'=>true, 'highlight' => true])

                        <tr class="section-row"><td colspan="{{ $periods->count() + 2 }}">BIAYA OPERASIONAL</td></tr>
                        @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['operatingRows']])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Biaya Operasional', 'values' => $result['operating'], 'budget'=>$result['operatingBudget'], 'isIncome'=>false])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'PENDAPATAN OPERASIONAL', 'values' => $result['operatingIncome'], 'budget'=>$result['operatingIncomeBudget'], 'isIncome'=>true, 'highlight' => true])

                        <tr class="section-row"><td colspan="{{ $periods->count() + 2 }}">PENDAPATAN DAN BIAYA NON OPERASIONAL</td></tr>
                        <tr class="subsection-row"><td colspan="{{ $periods->count() + 2 }}">Pendapatan Non Operasional</td></tr>
                        @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['otherIncomeRows']])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Pendapatan Non Operasional', 'values' => $result['otherIncome'], 'budget'=>$result['otherIncomeBudget'], 'isIncome'=>true])
                        <tr class="subsection-row"><td colspan="{{ $periods->count() + 2 }}">Biaya Non Operasional</td></tr>
                        @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['otherExpenseRows']])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Biaya Non Operasional', 'values' => $result['otherExpense'], 'budget'=>$result['otherExpenseBudget'], 'isIncome'=>false])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Pendapatan dan Biaya Non Operasional', 'values' => $result['otherNet'], 'budget'=>$result['otherNetBudget'], 'isIncome'=>true])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'LABA/RUGI SEBELUM PENYUSUTAN', 'values' => $result['beforeDepreciation'], 'budget'=>$result['beforeDepreciationBudget'], 'isIncome'=>true, 'highlight' => true])

                        <tr class="section-row"><td colspan="{{ $periods->count() + 2 }}">BIAYA PENYUSUTAN</td></tr>
                        @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['depreciationRows'], 'depreciation' => true])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Biaya Penyusutan', 'values' => $result['depreciationTotal'], 'budget'=>$result['depreciationBudget'], 'isIncome'=>false])
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'LABA/RUGI BERSIH (Sebelum Pajak)', 'values' => $result['beforeTax'], 'budget'=>$result['beforeTaxBudget'], 'isIncome'=>true, 'highlight' => true])

                        @if ($result['taxRows']->isNotEmpty())
                            <tr class="section-row"><td colspan="{{ $periods->count() + 2 }}">PAJAK PENGHASILAN</td></tr>
                            @include('jurnal_perkiraan.partials.laba_rugi_rows', ['rows' => $result['taxRows']])
                            @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'Jumlah Pajak Penghasilan', 'values' => $result['taxTotal'], 'budget'=>$result['taxBudget'], 'isIncome'=>false])
                        @endif
                        @include('jurnal_perkiraan.partials.laba_rugi_total', ['label' => 'LABA/RUGI BERSIH (Setelah Pajak)', 'values' => $result['afterTax'], 'budget'=>$result['afterTaxBudget'], 'isIncome'=>true, 'highlight' => true])
                    </tbody>
                </table>
            </div>
            @php
                $fmtPct = fn ($value) => $value === null ? '-' : number_format((float) $value, 2, ',', '.') . '%';
                // Payback = 100 / ROI (%) dalam tahun, ditampilkan "X tahun Y bulan" seperti sheet Contoh.
                $fmtTahun = fn ($value) => $value === null ? '-' : intdiv((int) round($value * 12), 12) . ' tahun ' . ((int) round($value * 12) % 12) . ' bulan';
                $cols = $periods->count() + 1;
                $key = fn ($period) => $period->format('Y-m');
                $roiHpp = $result['roi'][0]['periods'];
                $roiOpr = $result['roi'][1]['periods'];
                $roiNop = $result['roi'][2]['periods'];
            @endphp
            <hr class="my-4">
            <button class="btn btn-outline-primary btn-sm mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#roiSection" aria-expanded="false" aria-controls="roiSection">
                <i class="fas fa-chevron-down me-1"></i> ROI (Return on Investment)
            </button>
            <div class="collapse" id="roiSection">
            <div class="table-responsive">
                <table class="table table-sm roi-table align-middle">
                    <thead><tr><th style="min-width:380px">Deskripsi</th>@foreach ($periods as $period)<th class="text-end" style="min-width:145px">{{ $months[$period->month] }} {{ $period->year }} (IDR)</th>@endforeach</tr></thead>
                    <tbody>
                        {{-- LABA SETELAH HPP --}}
                        <tr class="section-row"><td colspan="{{ $cols }}">LABA SETELAH HPP</td></tr>
                        <tr class="roi-toggle" data-target="g-rev"><td><i class="fas fa-chevron-right me-1"></i> Pendapatan</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['revenue'][$key($period)]) }}</td>@endforeach</tr>
                        @foreach ($result['revenueRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-rev"><td style="padding-left: {{ 24 + $row['depth'] * 16 }}px"><a href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $periods->first()->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $period->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr class="roi-toggle" data-target="g-hpp"><td><i class="fas fa-chevron-right me-1"></i> HPP</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['cogs'][$key($period)]) }}</td>@endforeach</tr>
                        @foreach ($result['cogsRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-hpp"><td style="padding-left: {{ 24 + $row['depth'] * 16 }}px"><a href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $periods->first()->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $period->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr class="report-total"><td><b>Total Laba Kotor</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $formatNumber($result['gross'][$key($period)]) }}</b></td>@endforeach</tr>
                        <tr><td>Akumulasi</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($roiHpp[$key($period)]['akumulasi']) }}</td>@endforeach</tr>
                        <tr><td><b>ROI Akumulasi</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $fmtPct($roiHpp[$key($period)]['roiAkumulasi']) }}</b></td>@endforeach</tr>
                        <tr><td>Dalam (Tahun)</td>@foreach ($periods as $period)<td class="text-end">{{ $fmtTahun($roiHpp[$key($period)]['payback']) }}</td>@endforeach</tr>

                        {{-- LABA SETELAH OPERASIONAL --}}
                        <tr class="section-row"><td colspan="{{ $cols }}">LABA SETELAH OPERASIONAL</td></tr>
                        <tr class="roi-toggle" data-target="g-opr"><td><i class="fas fa-chevron-right me-1"></i> Operasional Exp</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['operating'][$key($period)]) }}</td>@endforeach</tr>
                        @foreach ($result['operatingRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-opr"><td style="padding-left: {{ 24 + $row['depth'] * 16 }}px"><a href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $periods->first()->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $period->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr class="report-total"><td><b>Laba Setelah Oprs</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $formatNumber($result['operatingIncome'][$key($period)]) }}</b></td>@endforeach</tr>
                        <tr><td>Akumulasi</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($roiOpr[$key($period)]['akumulasi']) }}</td>@endforeach</tr>
                        <tr><td><b>ROI Akumulasi</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $fmtPct($roiOpr[$key($period)]['roiAkumulasi']) }}</b></td>@endforeach</tr>
                        <tr><td>Dalam (Tahun)</td>@foreach ($periods as $period)<td class="text-end">{{ $fmtTahun($roiOpr[$key($period)]['payback']) }}</td>@endforeach</tr>

                        {{-- LABA SETELAH NOP --}}
                        <tr class="section-row"><td colspan="{{ $cols }}">LABA SETELAH NOP (Nett Opr Profit)</td></tr>
                        <tr class="roi-toggle" data-target="g-dep"><td><i class="fas fa-chevron-right me-1"></i> Depresiasi</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['depreciationTotal'][$key($period)]) }}</td>@endforeach</tr>
                        @foreach ($result['depreciationRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-dep"><td style="padding-left: {{ 24 + $row['depth'] * 16 }}px"><a href="{{ route('jurnal-perkiraan.detail-penyusutan-aktiva', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $periods->first()->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-penyusutan-aktiva', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $period->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr class="roi-toggle" data-target="g-pajak"><td><i class="fas fa-chevron-right me-1"></i> Pajak</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['taxTotal'][$key($period)]) }}</td>@endforeach</tr>
                        @foreach ($result['taxRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-pajak"><td style="padding-left: {{ 24 + $row['depth'] * 16 }}px"><a href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $periods->first()->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => $period->copy()->startOfMonth()->toDateString(), 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr class="report-total"><td><b>Total Laba Bersih</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $formatNumber($result['afterTax'][$key($period)]) }}</b></td>@endforeach</tr>
                        <tr><td>Akumulasi</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($roiNop[$key($period)]['akumulasi']) }}</td>@endforeach</tr>
                        <tr><td><b>ROI Akumulasi</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $fmtPct($roiNop[$key($period)]['roiAkumulasi']) }}</b></td>@endforeach</tr>
                        <tr><td>Dalam (Tahun)</td>@foreach ($periods as $period)<td class="text-end">{{ $fmtTahun($roiNop[$key($period)]['payback']) }}</td>@endforeach</tr>

                        {{-- INVESTASI --}}
                        <tr class="section-row"><td colspan="{{ $cols }}">INVESTASI</td></tr>
                        <tr class="roi-toggle" data-target="g-hutang"><td><i class="fas fa-chevron-right me-1"></i> Hutang JK Panjang</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['investasi'][$key($period)]['hutangJangkaPanjang']) }}</td>@endforeach</tr>
                        @foreach ($result['hutangRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-hutang"><td style="padding-left: 40px"><a href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => '2000-01-01', 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => '2000-01-01', 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr><td>Hutang P.Saham (belum ada akun)</td>@foreach ($periods as $period)<td class="text-end">0</td>@endforeach</tr>
                        <tr class="roi-toggle" data-target="g-modal"><td><i class="fas fa-chevron-right me-1"></i> Modal</td>@foreach ($periods as $period)<td class="text-end">{{ $formatNumber($result['investasi'][$key($period)]['modal']) }}</td>@endforeach</tr>
                        @foreach ($result['modalRows'] as $row)
                            <tr class="roi-detail d-none" data-group="g-modal"><td style="padding-left: 40px"><a href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => '2000-01-01', 'tanggal_akhir' => $periods->last()->copy()->endOfMonth()->toDateString()]) }}" class="text-dark">{{ $row['kode'] }} {{ $row['nama'] }}</a></td>@foreach ($periods as $period)<td class="text-end"><a class="report-amount-link" href="{{ route('jurnal-perkiraan.detail-akun', ['akun_perkiraan' => $row['id'], 'tanggal_awal' => '2000-01-01', 'tanggal_akhir' => $period->copy()->endOfMonth()->toDateString()]) }}">{{ $formatNumber($row['values'][$key($period)]) }}</a></td>@endforeach</tr>
                        @endforeach
                        <tr class="report-total"><td><b>Total Investasi</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $formatNumber($result['investasi'][$key($period)]['total']) }}</b></td>@endforeach</tr>

                        {{-- RINGKASAN --}}
                        <tr class="section-row"><td colspan="{{ $cols }}">ROI</td></tr>
                        <tr><td><b>ROI (%) bulan ini</b></td>@foreach ($periods as $period)<td class="text-end"><b>{{ $fmtPct($roiHpp[$key($period)]['roi']) }}</b></td>@endforeach</tr>
                        <tr><td>Dalam (Tahun)</td>@foreach ($periods as $period)<td class="text-end">{{ $fmtTahun($roiHpp[$key($period)]['roi'] !== null && (float) $roiHpp[$key($period)]['roi'] > 0 ? 100 / (float) $roiHpp[$key($period)]['roi'] : null) }}</td>@endforeach</tr>
                    </tbody>
                </table>
            </div>
            <p class="text-muted small mt-2">Klik baris Pendapatan, HPP, Depresiasi, Modal, dst untuk melihat rincian akun. Klik angka akun untuk melihat detail jurnal. Total Investasi = Modal (akun 300001 + 300004) + Hutang JK Panjang (akun 2201) s/d akhir bulan. Hutang P.Saham belum punya akun, jadi 0. ROI (%) = laba kotor bulan itu / Total Investasi bulan itu. ROI Akumulasi = laba kumulatif / Total Investasi bulan itu.</p>
            </div>
            <p class="text-muted">Nilai hanya berasal dari batch import berstatus aktif.</p>
        @else
            <div class="text-center text-muted py-5"><i class="fas fa-calendar-alt fa-3x mb-3"></i><p>Pilih parameter periode untuk menampilkan laporan.</p></div>
        @endif

        <div class="modal fade" id="parameterLaporan" tabindex="-1">
            <div class="modal-dialog modal-lg"><div class="modal-content">
                <div class="modal-header bg-primary text-white"><h5 class="modal-title text-white">Parameter Laporan</h5><button class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <form method="get"><div class="modal-body">
                    <ul class="nav nav-tabs mb-4"><li class="nav-item"><span class="nav-link active text-danger">Umum</span></li><li class="nav-item"><span class="nav-link disabled">Kolom</span></li></ul>
                    <h5 class="border-bottom pb-2 mb-4">Tanggal</h5>
                    <div class="row align-items-center mb-3"><label class="col-md-3 col-form-label">Dari Periode</label><div class="col-md-5"><select name="bulan_dari" class="form-select">@foreach ($months as $number => $name)<option value="{{ $number }}" @selected((int) request('bulan_dari', now()->month) === $number)>{{ $name }}</option>@endforeach</select></div><div class="col-md-4"><select name="tahun_dari" class="form-select">@foreach ($years as $year)<option value="{{ $year }}" @selected((int) request('tahun_dari', now()->year) === $year)>{{ $year }}</option>@endforeach</select></div></div>
                    <div class="row align-items-center end-period-fields"><label class="col-md-3 col-form-label">s/d Periode</label><div class="col-md-5"><select name="bulan_sampai" class="form-select">@foreach ($months as $number => $name)<option value="{{ $number }}" @selected((int) request('bulan_sampai', now()->month) === $number)>{{ $name }}</option>@endforeach</select></div><div class="col-md-4"><select name="tahun_sampai" class="form-select">@foreach ($years as $year)<option value="{{ $year }}" @selected((int) request('tahun_sampai', now()->year) === $year)>{{ $year }}</option>@endforeach</select></div></div>
                    <div class="mobile-period-note alert alert-info mt-3 mb-0"><i class="fas fa-mobile-alt me-1"></i> Pada handphone laporan ditampilkan untuk satu bulan.</div>
                </div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Tampilkan Laporan</button></div></form>
            </div></div>
        </div>
    </x-slot>

    @section('scripts')
        <style>
            .laporan-scroll {
                height: calc(100vh - 140px);
                min-height: 620px;
                overflow: auto;
                position: relative;
            }
            .laporan-accurate thead th {
                position: sticky;
                top: 0;
                z-index: 10;
                background: #435ebe !important;
                color: #fff !important;
                box-shadow: 0 2px 0 rgba(0, 0, 0, .2);
                white-space: nowrap;
            }
            .laporan-accurate thead th:first-child {
                left: 0;
                z-index: 20;
                box-shadow: 2px 2px 3px rgba(0, 0, 0, .25);
            }
            .laporan-accurate .account-row > td:first-child,
            .laporan-accurate .subsection-row > td:first-child,
            .laporan-accurate .report-total > td:first-child,
            .laporan-accurate .report-highlight > td:first-child {
                position: sticky;
                left: 0;
                z-index: 5;
                background-color: var(--bs-card-bg, var(--bs-body-bg, #fff));
                box-shadow: 2px 0 3px rgba(0, 0, 0, .16);
            }
            .laporan-accurate tbody a,
            .laporan-accurate tbody a:visited {
                color: #344767 !important;
                text-decoration: none;
            }
            .laporan-accurate tbody a:hover {
                color: #0d6efd !important;
                text-decoration: underline;
            }
            .laporan-accurate .report-amount-link {
                display:block;
                font-variant-numeric:tabular-nums;
            }
            .laporan-accurate .section-row td { background:#eef2f7; font-weight:700; border-top:2px solid #9aa4b2; }
            .laporan-accurate .subsection-row td { font-weight:700; padding-left:24px; }
            .laporan-accurate .report-total td { border-top:1px solid #495057; border-bottom:1px solid #495057; font-weight:700; }
            .laporan-accurate .report-highlight td { background:#f6f8fb; border-top:2px solid #212529; border-bottom:2px solid #212529; font-weight:700; }
            .laporan-view-standar .period-column { display:none; }
            .laporan-view-tabs .btn { min-width:130px; }
            .mobile-period-note { display:none; }
            .roi-table thead th { background:#435ebe !important; color:#fff !important; white-space:nowrap; }
            .roi-table a, .roi-table a:visited { color:#344767 !important; text-decoration:none; }
            .roi-table a:hover { color:#0d6efd !important; text-decoration:underline; }
            .roi-table .report-amount-link { display:block; font-variant-numeric:tabular-nums; }
            .roi-table .section-row td { background:#eef2f7; font-weight:700; border-top:2px solid #9aa4b2; }
            .roi-table .report-total td { border-top:1px solid #495057; border-bottom:1px solid #495057; font-weight:700; }
            .roi-table .roi-toggle { cursor:pointer; }
            .roi-table .roi-toggle:hover td { background:#f6f8fb; }
            .roi-table .roi-detail td { font-size:.95em; color:#495057; }
            @media (max-width: 767.98px) {
                .report-actions { width:100%; display:grid !important; grid-template-columns:repeat(2,minmax(0,1fr)); }
                .report-actions .btn { display:flex; align-items:center; justify-content:center; min-height:40px; white-space:nowrap; }
                .laporan-scroll { width:100%; height:auto; min-height:0; max-height:none; overflow-x:hidden; border:1px solid #dfe5f1; border-radius:10px; }
                .laporan-accurate { width:100% !important; table-layout:fixed; font-size:11px; margin-bottom:0; }
                .laporan-accurate thead th:first-child,
                .laporan-accurate tbody tr > td:first-child { width:58% !important; min-width:0 !important; max-width:none; white-space:normal; overflow-wrap:anywhere; }
                .laporan-accurate .period-column { width:42% !important; min-width:0 !important; white-space:nowrap; font-variant-numeric:tabular-nums; }
                .laporan-accurate .period-column:nth-of-type(n+3) { display:none; }
                .laporan-accurate th, .laporan-accurate td { padding:.55rem .4rem; }
                .laporan-accurate .period-total-column { display:none; }
                .laporan-accurate .account-row > td:first-child { padding-left:12px !important; }
                .laporan-accurate .section-row td,
                .laporan-accurate .subsection-row td { width:100% !important; }
                .end-period-fields { display:none; }
                .mobile-period-note { display:block; }
                #parameterLaporan .modal-dialog { margin:.5rem; }
                #parameterLaporan .modal-body { padding:1rem; }
            }
        </style>
        @if ($result)
            <script>
                document.querySelectorAll('[data-laporan-view]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        const view = this.dataset.laporanView;
                        const table = document.querySelector('.laporan-accurate');
                        if (!table) return;
                        table.classList.toggle('laporan-view-standar', view === 'standar');
                        document.querySelectorAll('[data-laporan-view]').forEach(function (tab) {
                            const active = tab.dataset.laporanView === view;
                            tab.classList.toggle('active', active);
                            tab.classList.toggle('btn-primary', active);
                            tab.classList.toggle('btn-outline-primary', !active);
                            tab.setAttribute('aria-selected', active ? 'true' : 'false');
                        });
                    });
                });
                document.getElementById('cariAkunLabaRugi')?.addEventListener('input', function () {
                    const keyword = this.value.trim().toLocaleLowerCase('id-ID');
                    const accountRows = document.querySelectorAll('.laporan-accurate tbody .account-row');
                    const contextRows = document.querySelectorAll('.laporan-accurate tbody tr:not(.account-row)');
                    let matched = 0;

                    accountRows.forEach(row => {
                        const visible = !keyword || row.dataset.accountName.includes(keyword);
                        row.classList.toggle('d-none', !visible);
                        if (visible) matched++;
                    });
                    contextRows.forEach(row => row.classList.toggle('d-none', Boolean(keyword)));
                    document.getElementById('hasilCariAkun').textContent = keyword ? `${matched} akun ditemukan` : '';
                });
            </script>
        @endif
        <script>
            (() => {
                const form = document.querySelector('#parameterLaporan form');
                if (!form || !window.matchMedia('(max-width: 767.98px)').matches) return;
                form.addEventListener('submit', () => {
                    form.elements.bulan_sampai.value = form.elements.bulan_dari.value;
                    form.elements.tahun_sampai.value = form.elements.tahun_dari.value;
                });
            })();
        </script>
        @if ($result)
            <script>
                document.querySelectorAll('.roi-toggle').forEach(function (row) {
                    row.addEventListener('click', function () {
                        const open = this.classList.toggle('roi-open');
                        this.querySelector('i')?.classList.toggle('fa-chevron-right', !open);
                        this.querySelector('i')?.classList.toggle('fa-chevron-down', open);
                        document.querySelectorAll('tr[data-group="' + this.dataset.target + '"]').forEach(function (detail) {
                            detail.classList.toggle('d-none', !open);
                        });
                    });
                });
            </script>
        @endif
        @if (! $result)<script>new bootstrap.Modal(document.getElementById('parameterLaporan')).show();</script>@endif
    @endsection
</x-theme.app>
