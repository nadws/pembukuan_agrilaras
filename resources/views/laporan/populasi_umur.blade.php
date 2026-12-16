<x-theme.app title="{{ $title }}" table="Y" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-end align-items-center flex-wrap gap-2">
            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#parameterLaporan"><i class="fas fa-calendar-alt me-1"></i> Parameter Laporan</button>
                @if ($start)<a href="{{ route('laporan.populasi-ayam.umur.export', ['bulan_dari' => $start->month, 'tahun_dari' => $start->year, 'bulan_sampai' => $end->month, 'tahun_sampai' => $end->year] + ($idKandang ? ['id_kandang' => $idKandang] : [])) }}" class="btn btn-success btn-sm"><i class="fas fa-file-excel me-1"></i> Export Excel</a>@endif
                <a href="{{ route('laporan.populasi-ayam') }}" class="btn btn-light btn-sm">Populasi per Kandang</a>
            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @if ($start)
            @php $jenisList = ['mati' => 'Mati (-)', 'jual' => 'Jual (-)', 'afkir' => 'Afkir (-)', 'masuk' => 'Ayam baru masuk (+)', 'sisa' => 'Sisa (=)']; @endphp
            <div class="pop-wrap">
                <table class="pop-table">
                    <thead>
                        <tr>
                            <th rowspan="2" class="pop-kandang">TAHUN</th>
                            <th rowspan="2" class="pop-jenis">BULAN</th>
                            <th rowspan="2" class="pop-jenis2">JENIS</th>
                            <th colspan="{{ count($umur) }}" class="pop-year">UMUR (MINGGU)</th>
                            <th rowspan="2">TOTAL</th>
                        </tr>
                        <tr>@foreach ($umur as [$label])<th>{{ $label }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        <tr class="pop-main">
                            <td class="pop-kandang" colspan="2">AWAL</td>
                            <td class="pop-jenis2">Awal</td>
                            @foreach ($ringkasan['awal'][0] as $v)
                                <td>{{ $v == 0 ? '–' : number_format($v, 0, ',', '.') }}</td>
                            @endforeach
                            <td class="pop-total">{{ array_sum($ringkasan['awal'][0]) == 0 ? '–' : number_format(array_sum($ringkasan['awal'][0]), 0, ',', '.') }}</td>
                        </tr>
                        @foreach ($periode as $i => $p)
                            @foreach ($jenisList as $jenis => $label)
                                <tr class="{{ $loop->first ? 'pop-main ' : '' }}{{ $jenis === 'sisa' ? 'pop-result' : 'pop-sub' }}">
                                    @if ($loop->first)
                                        <td class="pop-kandang" rowspan="5">{{ $p->year }}</td>
                                        <td class="pop-jenis" rowspan="5">{{ strtoupper($p->translatedFormat('M')) }}</td>
                                    @endif
                                    <td class="pop-jenis2">{{ $label }}</td>
                                    @foreach ($ringkasan[$jenis][$i] as $v)
                                        <td>{{ $v == 0 ? '–' : number_format($v, 0, ',', '.') }}</td>
                                    @endforeach
                                    <td class="pop-total">{{ array_sum($ringkasan[$jenis][$i]) == 0 ? '–' : number_format(array_sum($ringkasan[$jenis][$i]), 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pop-legend">
                <span>Umur = minggu penuh sejak chick in, dihitung di akhir bulan.</span>
                <span>Angka = jumlah ayam semua kandang di kelompok umur itu.</span>
                <span>– = tidak ada.</span>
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
                    <h5 class="border-bottom pb-2 mb-4 mt-4">Kandang</h5>
                    <div class="row align-items-center"><label class="col-md-3 col-form-label">Kandang</label><div class="col-md-9"><select name="id_kandang" class="form-select"><option value="">Semua kandang</option>@foreach ($kandangs as $kd)<option value="{{ $kd->id_kandang }}" @selected((string) request('id_kandang', $idKandang) === (string) $kd->id_kandang)>{{ $kd->nm_kandang }}</option>@endforeach</select></div></div>
                    <div class="text-muted small mt-3">Maksimal 24 bulan.</div>
                </div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Tampilkan Laporan</button></div></form>
            </div></div>
        </div>
    </x-slot>

    @section('scripts')
        <style>
            .pop-wrap{overflow-x:auto;border:1px solid #c9d1dd}
            .pop-table{border-collapse:collapse;font-size:13px;min-width:100%;white-space:nowrap}
            .pop-table th,.pop-table td{border:1px solid #d5dbe5;padding:4px 9px;text-align:right}
            .pop-table thead th{background:#eef2f8;color:#1f3767;font-weight:700;text-align:center;font-size:12px}
            .pop-table .pop-year{background:#dfe7f3}
            .pop-table .pop-kandang{text-align:center;position:sticky;left:0;background:#fff;font-weight:700;z-index:1;min-width:70px;width:70px}
            .pop-table .pop-jenis{text-align:left;position:sticky;left:70px;background:#fff;z-index:1;font-weight:700;min-width:70px}
            .pop-table .pop-jenis2{text-align:left;position:sticky;left:140px;background:#fff;z-index:1;min-width:70px}
            .pop-table thead th.pop-kandang,.pop-table thead th.pop-jenis,.pop-table thead th.pop-jenis2{background:#eef2f8;z-index:2}
            .pop-table tr.pop-main td{border-top:2px solid #9aa5b8}
            .pop-table tr.pop-sub td{font-size:12px;color:#6b7280}
            .pop-table tr.pop-result td{font-weight:700;color:#111827}
            .pop-table tr.pop-sub td.pop-jenis2{padding-left:18px}
            .pop-table .pop-total{font-weight:700;background:#f5f8ff}
            .pop-table tbody tr:hover td{background:#f5f8ff}
            .pop-legend{display:flex;flex-wrap:wrap;gap:6px 18px;margin-top:10px;color:#6b7280;font-size:12px}
        </style>
        @if (! $start)<script>new bootstrap.Modal(document.getElementById('parameterLaporan')).show();</script>@endif
    @endsection
</x-theme.app>
