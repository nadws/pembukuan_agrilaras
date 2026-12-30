<x-theme.app title="{{ $title }}" table="T" sizeCard="12">
    <x-slot name="slot">
        @php
            $rp = fn ($nilai) => number_format(round($nilai), 0, ',', '.');
            $gr = fn ($nilai) => \App\Services\KartuStokPakanService::angka((float) $nilai, $satuan);
            $isi = fn ($nilai) => (float) $nilai != 0 ? $gr($nilai) : '-';
            $labelSatuan = $pakan->kategori === 'pakan' ? ['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'][$satuan] : 'Qty';
            $label = ['masuk' => 'Masuk', 'dipakai' => 'Dipakai', 'opname' => 'Opname / koreksi', 'koreksi' => 'Koreksi lama (PAKVITOPN)'];
            $parameter = fn ($tambahan = []) => array_merge(['tgl1' => $tgl1, 'tgl2' => $tgl2, 'satuan' => $satuan], $tambahan);
        @endphp
        <div class="p-3 p-md-4 bg-white rounded-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h4 class="mb-1">{{ $pakan->nm_produk }}</h4>
                    <p class="text-muted small mb-0">Klik baris "Dipakai" untuk melihat kandang dan nomor jurnal.</p>
                </div>
                <a href="{{ route('gudang-persediaan.pakan', ['satuan' => $satuan, 'kategori' => $pakan->kategori]) }}" class="link-kartu" class="btn btn-sm btn-outline-primary"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
            </div>

            <form method="GET" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="satuan" value="{{ $satuan }}">
                <div class="col-6 col-md-3">
                    <label for="tgl1" class="form-label small">Dari tanggal</label>
                    <input type="date" id="tgl1" name="tgl1" value="{{ $tgl1 }}" class="form-control" required>
                </div>
                <div class="col-6 col-md-3">
                    <label for="tgl2" class="form-label small">Sampai tanggal</label>
                    <input type="date" id="tgl2" name="tgl2" value="{{ $tgl2 }}" class="form-control" required>
                </div>
                <div class="col-md-auto"><button class="btn btn-primary">Tampilkan</button></div>
            </form>

            @if ($pakan->kategori === 'pakan')
            <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Satuan">
                @foreach (['gr' => 'Gr', 'kg' => 'Kg', 'sak' => 'Sak'] as $kode => $nama)
                    <button type="button" data-satuan="{{ $kode }}" class="btn btn-satuan {{ $satuan === $kode ? 'btn-primary' : 'btn-outline-primary' }}">{{ $nama }}</button>
                @endforeach
            </div>
            @endif

            @if ($belumDatang->isNotEmpty())
                <div class="alert alert-light border">
                    <strong>Belum datang</strong>
                    @foreach ($belumDatang as $faktur)
                        <div>
                            <a href="{{ route('transaksi.faktur-pembelian.terima', $faktur->id_faktur) }}" class="text-primary fw-semibold">{{ $faktur->no_faktur }}</a>
                            ({{ tanggal($faktur->tanggal_faktur) }}): <span class="qty-satuan" data-gr="{{ $faktur->sisa_gr }}">{{ $gr($faktur->sisa_gr) }}</span> <span class="label-satuan">{{ $labelSatuan }}</span>, Rp {{ $rp($faktur->sisa_rp) }}
                            <small class="text-muted">· klik untuk terima stok</small>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="row g-2 mb-3">
                @foreach ([['masuk', 'Masuk'], ['dipakai', 'Keluar (Dipakai)'], ['opname', 'Opname']] as [$kunci, $judul])
                    <div class="col-6 col-md-4">
                        <div class="border rounded p-2 h-100 position-relative">
                            @if ($kunci === 'opname')
                                <span class="position-absolute top-0 end-0 m-2 text-muted" title="Plus = stok naik. Minus = stok turun." data-bs-toggle="tooltip"><i class="fas fa-info-circle"></i></span>
                            @endif
                            <div class="small text-muted">{{ $judul }}</div>
                            <div class="fs-5 fw-bold"><span class="qty-satuan" data-gr="{{ $ringkasan[$kunci]['gr'] }}">{{ $gr($ringkasan[$kunci]['gr']) }}</span> <span class="small label-satuan">{{ $labelSatuan }}</span></div>
                            <div class="small text-muted">{{ $ringkasan[$kunci]['kali'] }} kali</div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle text-nowrap">
                    <thead class="table-primary">
                        <tr>
                            <th rowspan="2" class="align-middle">Tanggal</th>
                            <th rowspan="2" class="align-middle">Keterangan</th>
                            <th colspan="3" class="text-center"><span class="label-satuan">{{ $labelSatuan }}</span></th>
                            <th colspan="4" class="text-center">Rp</th>
                        </tr>
                        <tr>
                            <th class="text-end">Masuk</th>
                            <th class="text-end">Keluar</th>
                            <th class="text-end">Saldo</th>
                            <th class="text-end">Debit</th>
                            <th class="text-end">Kredit</th>
                            <th class="text-end">Saldo</th>
                            @if ($pakan->kategori === 'pakan')<th class="text-end">Saldo / Sak</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="table-light fw-bold">
                            <td>{{ tanggal($tgl1) }}</td>
                            <td>Saldo awal</td>
                            <td></td>
                            <td></td>
                            <td class="text-end qty-satuan" data-gr="{{ $awal->saldo_gr ?? 0 }}">{{ $gr($awal->saldo_gr ?? 0) }}</td>
                            <td></td>
                            <td></td>
                            <td class="text-end">{{ $rp($awal->saldo_rp ?? 0) }}</td>
                            @if ($pakan->kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($awal->saldo_rp ?? 0, $awal->saldo_gr ?? 0) }}</td>@endif
                        </tr>
                        @forelse ($baris as $row)
                            <tr>
                                <td>{{ tanggal($row->tgl) }}</td>
                                <td>
                                    @if ($row->jenis === 'dipakai')
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse"
                                            data-bs-target=".kandang-{{ $loop->index }}" aria-expanded="false">
                                            Dipakai {{ $row->kandang->count() }} kandang <i class="fas fa-chevron-down ms-1"></i>
                                        </button>
                                    @else
                                        {{ $label[$row->jenis] }}
                                        @foreach ($row->notas as $nota)
                                            @if (isset($tautan[$nota]))
                                                <a href="{{ $tautan[$nota] }}" class="small d-block text-primary">{{ $nota }}</a>
                                            @else
                                                <small class="text-muted d-block">{{ $nota }}</small>
                                            @endif
                                            @if (isset($tautanFaktur[$nota]))
                                                <a href="{{ $tautanFaktur[$nota] }}" class="small d-block text-success">Lihat faktur</a>
                                            @endif
                                        @endforeach
                                    @endif
                                </td>
                                <td class="text-end qty-satuan" data-gr="{{ $row->masuk_gr }}" data-dash>{{ $isi($row->masuk_gr) }}</td>
                                <td class="text-end qty-satuan" data-gr="{{ $row->keluar_gr }}" data-dash>{{ $isi($row->keluar_gr) }}</td>
                                <td class="text-end fw-bold qty-satuan" data-gr="{{ $row->saldo_gr }}">{{ $gr($row->saldo_gr) }}</td>
                                <td class="text-end">{{ (float) $row->debit != 0 ? $rp($row->debit) : "-" }}</td>
                                <td class="text-end">{{ (float) $row->kredit != 0 ? $rp($row->kredit) : "-" }}</td>
                                <td class="text-end fw-bold">{{ $rp($row->saldo_rp) }}</td>
                                @if ($pakan->kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($row->saldo_rp, $row->saldo_gr) }}</td>@endif
                            </tr>
                            @foreach ($row->kandang as $kandang)
                                <tr class="collapse kandang-{{ $loop->parent->index }} table-light">
                                    <td></td>
                                    <td class="ps-4">{{ $kandang->nama }}
                                        @if (isset($tautan[$kandang->jurnal]))
                                            <a href="{{ $tautan[$kandang->jurnal] }}" class="small d-block text-primary">{{ $kandang->jurnal }}</a>
                                        @else
                                            <small class="text-muted d-block">{{ $kandang->jurnal }}</small>
                                        @endif
                                        @foreach ($kandang->notas as $nota)
                                            @if (isset($tautan[$nota]))
                                                <a href="{{ $tautan[$nota] }}" class="small d-block text-primary">nota {{ $nota }}</a>
                                            @else
                                                <small class="text-muted d-block">nota {{ $nota }}</small>
                                            @endif
                                            @if (isset($tautanFaktur[$nota]))
                                                <a href="{{ $tautanFaktur[$nota] }}" class="small d-block text-success">faktur {{ $nota }}</a>
                                            @endif
                                        @endforeach
                                    </td>
                                    <td></td>
                                    <td class="text-end qty-satuan" data-gr="{{ $kandang->gr }}">{{ $gr($kandang->gr) }}</td>
                                    <td></td>
                                    <td></td>
                                    <td class="text-end">{{ $rp($kandang->rp) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada transaksi pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold table-light">
                            <td colspan="2">Total periode</td>
                            <td class="text-end qty-satuan" data-gr="{{ $baris->sum('masuk_gr') }}">{{ $gr($baris->sum('masuk_gr')) }}</td>
                            <td class="text-end qty-satuan" data-gr="{{ $baris->sum('keluar_gr') }}">{{ $gr($baris->sum('keluar_gr')) }}</td>
                            <td class="text-end qty-satuan" data-gr="{{ $akhir->saldo_gr ?? 0 }}">{{ $gr($akhir->saldo_gr ?? 0) }}</td>
                            <td class="text-end">{{ $rp($baris->sum('debit')) }}</td>
                            <td class="text-end">{{ $rp($baris->sum('kredit')) }}</td>
                            <td class="text-end">{{ $rp($akhir->saldo_rp ?? 0) }}</td>
                            @if ($pakan->kategori === 'pakan')<td class="text-end">{{ \App\Services\KartuStokPakanService::rpPerSak($akhir->saldo_rp ?? 0, $akhir->saldo_gr ?? 0) }}</td>@endif
                        </tr>
                    </tfoot>
                </table>
            </div>
            <small class="text-muted">Rp mengikuti nilai yang dijurnal (total_rp tersimpan). Saldo / Sak = saldo Rp dibagi jumlah sak saat itu.</small>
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
                        document.querySelectorAll('.qty-satuan').forEach((el) => {
                            const gr = parseFloat(el.dataset.gr);
                            el.textContent = el.hasAttribute('data-dash') && gr == 0 ? '-' : fmt(gr, s);
                        });
                        document.querySelectorAll('.label-satuan').forEach((el) => el.textContent = LABEL[s]);
                        document.querySelectorAll('.link-kartu').forEach((a) => { const u = new URL(a.href); u.searchParams.set('satuan', s); a.href = u; });
                        document.querySelectorAll('input[name="satuan"]').forEach((i) => i.value = s);
                    }));
                })();
            </script>
        </div>
    </x-slot>
</x-theme.app>
