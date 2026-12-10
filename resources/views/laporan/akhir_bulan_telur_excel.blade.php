@php
    $r = fn($v) => round((float) $v);
    $saldoJalan = $telur['saldo_awal'] + $telur['produksi'];
@endphp
<table>
    <tr><th>PERIODE : {{ $startDate->translatedFormat('d M') }} - {{ $currentCutoff->translatedFormat('d M Y') }} (KG)</th><th>MASUK</th><th>KELUAR</th><th>SALDO</th></tr>
    <tr><td>OPENING BAL (SALDO AWAL)</td><td>{{ $r($telur['saldo_awal']) }}</td><td></td><td>{{ $r($telur['saldo_awal']) }}</td></tr>
    <tr><td>PRODUK TELUR AYAM</td><td>{{ $r($telur['produksi']) }}</td><td></td><td>{{ $r($saldoJalan) }}</td></tr>
    <tr><td>PENJUALAN TELUR</td><td></td><td>{{ $r($telur['total_jual']) }}</td><td>{{ $r($saldoJalan - $telur['total_jual']) }}</td></tr>
    <tr><td></td><td>{{ $r($saldoJalan) }}</td><td>{{ $r($telur['total_jual']) }}</td><td></td></tr>
</table>

<table>
    <tr><th>HARGA PERJENIS RATA-RATA JUAL</th><th>KG BERSIH</th><th>RUPIAH</th><th>RP/KG</th></tr>
    @foreach($telur['penjualan'] as $row)
        @if($row->pcs > 0 && $row->n_kg == 0)
        <tr><td>TELUR {{ $row->nm_telur }} (PER PCS)</td><td>{{ $r($row->pcs) }} pcs</td><td>{{ $r($row->rp_pcs) }}</td><td>{{ $r($row->pcs > 0 ? $row->rp_pcs / $row->pcs : 0) }}/pcs</td></tr>
        @else
        <tr><td>TELUR {{ $row->nm_telur }}</td><td>{{ $r($row->kg) }}</td><td>{{ $r($row->rp) }}</td><td>{{ $r($row->kg > 0 ? $row->rp / $row->kg : 0) }}</td></tr>
        @endif
    @endforeach
    <tr><td>RATA-RATA SEMUA TELUR</td><td>{{ $r($telur['total_jual']) }}</td><td>{{ $r($telur['rp_jual']) }}</td><td>{{ $r($telur['harga_rata']) }}</td></tr>
</table>

<table>
    <tr><th>HPP &amp; MODAL TELUR (PRODUKSI {{ $r($telur['produksi']) }} KG)</th><th>RUPIAH</th><th>RP/KG</th></tr>
    <tr><td>HPP TELUR (PAKAN, OBAT, AYAM, RAK, TALI)</td><td>{{ $r($telur['hpp']) }}</td><td>{{ $r($telur['hpp_kg']) }}</td></tr>
    <tr><td>BIAYA OPERASIONAL</td><td>{{ $r($telur['operasional']) }}</td><td>{{ $r($telur['modal_kg'] - $telur['hpp_kg']) }}</td></tr>
    <tr><td>PENYUSUTAN AKTIVA</td><td>{{ $r($telur['penyusutan']) }}</td><td>{{ $r($telur['modal_kg_susut'] - $telur['modal_kg']) }}</td></tr>
    <tr><td>MODAL SESUDAH PENYUSUTAN</td><td>{{ $r($telur['biaya'] + $telur['penyusutan']) }}</td><td>{{ $r($telur['modal_kg_susut']) }}</td></tr>
</table>
