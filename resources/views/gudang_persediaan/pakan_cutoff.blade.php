<x-theme.app title="{{ $title }}" table="T" sizeCard="12">
    <x-slot name="slot">
        @php
            $rp = fn ($nilai) => number_format(round((float) $nilai), 0, ',', '.');
            $nama = ['pakan' => 'Pakan (110403)', 'obat' => 'Vitamin/Obat (110404)'];
            $in = fn ($key, $id, $default = '') => (isset($input[$key][$id]) && $input[$key][$id] !== '') ? $input[$key][$id] : $default;
        @endphp
        <div class="p-3 p-md-4 bg-white rounded-3">
            <a href="{{ route('gudang-persediaan.pakan') }}" class="btn btn-sm btn-outline-primary mb-3">Kembali</a>
            <h4 class="mb-1">Cut Off Stok</h4>
            <p class="text-muted small mb-3">Isi stok fisik per tanggal cut off. Stok dan rupiah mulai tanggal itu mengikuti angka ini. Selisih ke neraca dijurnal sehari sesudahnya.</p>

            @if (session('success'))
                <div class="alert alert-success small">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger small">
                    @foreach ($errors->all() as $pesan)
                        <div>{{ $pesan }}</div>
                    @endforeach
                </div>
            @endif
            @if ($sudahAda)
                <div class="alert alert-warning small">Sudah ada cut off di {{ $tanggal }}. Angka ini hanya untuk dilihat.</div>
            @endif

            <form method="GET" action="{{ route('gudang-persediaan.pakan.cutoff') }}" id="form-cutoff">
                @if ($semua)
                    <input type="hidden" name="semua" value="1">
                @endif
                <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
                    <div>
                        <label class="form-label small mb-1" for="tanggal">Tanggal cut off</label>
                        <input type="date" id="tanggal" name="tanggal" value="{{ $tanggal }}" class="form-control form-control-sm">
                    </div>
                    <button name="hitung" value="1" class="btn btn-sm btn-primary">Hitung</button>
                </div>

                <input type="search" id="cari-produk" class="form-control form-control-sm mb-2" placeholder="Cari nama produk..." autocomplete="off" style="max-width: 360px">
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle" id="tabel-cutoff">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th>Fisik (satuan produk)</th>
                                <th class="text-end">Harga</th>
                                <th class="text-end">Nilai baru (Rp)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($produk as $p)
                                @php
                                    $baris = $hitung ? collect($hitung->baris)->firstWhere('id_produk', $p->id_produk) : null;
                                @endphp
                                <tr data-nama="{{ strtolower($p->nm_produk) }}">
                                    <td>{{ $p->nm_produk }} <span class="text-muted small">{{ $p->kategori === 'pakan' ? 'pakan' : 'obat' }}</span></td>
                                    <td>
                                        <div class="input-group input-group-sm">
                                            <input type="number" min="0" step="0.01" name="qty[{{ $p->id_produk }}]" value="{{ $in('qty', $p->id_produk) }}" class="form-control" placeholder="qty">
                                            <span class="input-group-text">{{ $p->kategori === 'pakan' ? 'gr' : ($p->satuan ?: '?') }}</span>
                                        </div>
                                        @if ($p->kategori === 'pakan')
                                            <div class="form-text small">1 sak = 50.000 gr</div>
                                        @endif
                                    </td>
                                    <td>
                                        @php $awal = $hargaAwal[$p->id_produk] ?? null; @endphp
                                        <input type="number" min="0" step="0.01" name="harga[{{ $p->id_produk }}]" value="{{ $in('harga', $p->id_produk, $awal['harga'] ?? '') }}" class="form-control form-control-sm text-end" @readonly(($awal['harga'] ?? 0) > 0) placeholder="{{ $p->kategori === 'pakan' ? 'Rp/sak' : 'Rp/'.($p->satuan ?: 'satuan') }}">
                                        @if (! empty($awal['sumber']))
                                            <div class="form-text small">Dari pembelian {{ $awal['sumber'] }}</div>
                                        @elseif (($awal['harga'] ?? 0) <= 0)
                                            <div class="form-text small text-danger">Belum ada pembelian. Isi harga manual.</div>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $baris ? $rp($baris->nilai) : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-muted small">
                    Produk yang tidak diisi dianggap habis (0). Sisa Rp produk yang qty-nya 0 ikut dinolkan otomatis lewat koreksi.
                    @if ($semua)
                        <a href="{{ route('gudang-persediaan.pakan.cutoff', ['tanggal' => $tanggal]) }}">Hanya yang ada stok</a>
                    @else
                        <a href="{{ route('gudang-persediaan.pakan.cutoff', ['tanggal' => $tanggal, 'semua' => 1]) }}">Tampilkan semua produk</a>
                    @endif
                </p>
            </form>

            <script>
                (() => {
                    const cari = document.getElementById('cari-produk');
                    cari?.addEventListener('input', () => {
                        const kata = cari.value.trim().toLowerCase();
                        document.querySelectorAll('#tabel-cutoff tbody tr').forEach((tr) => {
                            tr.style.display = !kata || tr.dataset.nama.includes(kata) ? '' : 'none';
                        });
                    });
                })();
            </script>

            @if ($hitung)
                <h5 class="mt-4">Hasil hitungan</h5>
                <div class="table-responsive" style="max-width: 760px">
                    <table class="table table-sm">
                        <thead>
                            <tr><th>Akun</th><th class="text-end">Neraca</th><th class="text-end">Belum datang</th><th class="text-end">Fisik × harga</th><th class="text-end">Koreksi</th></tr>
                        </thead>
                        <tbody>
                            @foreach (['pakan', 'obat'] as $grup)
                                <tr>
                                    <td>{{ $nama[$grup] }}</td>
                                    <td class="text-end">{{ $rp($hitung->neraca[$grup]) }}</td>
                                    <td class="text-end">{{ $rp($hitung->belum[$grup]) }}</td>
                                    <td class="text-end">{{ $rp($hitung->nilai[$grup]) }}</td>
                                    <td class="text-end fw-bold">{{ $rp($hitung->koreksi[$grup]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted">Koreksi positif = persediaan berkurang. Jurnal bertanggal {{ \Carbon\Carbon::parse($tanggal)->addDay()->format('d/m/Y') }}.</p>

                <form method="POST" action="{{ route('gudang-persediaan.pakan.cutoff.store') }}" class="mt-3">
                    @csrf
                    <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                    @foreach ($input as $kunci => $nilai)
                        @if (in_array($kunci, ['gr', 'qty', 'harga'], true) && is_array($nilai))
                            @foreach ($nilai as $idProduk => $isi)
                                <input type="hidden" name="{{ $kunci }}[{{ $idProduk }}]" value="{{ $isi }}">
                            @endforeach
                        @endif
                    @endforeach
                    <datalist id="daftar-akun">
                        @foreach ($akun as $a)
                            <option value="{{ $a->kode_perkiraan }} {{ $a->nama }}"></option>
                        @endforeach
                    </datalist>
                    <div class="row g-2 mb-3" style="max-width: 760px">
                        @foreach (['pakan', 'obat'] as $grup)
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Akun lawan {{ $nama[$grup] }} (sesuai keputusan akuntan)</label>
                                <input type="text" name="akun_lawan_teks[{{ $grup }}]" list="daftar-akun" value="{{ $input['akun_lawan_teks'][$grup] ?? '' }}" class="form-control form-control-sm" placeholder="Ketik kode atau nama akun" autocomplete="off">
                            </div>
                        @endforeach
                    </div>
                    <button class="btn btn-success" @disabled($sudahAda)>Simpan cut off</button>
                </form>
            @endif

            @if ($ringkasan)
                <div class="card card-body bg-light small mt-4" style="max-width: 760px">
                    <div class="fw-bold mb-2">Ringkasan cut off {{ $ringkasan['tanggal'] }}</div>
                    <div>Disimpan {{ \Carbon\Carbon::parse($ringkasan['disimpan'])->format('d/m/Y H:i') }} oleh {{ $ringkasan['admin'] }}</div>
                    <div>Jurnal koreksi {{ $ringkasan['jurnal'] }} tanggal {{ \Carbon\Carbon::parse($ringkasan['tanggal_jurnal'])->format('d/m/Y') }}</div>
                    @foreach ($ringkasan['akun'] as $grup => $a)
                        <hr class="my-2">
                        <div class="fw-bold">{{ $nama[$grup] }}</div>
                        <div>Neraca sebelum cut off: Rp {{ $rp($a['neraca']) }}</div>
                        <div>Belum datang (faktur belum diterima): Rp {{ $rp($a['belum']) }}</div>
                        <div>Fisik × harga: Rp {{ $rp($a['nilai']) }}</div>
                        <div>Koreksi: Rp {{ $rp($a['koreksi']) }} {{ $a['koreksi'] >= 0 ? '(persediaan berkurang)' : '(persediaan bertambah)' }}</div>
                        <div>Akun lawan: {{ $a['lawan'] ?? '-' }}</div>
                    @endforeach
                </div>
            @endif

            @if ($tersimpan->isNotEmpty())
                <h5 class="mt-4">Hasil cut off {{ $tanggal }} (tersimpan)</h5>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr><th>Produk</th><th class="text-end">Sistem (qty)</th><th class="text-end">Sistem (Rp)</th><th class="text-end">Fisik (qty)</th><th class="text-end">Fisik (Rp)</th><th class="text-end">Selisih (Rp)</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($tersimpan as $t)
                                <tr>
                                    <td>{{ $t->nm_produk }}</td>
                                    <td class="text-end">{{ number_format($t->sistem_qty, 2, ',', '.') }}</td>
                                    <td class="text-end">{{ $rp($t->sistem_rp) }}</td>
                                    <td class="text-end">{{ number_format($t->qty_gr, 2, ',', '.') }}</td>
                                    <td class="text-end">{{ $rp($t->nilai) }}</td>
                                    <td class="text-end">{{ $rp($t->sistem_rp - $t->nilai) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($terakhir === $tanggal)
                <form method="POST" action="{{ route('gudang-persediaan.pakan.cutoff.batal') }}" class="mt-4" onsubmit="return confirm('Batalkan cut off ini?')">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                    <button class="btn btn-sm btn-outline-danger">Batalkan cut off {{ $tanggal }}</button>
                </form>
            @endif
        </div>
    </x-slot>
</x-theme.app>
