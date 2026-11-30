<x-theme.app title="{{ $title }}" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">{{ $judul }}</h5>
                <small>Periode {{ $start->translatedFormat('d F Y') }} s/d {{ $end->translatedFormat('d F Y') }}</small>
            </div>
            <div class="d-flex gap-2">
                <button type="button" onclick="history.back()" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Kembali</button>
                <a href="{{ route('laporan.akhir-bulan', ['tgl1' => $start->toDateString(), 'tgl2' => $end->toDateString()]) }}" class="btn btn-outline-success btn-sm">Laporan Akhir Bulan</a>
            </div>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <style>
            .detail-table{overflow:auto;border:1px solid #dce4f2;border-radius:13px}.detail-table table{margin:0}.detail-table thead th{padding:11px;background:#198754;color:#fff;white-space:nowrap}.detail-table td{padding:8px 10px}.amount{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.detail-table .total-row td{font-weight:700;background:#f3f6fb}
        </style>
        @php
            $angka = fn($value) => number_format((float) $value, (float) $value == round((float) $value) ? 0 : 1);
            $total = collect($kolom)->map(fn($k, $i) => $k[1] ? $baris->sum(fn($row) => $row['cells'][$i]) : null);
        @endphp
        <div class="alert alert-light border small mb-3"><strong>Sumber data:</strong> {{ $sumber }}</div>
        <div class="detail-table">
            <table class="table table-sm table-hover">
                <thead><tr>@foreach($kolom as $k)<th class="{{ $k[1] ? 'amount' : '' }}">{{ $k[0] }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($baris as $row)
                        <tr>
                            @foreach($row['cells'] as $i => $cell)
                                @if($kolom[$i][1])
                                    <td class="amount">{{ $angka($cell) }}</td>
                                @elseif($i === 1 && !empty($row['link']))
                                    <td><a href="{{ route('laporan.akhir-bulan.telur-detail', $row['link'] + ['tgl1' => $start->toDateString(), 'tgl2' => $end->toDateString()]) }}">{{ $cell }}</a></td>
                                @else
                                    <td>{{ $cell }}</td>
                                @endif
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($kolom) }}" class="text-center text-muted">Tidak ada data.</td></tr>
                    @endforelse
                    @if($baris->isNotEmpty())
                        <tr class="total-row">
                            @foreach($total as $i => $t)
                                <td class="{{ $t !== null ? 'amount' : '' }}">{{ $t !== null ? $angka($t) : ($i === 0 ? 'Total (' . $baris->count() . ' baris)' : '') }}</td>
                            @endforeach
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </x-slot>
</x-theme.app>
