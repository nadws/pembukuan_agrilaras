<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

/** Tabel polos seperti Sheet2 ALD.xlsx: tanpa warna, tanpa tanda, sel kosong = tidak berlaku. */
class PopulasiAyamExport implements FromArray
{
    public function __construct(private array $periode, private array $rows, private array $total)
    {
    }

    public function array(): array
    {
        $tahun = ['KANDANG'];
        $bulan = [''];
        $lastYear = null;
        foreach ($this->periode as $p) {
            $tahun[] = $p->year !== $lastYear ? $p->year : '';
            $bulan[] = strtoupper($p->translatedFormat('M'));
            $lastYear = $p->year;
        }

        $data = [$tahun, $bulan];
        foreach ($this->rows as $row) {
            $line = [$row['kandang']->nm_kandang];
            foreach ($row['sel'] as $sel) {
                $line[] = $sel ? $sel['nilai'] : null;
            }
            $data[] = $line;
        }
        $data[] = array_merge(['TOTAL'], $this->total);

        return $data;
    }
}
