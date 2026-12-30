<x-theme.app title="{{ $title }}" sizeCard="12" cont="container-fluid">
    <x-slot name="cardHeader">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0">{{ $judul }}</h5>
                <small class="text-muted">Periode {{ $tgl1 }} s.d. {{ $tgl2 }} · {{ $lokasi === 'gabungan' ? 'Gabungan BJM + MTD' : ($lokasi === 'alpa' ? 'BJM' : 'MTD') }}</small>
            </div>
            <a href="{{ $kembali }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Kembali ke closing</a>
        </div>
    </x-slot>
    <x-slot name="cardBody">
        <style>
            .detail-table thead th { background: #3c8d7a; color: #fff; font-size: 13px; white-space: nowrap; font-weight: 600; }
            .detail-table td { font-size: 14px; vertical-align: middle; color: #2b3a4f; }
            .detail-table .amount { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
            .detail-table tfoot td { font-weight: 700; background: #f3f8f6; }
        </style>

        @php
            $kolomUang = collect($kolom)->search(fn ($k) => str_contains($k, 'Rp'));
            $totalKolom = $baris->sum(fn ($r) => (float) (is_array($r) ? end($r) : 0));
        @endphp

        <div class="table-responsive">
            <table class="table table-bordered table-sm detail-table">
                <thead>
                    <tr>
                        @foreach($kolom as $k)
                            <th class="{{ str_contains($k, 'Rp') || in_array($k, ['Pcs','Kg jual','Harga satuan']) ? 'amount' : '' }}">{{ $k }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($baris as $r)
                        <tr>
                            @foreach($r as $i => $cell)
                                @php
                                    $isAngka = is_numeric($cell) && ! in_array($kolom[$i] ?? '', ['No nota', 'No nota / transaksi', 'Lokasi', 'Tanggal', 'Tgl nota', 'Customer', 'Tipe', 'Status', 'Keterangan']);
                                @endphp
                                <td class="{{ $isAngka ? 'amount' : '' }}">
                                    @if(is_array($cell))
                                        @php
                                            $urlNota = match ($cell['tipe']) {
                                                'telur' => route('laporan.closing.nota-telur', ['no_nota' => $cell['nota']]),
                                                'umum' => route('dashboard_kandang.detail', ['urutan' => $cell['nota']]),
                                                default => route('laporan.closing.nota-ayam', ['no_nota' => $cell['nota']]),
                                            };
                                        @endphp
                                        <button type="button" class="btn btn-link p-0 fw-bold btn-nota" data-url="{{ $urlNota }}" data-mode="html" data-bs-toggle="modal" data-bs-target="#modalNota">{{ $cell['text'] }}</button>
                                    @elseif($isAngka)
                                        {{ number_format((float) $cell, 0, ',', '.') }}
                                    @else
                                        {{ $cell }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($kolom) }}" class="text-center text-muted">Tidak ada data pada periode ini.</td></tr>
                    @endforelse
                </tbody>
                @if($baris->isNotEmpty() && $kolomUang !== false)
                    <tfoot>
                        <tr>
                            <td colspan="{{ count($kolom) - 1 }}">Jumlah ({{ $baris->count() }} baris)</td>
                            <td class="amount">{{ number_format($totalKolom, 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if($baris2->isNotEmpty())
            <h5 class="fw-bold mt-4 mb-2">Riwayat pembayaran nota ini</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-sm detail-table">
                    <thead>
                        <tr>
                            @foreach($kolom2 as $k)
                                <th class="{{ str_contains($k, 'Rp') ? 'amount' : '' }}">{{ $k }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($baris2 as $r)
                            <tr>
                                <td>{{ $r[0] }}</td>
                                <td>{{ $r[1] }}</td>
                                <td class="amount">{{ number_format($r[2], 0, ',', '.') }}</td>
                                <td class="amount">{{ number_format($r[3], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    <div class="modal fade" id="modalNota" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detail nota</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body" id="isiNota"></div>
            </div>
        </div>
    </div>
    </x-slot>
    @section('scripts')
        <script>
            $(document).on('click', '.btn-nota', function () {
                const url = $(this).data('url');
                if ($(this).data('mode') === 'iframe') {
                    $('#isiNota').html('<iframe src="' + url + '" style="width:100%;height:75vh;border:0"></iframe>');
                    return;
                }
                $('#isiNota').html('Memuat...');
                $.get(url)
                    .done(function (html) { $('#isiNota').html(html); })
                    .fail(function () { $('#isiNota').html('Gagal memuat detail nota.'); });
            });
        </script>
    @endsection
</x-theme.app>
