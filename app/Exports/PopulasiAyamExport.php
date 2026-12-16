<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

/** Tabel polos seperti Sheet2 ALD.xlsx: tanpa warna, tanpa tanda, sel kosong = tidak berlaku. */
class PopulasiAyamExport implements FromArray
{
    private const JENIS = ['mati' => 'Mati (-)', 'jual' => 'Jual (-)', 'afkir' => 'Afkir (-)', 'masuk' => 'Ayam baru masuk (+)', 'sisa' => 'Sisa (=)'];

    public function __construct(private array $periode, private array $rows, private array $total)
    {
    }

    public function array(): array
    {
        $tahun = ['KANDANG', 'JENIS', 'AWAL'];
        $bulan = ['', '', ''];
        $lastYear = null;
        foreach ($this->periode as $p) {
            $tahun[] = $p->year !== $lastYear ? $p->year : '';
            $bulan[] = strtoupper($p->translatedFormat('M'));
            $lastYear = $p->year;
        }
        $tahun[] = 'TOTAL PERIODE';
        $bulan[] = '';

        $data = [$tahun, $bulan];
        foreach ($this->rows as $row) {
            foreach (self::JENIS as $jenis => $label) {
                $line = [$row['kandang']->nm_kandang, $label, $jenis === 'sisa' ? $row['awal'] : null];
                $vals = [];
                foreach ($row['sel'] as $sel) {
                    $vals[] = $sel ? ($jenis === 'sisa' ? $sel['nilai'] : $sel[$jenis]) : null;
                }
                $data[] = array_merge($line, $vals, [$this->totalPeriode($jenis, $vals)]);
            }
        }
        foreach (self::JENIS as $jenis => $label) {
            $data[] = array_merge(
                ['TOTAL', $label, $jenis === 'sisa' ? array_sum(array_column($this->rows, 'awal')) : null],
                $this->total[$jenis],
                [$this->totalPeriode($jenis, $this->total[$jenis])]
            );
        }

        return $this->angkaNol($data);
    }

    /** Excel membuang sel angka 0 (integer) jadi kosong; ditulis sebagai "0" supaya tetap angka. */
    private function angkaNol(array $data): array
    {
        return array_map(fn ($baris) => array_map(fn ($c) => (is_int($c) || is_float($c)) && $c == 0 ? '0' : $c, $baris), $data);
    }

    /** Sisa = nilai bulan terakhir; mati/jual/afkir = jumlah selama periode. */
    private function totalPeriode(string $jenis, array $vals): ?float
    {
        $nilai = array_values(array_filter($vals, fn ($v) => $v !== null));

        return $jenis === 'sisa' ? ($nilai ? end($nilai) : null) : array_sum($nilai);
    }
}
