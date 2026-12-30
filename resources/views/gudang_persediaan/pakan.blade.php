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
                @if ((string) auth()->user()->posisi_id === '1')
                    <a href="{{ route('gudang-persediaan.pakan.cutoff') }}" class="btn btn-sm btn-outline-primary">Cut off stok</a>
                @endif
            </form>

            @if ($kategori === 'pakan')
            <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Satuan">
                @foreach (['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'] as $kode => $label)
                    <button type="button" data-satuan="{{ $kode }}" class="btn btn-satuan {{ $satuan === $kode ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</button>
                @endforeach
            </div>
            @endif

            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle text-nowrap">
                    <thead class="table-primary">
                        <tr>
                            <th>Nama Pakan</th>
                            <th class="text-end">Stok (<span class="label-satuan">{{ $labelSatuan }}</span>)</th>
                            <th class="text-end">Stok (Rp)</th>
                            @if ($kategori === 'pakan')<th class="text-end">Rp / Sak</th>@endif
                            <th class="text-end">Belum Datang (<span class="label-satuan">{{ $labelSatuan }}</span>)</th>
                            <th class="text-end">Belum Datang (Rp)</th>
                            <th class="text-end">Total (<span class="label-satuan">{{ $labelSatuan }}</span>)</th>
                            <th class="text-end">Total (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pakan as $item)
                            <tr>
                                <td><a class="fw-bold link-kartu" href="{{ route('gudang-persediaan.pakan.kartu', [$item->id_produk, 'satuan' => $satuan]) }}">{{ $item->nm_produk }}</a>@if ($kategori !== 'pakan')<small class="text-muted d-block">{{ $item->satuan ?? '-' }}</small>@endif</td>
                                <td class="text-end qty-satuan {{ $item->stok_gr < 0 ? 'text-danger' : '' }}" data-gr="{{ $item->stok_gr }}">{{ $gr($item->stok_gr) }}</td>
                                <td class="text-end">{{ $rp($item->stok_rp) }}</td>
                                @if ($kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($item->stok_rp, $item->stok_gr) }}</td>@endif
                                <td class="text-end qty-satuan" data-gr="{{ $item->belum_gr }}">{{ $gr($item->belum_gr) }}</td>
                                <td class="text-end">{{ $rp($item->belum_rp) }}</td>
                                <td class="text-end fw-bold qty-satuan" data-gr="{{ $item->total_gr }}">{{ $gr($item->total_gr) }}</td>
                                <td class="text-end fw-bold">{{ $rp($item->total_rp) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada stok maupun barang yang belum datang di kategori ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold table-light">
                            <td>Total</td>
                            <td class="text-end qty-satuan" data-gr="{{ $totalStokGr }}">{{ $gr($totalStokGr) }}</td>
                            <td class="text-end">{{ $rp($totalStokRp) }}</td>
                            @if ($kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($totalStokRp, $totalStokGr) }}</td>@endif
                            <td class="text-end qty-satuan" data-gr="{{ $totalBelumGr }}">{{ $gr($totalBelumGr) }}</td>
                            <td class="text-end">{{ $rp($totalBelumRp) }}</td>
                            <td class="text-end qty-satuan" data-gr="{{ $totalStokGr + $totalBelumGr }}">{{ $gr($totalStokGr + $totalBelumGr) }}</td>
                            <td class="text-end">{{ $rp($totalStokRp + $totalBelumRp) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <small class="text-muted">Rp stok mengikuti nilai yang dijurnal. Rp / Sak = nilai stok dibagi jumlah sak (1 sak = 50.000 gr). Belum datang = faktur pembelian pakan yang belum diterima gudang. Produk dengan qty 0 disembunyikan.</small>

            <script>
                (function () {
                    const BAGI = { gr: 1, kg: 1000, sak: 50000 };
                    const DESIMAL = { gr: 0, kg: 2, sak: 2 };
                    const LABEL = { gr: 'Gr', kg: 'Kg', sak: 'Sak' };
                    const fmt = (gr, s) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: DESIMAL[s], maximumFractionDigits: DESIMAL[s] }).format(gr / BAGI[s]);
                    document.querySelectorAll('.btn-satuan').forEach((btn) => btn.addEventListener('click', () => {
                        const s = btn.dataset.satuan;
                        document.querySelectorAll('.btn-satuan').forEach((b) => {
                            b.classList.toggle('btn-primary', b === btn);
                            b.classList.toggle('btn-outline-primary', b !== btn);
                        });
                        document.querySelectorAll('.qty-satuan').forEach((td) => td.textContent = fmt(parseFloat(td.dataset.gr), s));
                        document.querySelectorAll('.label-satuan').forEach((el) => el.textContent = LABEL[s]);
                        document.querySelectorAll('.link-kartu').forEach((a) => { const u = new URL(a.href); u.searchParams.set('satuan', s); a.href = u; });
                        document.querySelectorAll('input[name="satuan"]').forEach((i) => i.value = s);
                    }));
                })();
            </script>
        </div>
    </x-slot>
</x-theme.app>
