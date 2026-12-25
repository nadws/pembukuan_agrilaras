<x-theme.app title="{{ $title }}" table="T" sizeCard="12">
    <x-slot name="slot">
        @php
            $rp = fn ($nilai) => number_format(round($nilai, 2), 2, ',', '.');
            $selisih = round($totalDebit - $totalKredit, 2);
        @endphp
        <div class="p-3 p-md-4 bg-white rounded-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h4 class="mb-1">Detail Jurnal {{ $nomor }}</h4>
                    <p class="text-muted small mb-0">Tipe: {{ $baris->pluck('tipe_transaksi')->unique()->implode(', ') }} · Tanggal: {{ tanggal($baris->first()->tanggal) }}</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('jurnal-perkiraan.detail-batch', $batch) }}" class="btn btn-sm btn-outline-primary">Lihat batch import</a>
                    <a href="javascript:history.back()" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-primary">
                        <tr>
                            <th>Kode Akun</th>
                            <th>Nama Akun</th>
                            <th>Deskripsi</th>
                            <th class="text-end">Debit (Rp)</th>
                            <th class="text-end">Kredit (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $row)
                            <tr>
                                <td>{{ $row->kode_perkiraan }}</td>
                                <td>{{ $row->nama_akun }}</td>
                                <td>{{ $row->deskripsi }}</td>
                                <td class="text-end">{{ (float) $row->debit != 0 ? $rp($row->debit) : '-' }}</td>
                                <td class="text-end">{{ (float) $row->kredit != 0 ? $rp($row->kredit) : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold table-light">
                            <td colspan="3">Total</td>
                            <td class="text-end">{{ $rp($totalDebit) }}</td>
                            <td class="text-end">{{ $rp($totalKredit) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @if ($selisih == 0)
                <span class="badge bg-success">Seimbang (debit = kredit)</span>
            @else
                <span class="badge bg-danger">Tidak seimbang, selisih Rp {{ $rp($selisih) }}</span>
            @endif
        </div>
    </x-slot>
</x-theme.app>
