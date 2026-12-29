<x-theme.app title="{{ $title }}" table="T" sizeCard="12">
    <x-slot name="slot">
        @php
            $rp = fn ($nilai) => number_format(round($nilai), 0, ',', '.');
            $gr = fn ($nilai) => \App\Services\KartuStokPakanService::angka((float) $nilai, $satuan);
            $labelSatuan = $kategori === 'pakan' ? ['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'][$satuan] : 'Qty';
            $totalStokGr = $pakan->sum('stok_gr');
            $totalBelumGr = $pakan->sum('belum_gr');
            $totalStokRp = $pakan->sum('stok_rp');
            $totalBelumRp = $pakan->sum('belum_rp');
        @endphp
        <div class="p-3 p-md-4 bg-white rounded-3">
            <h4 class="mb-1">Kartu Stok</h4>
            <p class="text-muted small mb-3">Pilih kategori, lalu klik nama produk untuk melihat kartu stoknya.</p>
            @include('gudang_persediaan.partials.nav')

            <div class="d-flex flex-wrap gap-2 mb-3" role="tablist" aria-label="Kategori">
                @foreach ($kategoriList as $itemKategori)
                    <a href="{{ request()->fullUrlWithQuery(['kategori' => $itemKategori]) }}"
                        class="btn btn-sm {{ $kategori === $itemKategori ? 'btn-primary' : 'btn-outline-primary' }}">{{ ucwords(str_replace('_', ' ', $itemKategori)) }}</a>
                @endforeach
            </div>

            <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                <input type="hidden" name="satuan" value="{{ $satuan }}">
                <div>
                    <label for="tanggal" class="form-label small mb-1">Posisi tanggal</label>
                    <input type="date" id="tanggal" name="tanggal" value="{{ $tanggal }}" class="form-control form-control-sm">
                </div>
                <button class="btn btn-sm btn-primary">Tampilkan</button>
            </form>

            @if ($kategori === 'pakan')
            <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Satuan">
                @foreach (['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'] as $kode => $label)
                    <a href="{{ request()->fullUrlWithQuery(['satuan' => $kode]) }}"
                        class="btn {{ $satuan === $kode ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
                @endforeach
            </div>
            @endif

            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle text-nowrap">
                    <thead class="table-primary">
                        <tr>
                            <th>Nama Pakan</th>
                            <th class="text-end">Stok ({{ $labelSatuan }})</th>
                            <th class="text-end">Stok (Rp)</th>
                            @if ($kategori === 'pakan')<th class="text-end">Rp / Sak</th>@endif
                            <th class="text-end">Belum Datang ({{ $labelSatuan }})</th>
                            <th class="text-end">Belum Datang (Rp)</th>
                            <th class="text-end">Total ({{ $labelSatuan }})</th>
                            <th class="text-end">Total (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pakan as $item)
                            <tr>
                                <td><a class="fw-bold" href="{{ route('gudang-persediaan.pakan.kartu', [$item->id_produk, 'satuan' => $satuan]) }}">{{ $item->nm_produk }}</a>@if ($kategori !== 'pakan')<small class="text-muted d-block">{{ $item->satuan ?? '-' }}</small>@endif</td>
                                <td class="text-end {{ $item->stok_gr < 0 ? 'text-danger' : '' }}">{{ $gr($item->stok_gr) }}</td>
                                <td class="text-end">{{ $rp($item->stok_rp) }}</td>
                                @if ($kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($item->stok_rp, $item->stok_gr) }}</td>@endif
                                <td class="text-end">{{ $gr($item->belum_gr) }}</td>
                                <td class="text-end">{{ $rp($item->belum_rp) }}</td>
                                <td class="text-end fw-bold">{{ $gr($item->total_gr) }}</td>
                                <td class="text-end fw-bold">{{ $rp($item->total_rp) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada stok maupun barang yang belum datang di kategori ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold table-light">
                            <td>Total</td>
                            <td class="text-end">{{ $gr($totalStokGr) }}</td>
                            <td class="text-end">{{ $rp($totalStokRp) }}</td>
                            @if ($kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($totalStokRp, $totalStokGr) }}</td>@endif
                            <td class="text-end">{{ $gr($totalBelumGr) }}</td>
                            <td class="text-end">{{ $rp($totalBelumRp) }}</td>
                            <td class="text-end">{{ $gr($totalStokGr + $totalBelumGr) }}</td>
                            <td class="text-end">{{ $rp($totalStokRp + $totalBelumRp) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <small class="text-muted">Rp stok mengikuti nilai yang dijurnal. Rp / Sak = nilai stok dibagi jumlah sak (1 sak = 50.000 gr). Belum datang = faktur pembelian pakan yang belum diterima gudang. Produk dengan qty 0 disembunyikan.</small>

        </div>
    </x-slot>
</x-theme.app>
