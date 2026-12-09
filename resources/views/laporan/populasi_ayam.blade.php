<x-theme.app title="{{ $title }}" table="Y" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-end align-items-center flex-wrap gap-2">
            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#parameterLaporan"><i class="fas fa-calendar-alt me-1"></i> Parameter Laporan</button>
                @if ($start)<a href="{{ route('laporan.populasi-ayam.export', ['bulan_dari' => $start->month, 'tahun_dari' => $start->year, 'bulan_sampai' => $end->month, 'tahun_sampai' => $end->year]) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel me-1"></i> Export Excel</a>@endif
                <a href="{{ route('laporan.populasi-ayam.umur', $start ? ['bulan_dari' => $start->month, 'tahun_dari' => $start->year, 'bulan_sampai' => $end->month, 'tahun_sampai' => $end->year] : []) }}" class="btn btn-outline-primary btn-sm">Umur Ayam</a>
                <a href="{{ route('laporan') }}" class="btn btn-light btn-sm">Kembali</a>
            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @if ($start)
            @php
                $query = ['bulan_dari' => $start->month, 'tahun_dari' => $start->year, 'bulan_sampai' => $end->month, 'tahun_sampai' => $end->year];
                $perTahun = collect($periode)->groupBy(fn ($p) => $p->year);
            @endphp
            <div class="pop-wrap">
                <div class="mb-2"><button type="button" class="btn btn-outline-secondary btn-sm" onclick="const t=document.getElementById('popTable');t.classList.toggle('detail-on');this.textContent=t.classList.contains('detail-on')?'Sembunyikan rincian':'Tampilkan rincian (mati, jual, afkir)'">Tampilkan rincian (mati, jual, afkir)</button></div>
                <table class="pop-table" id="popTable">
                    <thead>
                        <tr>
                            <th rowspan="2" class="pop-kandang">KANDANG</th>
                            <th rowspan="2" class="pop-jenis">JENIS</th>
                            <th rowspan="2" title="Populasi sebelum bulan pertama">AWAL</th>
                            @foreach ($perTahun as $tahun => $bln)<th colspan="{{ count($bln) }}" class="pop-year">{{ $tahun }}</th>@endforeach
                            <th rowspan="2" class="pop-total" title="Sisa: sisa akhir periode. Mati/Jual/Afkir: jumlah selama periode.">TOTAL PERIODE</th>
                        </tr>
                        <tr>@foreach ($periode as $i => $p)<th class="{{ $i > 0 && $p->month === 1 ? 'pop-yr' : '' }}">{{ strtoupper($p->translatedFormat('M')) }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @foreach (['mati' => 'Mati', 'jual' => 'Jual', 'afkir' => 'Afkir', 'masuk' => 'Ayam baru masuk', 'sisa' => 'Sisa'] as $jenis => $label)
                                <tr class="{{ $row['tutup'] ? 'pop-off' : '' }} {{ $jenis !== 'sisa' ? 'pop-sub' : 'pop-main' }}">
                                    <td class="pop-kandang">
                                        @if ($jenis === 'sisa')
                                            {{ $row['kandang']->nm_kandang }}
                                            @if ($row['tutup'])<span class="pop-badge" title="Input populasi terakhir {{ $row['tutup']->format('d/m/Y') }}">Selesai {{ $row['tutup']->translatedFormat('M y') }}</span>@endif
                                        @endif
                                    </td>
                                    <td class="pop-jenis">{{ $label }}</td>
                                    <td>{{ $jenis !== 'sisa' ? '' : ($row['awal'] === null ? '–' : number_format($row['awal'], 0, ',', '.')) }}</td>
                                    @foreach ($row['sel'] as $i => $sel)
                                        @php $yr = $i > 0 && $periode[$i]->month === 1 ? 'pop-yr' : ''; @endphp
                                        @if (! $sel)
                                            <td class="pop-empty {{ $yr }}">{{ $jenis === 'sisa' ? '–' : '' }}</td>
                                        @elseif ($jenis === 'sisa')
                                            <td class="{{ $yr }}"><a class="pop-link" href="{{ route('laporan.populasi-ayam.detail', ['kandang' => $row['kandang']->id_kandang, 'bulan' => $sel['ym']] + $query) }}">{{ number_format($sel['nilai'], 0, ',', '.') }}</a></td>
                                        @else
                                            <td class="{{ $yr }}">{{ $jenis === 'masuk' && $sel[$jenis] == 0 ? '–' : number_format($sel[$jenis], 0, ',', '.') }}</td>
                                        @endif
                                    @endforeach
                                    @php
                                        $vals = collect($row['sel'])->map(fn ($s) => $s ? ($jenis === 'sisa' ? $s['nilai'] : $s[$jenis]) : null)->filter(fn ($v) => $v !== null);
                                        $tot = $jenis === 'sisa' ? $vals->last() : $vals->sum();
                                    @endphp
                                    <td class="pop-total">{{ $tot === null ? '–' : number_format($tot, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="{{ count($periode) + 4 }}" class="text-center text-muted py-4">Tidak ada kandang berisi ayam pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        @foreach (['keluar' => 'KELUAR', 'masuk' => 'AYAM BARU MASUK', 'sisa' => 'SISA'] as $jenis => $label)
                            <tr>
                                <td class="pop-kandang" colspan="2">TOTAL {{ $label }}</td>
                                <td>{{ $jenis === 'sisa' ? number_format(collect($rows)->sum(fn ($r) => $r['awal'] ?? 0), 0, ',', '.') : '' }}</td>
                                @foreach ($total[$jenis] as $i => $t)
                                    <td class="{{ $i > 0 && $periode[$i]->month === 1 ? 'pop-yr' : '' }}">{{ $t === null ? '–' : number_format($t, 0, ',', '.') }}</td>
                                @endforeach
                                @php $tt = $jenis === 'sisa' ? collect($total['sisa'])->filter(fn ($v) => $v !== null)->last() : array_sum($total[$jenis]); @endphp
                                <td class="pop-total">{{ $tt === null ? '–' : number_format($tt, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tfoot>
                </table>
            </div>
            <div class="pop-legend">
                <span><span class="pop-link">1.234</span> klik untuk rincian</span>
                <span><span class="pop-swatch"></span> kandang sudah selesai</span>
                <span>– belum chick in / sudah selesai</span>
                <span>Angka = sisa ayam hidup di akhir bulan (bulan berjalan: s/d hari ini).</span>
            </div>
        @else
            <div class="text-center text-muted py-5"><i class="fas fa-calendar-alt fa-3x mb-3"></i><p>Pilih parameter periode untuk menampilkan laporan.</p></div>
        @endif

        <div class="modal fade" id="parameterLaporan" tabindex="-1">
            <div class="modal-dialog modal-lg"><div class="modal-content">
                <div class="modal-header bg-primary text-white"><h5 class="modal-title text-white">Parameter Laporan</h5><button class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <form method="get"><div class="modal-body">
                    <h5 class="border-bottom pb-2 mb-4">Tanggal</h5>
                    <div class="row align-items-center mb-3"><label class="col-md-3 col-form-label">Dari Periode</label><div class="col-md-5"><select name="bulan_dari" class="form-select">@foreach ($months as $number => $name)<option value="{{ $number }}" @selected((int) request('bulan_dari', 1) === $number)>{{ $name }}</option>@endforeach</select></div><div class="col-md-4"><select name="tahun_dari" class="form-select">@foreach ($years as $year)<option value="{{ $year }}" @selected((int) request('tahun_dari', now()->year) === $year)>{{ $year }}</option>@endforeach</select></div></div>
                    <div class="row align-items-center"><label class="col-md-3 col-form-label">s/d Periode</label><div class="col-md-5"><select name="bulan_sampai" class="form-select">@foreach ($months as $number => $name)<option value="{{ $number }}" @selected((int) request('bulan_sampai', now()->month) === $number)>{{ $name }}</option>@endforeach</select></div><div class="col-md-4"><select name="tahun_sampai" class="form-select">@foreach ($years as $year)<option value="{{ $year }}" @selected((int) request('tahun_sampai', now()->year) === $year)>{{ $year }}</option>@endforeach</select></div></div>
                    <div class="text-muted small mt-3">Maksimal 24 bulan.</div>
                </div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Tampilkan Laporan</button></div></form>
            </div></div>
        </div>
    </x-slot>

    @section('scripts')
        <style>
            .pop-wrap{overflow-x:auto;border:1px solid #c9d1dd}
            .pop-table{border-collapse:collapse;font-size:13px;min-width:100%;white-space:nowrap}
            .pop-table th,.pop-table td{border:1px solid #d5dbe5;padding:5px 9px;text-align:right}
            .pop-table thead th{background:#eef2f8;color:#1f3767;font-weight:700;text-align:center;font-size:12px}
            .pop-table .pop-year{background:#dfe7f3;border-left:2px solid #1f3767;border-right:2px solid #1f3767}
            .pop-table .pop-yr{border-left:2px solid #1f3767}
            .pop-table .pop-kandang{text-align:left;position:sticky;left:0;background:#fff;font-weight:700;min-width:150px;z-index:1}
            .pop-table thead .pop-kandang{background:#eef2f8;vertical-align:middle;z-index:2}
            .pop-table .pop-jenis{position:sticky;left:150px;background:#fff;z-index:1;text-align:left;color:#4b5563;min-width:70px}
            .pop-table thead .pop-jenis{background:#eef2f8;z-index:2}
            .pop-table .pop-total{font-weight:700;background:#f5f8ff;border-left:2px solid #1f3767}
            .pop-table tr.pop-sub{display:none}
            .pop-table.detail-on tr.pop-sub{display:table-row}
            .pop-table tr.pop-sub td{font-size:12px;color:#6b7280}
            .pop-table tr.pop-main td{font-weight:700}
            .pop-table tr.pop-main td:first-child{border-top:2px solid #9aa5b8}
            .pop-table tr.pop-sub td.pop-jenis{padding-left:18px}
            .pop-table tbody tr td:nth-child(n+3){border-top:1px solid #d5dbe5}
            .pop-table tfoot td{background:#eef2f8;font-weight:700;border-top:2px solid #1f3767}
            .pop-table tfoot .pop-kandang{position:sticky;left:0}
            .pop-table tfoot .pop-kandang{background:#eef2f8}
            .pop-table tbody tr:hover td{background:#f5f8ff}
            .pop-off td,.pop-off .pop-kandang{background:#f1f1f1;color:#6b7280}
            .pop-empty{color:#b0b7c3;text-align:center!important}
            .pop-link{color:inherit;text-decoration:none;border-bottom:1px dotted #6b7a94}
            .pop-link:hover{color:#1d4ed8;border-bottom-color:#1d4ed8}
            .pop-badge{margin-left:6px;padding:1px 6px;border-radius:4px;background:#e2e5ea;color:#4b5563;font-size:11px;font-weight:600}
            .pop-legend{display:flex;flex-wrap:wrap;gap:6px 18px;margin-top:10px;color:#6b7280;font-size:12px}
            .pop-swatch{display:inline-block;width:14px;height:10px;background:#f1f1f1;border:1px solid #d5dbe5;vertical-align:-1px}
        </style>
        @if (! $start)<script>new bootstrap.Modal(document.getElementById('parameterLaporan')).show();</script>@endif
    @endsection
</x-theme.app>
