<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

/** Tabel polos seperti Sheet2 ALD.xlsx: tanpa warna, tanpa tanda, sel kosong = tidak berlaku. */
class PopulasiAyamExport implements FromArray
{
    private const JENIS = ['sisa' => 'Sisa', 'mati' => 'Mati', 'jual' => 'Jual', 'afkir' => 'Afkir'];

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

        $data = [$tahun, $bulan];
        foreach ($this->rows as $row) {
            foreach (self::JENIS as $jenis => $label) {
                $line = [$jenis === 'sisa' ? $row['kandang']->nm_kandang : '', $label, $jenis === 'sisa' ? $row['awal'] : null];
                foreach ($row['sel'] as $sel) {
                    $line[] = $sel ? ($jenis === 'sisa' ? $sel['nilai'] : $sel[$jenis]) : null;
                }
                $data[] = $line;
            }
        }
        foreach (self::JENIS as $jenis => $label) {
            $data[] = array_merge(['TOTAL', $label, $jenis === 'sisa' ? array_sum(array_column($this->rows, 'awal')) : null], $this->total[$jenis]);
        }

        return $data;
    }
}
