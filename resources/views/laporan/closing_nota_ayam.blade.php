<div class="row g-3 mb-3">
    <div class="col-md-3"><small class="text-muted">Tanggal</small><div class="fw-bold">{{ tanggal($nota->tgl) }}</div></div>
    <div class="col-md-3"><small class="text-muted">Customer</small><div class="fw-bold">{{ $nota->nm_customer ?? '-' }}</div></div>
    <div class="col-md-3"><small class="text-muted">Lokasi</small><div class="fw-bold">{{ $nota->lokasi === 'alpa' ? 'BJM' : 'MTD' }}</div></div>
    <div class="col-md-3"><small class="text-muted">Status</small><div class="fw-bold">{{ $nota->status === 'unpaid' ? 'Belum Lunas' : 'Lunas' }}</div></div>
</div>
<div class="table-responsive" style="border:1px solid #dce3f2;border-radius:12px">
    <table class="table table-hover mb-0">
        <thead style="background:#29468f;color:#fff">
            <tr>
                <th>No nota</th>
                <th class="text-end">Qty ekor</th>
                <th class="text-end">Harga satuan</th>
                <th class="text-end">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $r)
                <tr>
                    <td>{{ $r->no_nota }}</td>
                    <td class="text-end">{{ number_format($r->qty, 0, ',', '.') }}</td>
                    <td class="text-end">Rp {{ number_format($r->h_satuan, 0, ',', '.') }}</td>
                    <td class="text-end">Rp {{ number_format($r->qty * $r->h_satuan, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<small class="text-muted">Admin: {{ $nota->admin }}</small>
