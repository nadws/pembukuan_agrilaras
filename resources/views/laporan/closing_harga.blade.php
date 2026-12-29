@php
    $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.');
    $lokasiLabel = fn ($k) => ['alpa' => 'BJM', 'mtd' => 'MTD'][$k] ?? '-';
@endphp
<div class="closing-harga" style="font-family: Inter, 'Segoe UI', system-ui, sans-serif; color: #1e2a44;">
    <h6 style="font-size:14px;font-weight:700;margin:0 0 6px">Harga satuan per lokasi</h6>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0" style="font-size:13px; border-color:#8a92a6">
            <thead>
                <tr>
                    <th style="background:#fff;color:#6b7692;font-size:12px">Lokasi</th>
                    @foreach($matriks as $m)
                        <th class="text-end" style="background:#fff;color:#6b7692;font-size:12px">{{ $m->nama }} <small style="font-weight:400">({{ ['kg' => 'per kg', 'pcs' => 'per pcs', 'bungkus' => 'per bungkus'][$m->tipe] }})</small></th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach(['alpa', 'mtd'] as $lok)
                    <tr>
                        <td><strong>{{ $lokasiLabel($lok) }}</strong></td>
                        @foreach($matriks as $m)
                            @php $baris = $m->lokasi[$lok]; @endphp
                            <td class="text-end {{ $baris->contains('beda', true) ? 'table-warning' : '' }}" style="font-variant-numeric: tabular-nums">
                                @forelse($baris as $h)
                                    @php
                                        $linkHarga = route('laporan.closing.detail', ['lokasi' => $lokasi, 'tgl1' => $tgl1, 'tgl2' => $tgl2, 'jenis' => 'harga', 'produk' => $h->nm_telur, 'satuan' => $h->tipe, 'harga' => $h->rp_satuan, 'lok' => $h->lok, 'pelanggan' => $pelanggan ?? null]);
                                    @endphp
                                    <div><a href="{{ $linkHarga }}" target="_blank" class="text-reset">{{ $rp($h->rp_satuan) }}</a></div>
                                @empty
                                    <span class="text-muted">-</span>
                                @endforelse
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                <tr>
                    <td><strong>Rata-rata</strong></td>
                    @foreach($matriks as $m)
                        <td class="text-end"><strong>{{ $rp(round($m->rata)) }}</strong></td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
    <small class="text-muted">Kuning: satu jenis telur di lokasi itu punya lebih dari satu harga. Klik harga untuk lihat nota-nya.</small>
</div>
