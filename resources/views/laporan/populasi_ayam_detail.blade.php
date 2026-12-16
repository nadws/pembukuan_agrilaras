<x-theme.app title="{{ $title }}" table="Y" sizeCard="10" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">Kandang {{ $kandang->nm_kandang }} · {{ $awal->translatedFormat('F Y') }}</h5>
                <small>Chick in {{ $kandang->chick_in ? \Carbon\Carbon::parse($kandang->chick_in)->format('d/m/Y') : '-' }} · stok awal {{ number_format($kandang->stok_awal, 0, ',', '.') }} ekor @if ($kandang->selesai === 'Y') · <span class="badge bg-secondary">Kandang selesai</span>@endif</small>
            </div>
            <a href="{{ route('laporan.populasi-ayam', $kembali) }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <h6 class="mb-2">Rekonsiliasi bulan ini</h6>
        <table class="pop-rek mb-3">
            <tr><td>{{ $labelAwal }}</td><td>{{ number_format($sisaAwal, 0, ',', '.') }}</td></tr>
            <tr><td>− Mati</td><td>{{ number_format($jml['mati'], 0, ',', '.') }}</td></tr>
            <tr><td>− Jual</td><td>{{ number_format($jml['jual'], 0, ',', '.') }}</td></tr>
            <tr><td>− Afkir</td><td>{{ number_format($jml['afkir'], 0, ',', '.') }}</td></tr>
            <tr class="pop-rek-total"><td>= Sisa akhir {{ $awal->translatedFormat('F Y') }}</td><td>{{ number_format($sisaAkhir, 0, ',', '.') }}</td></tr>
        </table>
        <h6 class="mb-2">Input harian (tabel populasi)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered pop-harian">
                <thead><tr><th>Tanggal</th><th class="text-end">Mati</th><th class="text-end">Jual</th><th class="text-end">Afkir</th><th class="text-end">Sisa</th><th>Diinput oleh</th></tr></thead>
                <tbody>
                    @foreach ($harian as $h)
                        @if ($h['row'])
                            <tr>
                                <td>{{ $h['tgl']->format('d/m/Y') }}</td>
                                <td class="text-end">{{ number_format($h['row']->mati, 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($h['row']->jual, 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($h['row']->afkir, 0, ',', '.') }}</td>
                                <td class="text-end fw-semibold">{{ number_format($h['sisa'], 0, ',', '.') }}</td>
                                <td>{{ $h['row']->admin ?: '-' }}</td>
                            </tr>
                        @else
                            <tr class="pop-kosong"><td>{{ $h['tgl']->format('d/m/Y') }}</td><td colspan="3" class="text-center">tidak ada mati, jual, atau afkir</td><td class="text-end">{{ number_format($h['sisa'], 0, ',', '.') }}</td><td>-</td></tr>
                        @endif
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td>Total</td><td class="text-end">{{ number_format($jml['mati'], 0, ',', '.') }}</td><td class="text-end">{{ number_format($jml['jual'], 0, ',', '.') }}</td><td class="text-end">{{ number_format($jml['afkir'], 0, ',', '.') }}</td><td class="text-end">{{ number_format($sisaAkhir, 0, ',', '.') }}</td><td></td></tr>
                </tfoot>
            </table>
        </div>
    </x-slot>

    @section('scripts')
        <style>
            .pop-rek{min-width:360px;font-size:14px}
            .pop-rek td{padding:4px 0}
            .pop-rek td:last-child{text-align:right;padding-left:40px}
            .pop-rek-total td{border-top:1px solid #9aa5b8;font-weight:700;padding-top:6px}
            .pop-harian thead th{background:#eef2f8;color:#1f3767;font-size:12px}
            .pop-harian tfoot td{background:#eef2f8;font-weight:700}
            .pop-kosong td{color:#8a93a3}
        </style>
    @endsection
</x-theme.app>
