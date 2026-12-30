<div class="row g-3 mb-3">
    <div class="col-md-3"><small class="text-muted">Tanggal</small><div class="fw-bold">{{ tanggal($nota->tgl) }}</div></div>
    <div class="col-md-3"><small class="text-muted">Customer</small><div class="fw-bold">{{ $nota->nm_customer ?? '-' }}</div></div>
    <div class="col-md-3"><small class="text-muted">Lokasi</small><div class="fw-bold">{{ $nota->lokasi === 'alpa' ? 'BJM' : 'MTD' }}</div></div>
    <div class="col-md-3"><small class="text-muted">Status</small><div class="fw-bold">{{ $nota->status === 'paid' ? 'Lunas' : 'Belum Lunas' }}</div></div>
</div>
<div class="table-responsive" style="border:1px solid #dce3f2;border-radius:12px">
    <table class="table table-hover mb-0">
        <thead style="background:#29468f;color:#fff">
            <tr>
                <th>Jenis telur</th>
                <th class="text-end">Pcs</th>
                <th class="text-end">Kg jual</th>
                <th class="text-end">Harga satuan</th>
                <th class="text-end">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $r)
                <tr>
                    <td>{{ $r->nm_telur ?? '-' }}</td>
                    <td class="text-end">{{ number_format($r->pcs, 0, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($r->kg_jual, 2, ',', '.') }}</td>
                    <td class="text-end">Rp {{ number_format($r->rp_satuan, 0, ',', '.') }}</td>
                    <td class="text-end">Rp {{ number_format($r->total_rp, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="text-center fw-bold">Total</td>
                <td class="text-end fw-bold">Rp {{ number_format($items->sum('total_rp'), 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>
</div>

<h6 class="mt-3">Riwayat pembayaran</h6>
@if ($riwayat->isNotEmpty())
    <div class="table-responsive" style="border:1px solid #dce3f2;border-radius:12px">
        <table class="table table-hover mb-0">
            <thead style="background:#29468f;color:#fff">
                <tr>
                    <th>Tanggal bayar</th>
                    <th>No transaksi</th>
                    <th class="text-end">Debit</th>
                    <th class="text-end">Kredit</th>
                </tr>
            </thead>
            <tbody>
                @foreach($riwayat as $b)
                    <tr>
                        <td>{{ tanggal($b->tgl) }}</td>
                        <td>{{ $b->no }}</td>
                        <td class="text-end">Rp {{ number_format($b->debit, 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format($b->kredit, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <small class="text-muted">Belum ada pembayaran.</small>
@endif
<div class="mt-2"><small class="text-muted">Admin: {{ $nota->admin }}</small></div>
