<x-theme.app title="{{ $title }}" table="T" sizeCard="12">
    <x-slot name="slot">
        @php
            $rp = fn ($nilai) => number_format(round($nilai), 0, ',', '.');
            $gr = fn ($nilai) => \App\Services\KartuStokPakanService::angka((float) $nilai, $satuan);
            $labelSatuan = ['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'][$satuan];
            $totalStokGr = $pakan->sum('stok_gr');
            $totalStokRp = $pakan->sum('stok_rp');
            $totalBelumGr = $pakan->sum('belum_gr');
            $totalBelumRp = $pakan->sum('belum_rp');
        @endphp
        <div class="p-3 p-md-4 bg-white rounded-3">
            <h4 class="mb-1">Stok Pakan</h4>
            <p class="text-muted small mb-3">Klik nama pakan untuk melihat kartu stoknya.</p>
            @include('gudang_persediaan.partials.nav')

            <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Satuan">
                @foreach (['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'] as $kode => $label)
                    <a href="{{ request()->fullUrlWithQuery(['satuan' => $kode]) }}"
                        class="btn {{ $satuan === $kode ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
                @endforeach
            </div>

            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle text-nowrap">
                    <thead class="table-primary">
                        <tr>
                            <th>Nama Pakan</th>
                            <th class="text-end">Stok ({{ $labelSatuan }})</th>
                            <th class="text-end">Stok (Rp)</th>
                            <th class="text-end">Rp / Sak</th>
                            <th class="text-end">Belum Datang ({{ $labelSatuan }})</th>
                            <th class="text-end">Belum Datang (Rp)</th>
                            <th class="text-end">Total ({{ $labelSatuan }})</th>
                            <th class="text-end">Total (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pakan as $item)
                            <tr>
                                <td><a class="fw-bold" href="{{ route('gudang-persediaan.pakan.kartu', [$item->id_produk, 'satuan' => $satuan]) }}">{{ $item->nm_produk }}</a></td>
                                <td class="text-end {{ $item->stok_gr < 0 ? 'text-danger' : '' }}">{{ $gr($item->stok_gr) }}</td>
                                <td class="text-end">{{ $rp($item->stok_rp) }}</td>
                                <td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($item->stok_rp, $item->stok_gr) }}</td>
                                <td class="text-end">{{ $gr($item->belum_gr) }}</td>
                                <td class="text-end">{{ $rp($item->belum_rp) }}</td>
                                <td class="text-end fw-bold">{{ $gr($item->total_gr) }}</td>
                                <td class="text-end fw-bold">{{ $rp($item->total_rp) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada stok pakan maupun pakan yang belum datang.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold table-light">
                            <td>Total</td>
                            <td class="text-end">{{ $gr($totalStokGr) }}</td>
                            <td class="text-end">{{ $rp($totalStokRp) }}</td>
                            <td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($rekon->stok, $totalStokGr) }}</td>
                            <td class="text-end">{{ $gr($totalBelumGr) }}</td>
                            <td class="text-end">{{ $rp($totalBelumRp) }}</td>
                            <td class="text-end">{{ $gr($totalStokGr + $totalBelumGr) }}</td>
                            <td class="text-end">{{ $rp($totalStokRp + $totalBelumRp) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <small class="text-muted">Rp stok mengikuti nilai yang dijurnal. Rp / Sak = nilai stok dibagi jumlah sak (1 sak = 50.000 gr); di baris Total, sisa rupiah pakan yang qty-nya 0 tidak ikut dihitung. Belum datang = faktur pembelian pakan yang belum diterima gudang.</small>

            <h5 class="mt-4 mb-1">Cocokkan dengan Neraca (110403)</h5>
            <p class="text-muted small mb-2">Posisi hari ini. Selisih = saldo di neraca yang tidak ada pasangannya di kartu stok maupun faktur yang belum datang.</p>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle" style="max-width: 640px">
                    <tbody>
                        <tr class="fw-bold table-light"><td>Persediaan Pakan di neraca</td><td class="text-end">{{ $rp($rekon->neraca) }}</td></tr>
                        <tr><td>Stok yang ada qty (kartu)</td><td class="text-end">{{ $rp($rekon->stok) }}</td></tr>
                        <tr><td>Sisa rupiah pakan yang qty-nya sudah 0</td><td class="text-end">{{ $rp($rekon->sisaKosong) }}</td></tr>
                        <tr><td>Belum datang (faktur belum diterima)</td><td class="text-end">{{ $rp($rekon->belum) }}</td></tr>
                        <tr class="fw-bold {{ round($rekon->selisih) != 0 ? 'table-warning' : '' }}"><td>Selisih</td><td class="text-end">{{ $rp($rekon->selisih) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle" style="max-width: 640px">
                    <thead class="table-primary"><tr><th>Sumber</th><th>Isi 110403 per tipe jurnal</th><th class="text-end">Debit</th><th class="text-end">Kredit</th><th class="text-end">Saldo</th></tr></thead>
                    <tbody>
                        @foreach ($rekon->perTipe as $tipe)
                            <tr>
                                <td>{{ $tipe->sumber_data === 'impor' ? 'Import Accurate' : 'Sistem' }}</td>
                                <td>{{ $tipe->tipe_transaksi ?: '(tanpa tipe)' }}</td>
                                <td class="text-end">{{ $rp($tipe->debit) }}</td>
                                <td class="text-end">{{ $rp($tipe->kredit) }}</td>
                                <td class="text-end fw-bold">{{ $rp($tipe->saldo) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </x-slot>
</x-theme.app>
