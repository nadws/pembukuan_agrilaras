@php
    $r = fn($v) => round((float) $v);
    $saldoJalan = $telur['saldo_awal'] + $telur['produksi'];
    $piutangBerjalan = $telur['piutang_awal'];
@endphp
<table>
    <tr><th>PERIODE : {{ $startDate->translatedFormat('d M') }} - {{ $currentCutoff->translatedFormat('d M Y') }} (KG)</th><th>MASUK</th><th>KELUAR</th><th>SALDO</th></tr>
    <tr><td>OPENING BAL (SALDO AWAL)</td><td>{{ $r($telur['saldo_awal']) }}</td><td></td><td>{{ $r($telur['saldo_awal']) }}</td></tr>
    <tr><td>PRODUK TELUR AYAM</td><td>{{ $r($telur['produksi']) }}</td><td></td><td>{{ $r($saldoJalan) }}</td></tr>
    <tr><td>PENJUALAN TELUR</td><td></td><td>{{ $r($telur['total_jual']) }}</td><td>{{ $r($saldoJalan - $telur['total_jual']) }}</td></tr>
    <tr><td></td><td>{{ $r($saldoJalan) }}</td><td>{{ $r($telur['total_jual']) }}</td><td></td></tr>
    <tr><td>PENJUALAN BULAN INI</td><td></td><td></td><td></td></tr>
    @foreach($telur['penjualan'] as $row)
        <tr><td>JUAL TELUR {{ $row->nm_telur }}</td><td></td><td>{{ $r($row->kg) }}</td><td></td></tr>
    @endforeach
    <tr><td></td><td></td><td>{{ $r($telur['total_jual']) }}</td><td></td></tr>
    <tr><td>PENYESUAIAN STOK (OPNAME/KOREKSI)</td><td></td><td></td><td>{{ $r($telur['penyesuaian']) }}</td></tr>
    <tr><td>CLOSING BAL (SALDO AKHIR)</td><td></td><td></td><td>{{ $r($telur['saldo_akhir']) }}</td></tr>
    @forelse($telur['tunai'] as $row)
        <tr><td>PENJUALAN TUNAI → {{ $row->nama }}</td><td></td><td>{{ $r($row->total) }}</td><td></td></tr>
    @empty
        <tr><td>PENJUALAN TUNAI (CASH/BANK)</td><td></td><td>0</td><td></td></tr>
    @endforelse
    <tr><td>PENJUALAN A/R (PIUTANG) BULAN INI</td><td></td><td>{{ $r($telur['piutang']) }}</td><td></td></tr>
    <tr><td>TOTAL PENJUALAN CASH/BANK/A/R</td><td></td><td>{{ $r($telur['total_penjualan']) }}</td><td></td></tr>
    @foreach($telur['penerimaan'] as $row)
        <tr><td>PENERIMAAN A/R → {{ $row->nama }}</td><td></td><td>{{ $r($row->total) }}</td><td></td></tr>
    @endforeach
    <tr><td>TOTAL PENERIMAAN A/R (PELUNASAN PIUTANG)</td><td></td><td>{{ $r($telur['penerimaan_piutang']) }}</td><td></td></tr>
    <tr><td>TOTAL CASH IN FLOW</td><td></td><td>{{ $r($telur['cash_in_flow']) }}</td><td></td></tr>
</table>

<table>
    <tr><th>REKONSILIASI PIUTANG (SESUAI CARD)</th><th>MASUK</th><th>KELUAR</th><th>SALDO</th></tr>
    <tr><td>SALDO PIUTANG AWAL (CARD) s.d. {{ $previousCutoff->translatedFormat('d F Y') }}</td><td></td><td></td><td>{{ $r($piutangBerjalan) }}</td></tr>
    <tr><td>+ PIUTANG TELUR BULAN INI</td><td>{{ $r($telur['piutang']) }}</td><td></td><td>{{ $r($piutangBerjalan += $telur['piutang']) }}</td></tr>
    <tr><td>+ PIUTANG AYAM, UMUM &amp; LAINNYA</td><td>{{ $r($telur['piutang_lain']) }}</td><td></td><td>{{ $r($piutangBerjalan += $telur['piutang_lain']) }}</td></tr>
    <tr><td>− PELUNASAN PIUTANG TELUR</td><td></td><td>{{ $r($telur['pelunasan_piutang']) }}</td><td>{{ $r($piutangBerjalan -= $telur['pelunasan_piutang']) }}</td></tr>
    <tr><td>SALDO PIUTANG AKHIR (CARD) s.d. {{ $currentCutoff->translatedFormat('d F Y') }}</td><td></td><td></td><td>{{ $r($telur['piutang_akhir']) }}</td></tr>
    <tr><td>CEK</td><td></td><td></td><td>{{ round($piutangBerjalan - $telur['piutang_akhir']) == 0 ? 'cocok' : 'selisih '.round($piutangBerjalan - $telur['piutang_akhir']) }}</td></tr>
</table>

<table>
    <tr><th>HARGA PERJENIS RATA-RATA JUAL</th><th>KG BERSIH</th><th>RUPIAH</th><th>RP/KG</th></tr>
    @foreach($telur['penjualan'] as $row)
        @if($row->pcs > 0 && $row->n_kg == 0)
        <tr><td>TELUR {{ $row->nm_telur }} (PER PCS)</td><td>{{ $r($row->pcs) }} pcs</td><td>{{ $r($row->rp_pcs) }}</td><td>{{ $r($row->rp_pcs / $row->pcs) }}/pcs</td></tr>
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
