<x-theme.app title="{{ $title }}" table="Y" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-end align-items-center flex-wrap gap-2">
            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#parameterLaporan"><i class="fas fa-calendar-alt me-1"></i> Parameter Laporan</button>
                <a href="{{ route('laporan.populasi-ayam') }}" class="btn btn-light btn-sm">Populasi per Kandang</a>
            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        @if ($errors->any())
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @if ($start)
            @foreach (['sisa' => 'Sisa ayam hidup', 'mati' => 'Mati', 'jual' => 'Jual', 'afkir' => 'Afkir'] as $jenis => $judul)
                <h6 class="mt-3 mb-2">{{ $judul }}</h6>
                <div class="pop-wrap">
                    <table class="pop-table">
                        <thead>
                            <tr>
                                <th rowspan="2" class="pop-kandang">UMUR (MGG)</th>
                                @foreach (collect($periode)->groupBy(fn ($p) => $p->year) as $tahun => $bln)
                                    <th colspan="{{ count($bln) }}" class="pop-year">{{ $tahun }}</th>
                                @endforeach
                            </tr>
                            <tr>@foreach ($periode as $i => $p)<th class="{{ $i > 0 && $p->month === 1 ? 'pop-yr' : '' }}">{{ strtoupper($p->translatedFormat('M')) }}</th>@endforeach</tr>
                        </thead>
                        <tbody>
                            @forelse ($baris as $b)
                                <tr class="{{ $b['judul'] ? 'pop-main' : '' }}">
                                    <td class="pop-kandang">{{ $b['judul'] ? 'Umur ' . $b['label'] . ' (subtotal)' : $b['label'] }}</td>
                                    @foreach ($b['vals'][$jenis] as $i => $v)
                                        <td class="{{ $i > 0 && $periode[$i]->month === 1 ? 'pop-yr' : '' }} {{ $b['judul'] ? 'pop-sub-total' : '' }}">{{ $v == 0 ? '–' : number_format($v, 0, ',', '.') }}</td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($periode) + 1 }}" class="text-center text-muted py-4">Tidak ada kandang berisi ayam pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach
            <div class="pop-legend">
                <span>Umur = minggu penuh sejak chick in, dihitung di akhir bulan.</span>
                <span>Baris tebal = subtotal per kelompok umur. Angka per baris = jumlah ayam semua kandang di umur itu.</span>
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
                    <div class="text-muted small mt-3">Maksimal 24 bulan.</div>
                </div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Tampilkan Laporan</button></div></form>
            </div></div>
        </div>
    </x-slot>

    @section('scripts')
        <style>
            .pop-wrap{overflow-x:auto;border:1px solid #c9d1dd;max-height:70vh}
            .pop-table{border-collapse:collapse;font-size:13px;min-width:100%;white-space:nowrap}
            .pop-table th,.pop-table td{border:1px solid #d5dbe5;padding:3px 9px;text-align:right}
            .pop-table thead th{background:#eef2f8;color:#1f3767;font-weight:700;text-align:center;font-size:12px;position:sticky;top:0;z-index:2}
            .pop-table .pop-year{background:#dfe7f3}
            .pop-table .pop-kandang{text-align:left;position:sticky;left:0;background:#fff;min-width:150px;z-index:1}
            .pop-table thead .pop-kandang{background:#eef2f8;z-index:3}
            .pop-table .pop-yr{border-left:2px solid #1f3767}
            .pop-table tr.pop-main td{background:#f1f5fb;font-weight:700;border-top:2px solid #9aa5b8}
            .pop-table tr.pop-main td.pop-kandang{background:#f1f5fb}
            .pop-table tbody tr:not(.pop-main):hover td{background:#f5f8ff}
            .pop-legend{display:flex;flex-wrap:wrap;gap:6px 18px;margin-top:10px;color:#6b7280;font-size:12px}
        </style>
        @if (! $start)<script>new bootstrap.Modal(document.getElementById('parameterLaporan')).show();</script>@endif
    @endsection
</x-theme.app>
