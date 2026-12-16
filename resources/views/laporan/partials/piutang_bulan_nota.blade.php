@php $fmt = fn($value) => 'Rp ' . number_format((float) $value, 0, ',', '.'); @endphp
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Bulan Nota</th>
                                <th class="text-end">Jumlah Nota</th>
                                <th class="text-end">Nilai Nota</th>
                                <th class="text-end">Dibayar s.d. {{ $cutoff->format('d/m/Y') }}</th>
                                <th class="text-end">Sisa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($buckets as $i => $b)
                                <tr>
                                    <td>{{ $b['label'] }}</td>
                                    <td class="text-end">
                                        @if($b['notas']->count())
                                            <a href="#" class="text-decoration-none" data-bs-toggle="collapse" data-bs-target="#{{ $prefix }}Nota{{ $i }}">{{ $b['jumlah'] }} <i class="fas fa-chevron-down small"></i></a>
                                        @else
                                            {{ $b['jumlah'] }}
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $fmt($b['nilai']) }}</td>
                                    <td class="text-end">{{ $fmt($b['dibayar']) }}</td>
                                    <td class="text-end fw-bold">{{ $fmt($b['sisa']) }}</td>
                                </tr>
                                @if($b['notas']->count())
                                    <tr class="collapse" id="{{ $prefix }}Nota{{ $i }}">
                                        <td colspan="5" class="bg-light">
                                            <div class="table-responsive" style="max-height: 420px;">
                                                <table class="table table-sm mb-0">
                                                    <thead><tr><th>Tgl Nota</th><th>Jenis</th><th>No Nota</th><th>Pelanggan</th><th class="text-end">Nilai</th><th>Riwayat Pembayaran</th><th class="text-end">Sisa s.d. {{ $cutoff->format('d/m/Y') }}</th></tr></thead>
                                                    <tbody>
                                                        @foreach($b['notas'] as $nota)
                                                            <tr>
                                                                <td>{{ \Carbon\Carbon::parse($nota->tgl)->format('d/m/Y') }}</td>
                                                                <td class="text-capitalize">{{ $nota->jenis }}</td>
                                                                <td><a href="{{ route('transaksi.piutang.index', ['jenis' => $nota->jenis, 'cari' => $nota->jenis === 'umum' ? substr($nota->no_nota, 3) : $nota->no_nota, 'tanggal_awal' => $cutoff->copy()->subYears(1)->toDateString(), 'tanggal_akhir' => $cutoff->toDateString()]) }}" target="_blank">{{ $nota->no_nota }}</a></td>
                                                                <td>{{ $nota->nm_customer }}</td>
                                                                <td class="text-end">{{ $fmt($nota->nilai) }}</td>
                                                                <td class="small">
                                                                    @forelse($nota->pembayaran as $p)
                                                                        <div class="{{ $p['sesudah'] ? 'text-muted' : '' }}">{{ \Carbon\Carbon::parse($p['tgl'])->format('d/m/Y') }} · {{ $fmt($p['nilai']) }}{{ $p['sesudah'] ? ' (sesudah filter)' : '' }}</div>
                                                                    @empty
                                                                        @if($nota->sisa <= 0.005 && $nota->dibayar > 0)
                                                                            <span class="text-muted">lunas, tanpa catatan pembayaran</span>
                                                                        @else
                                                                            <span class="text-muted">belum dibayar</span>
                                                                        @endif
                                                                    @endforelse
                                                                </td>
                                                                <td class="text-end fw-semibold">{{ $fmt($nota->sisa) }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                        </tbody>
                    </table>
                </div>
