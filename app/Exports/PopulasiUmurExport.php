<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

/** Tabel polos untuk laporan umur: tahun dan bulan diulang di tiap baris supaya bisa difilter. */
class PopulasiUmurExport implements FromArray
{
    private const JENIS = ['mati' => 'Mati (-)', 'jual' => 'Jual (-)', 'afkir' => 'Afkir (-)', 'masuk' => 'Ayam baru masuk (+)', 'sisa' => 'Sisa (=)'];

    public function __construct(private array $periode, private array $ringkasan, private array $umur)
    {
    }

    public function array(): array
    {
        $data = [array_merge(['TAHUN', 'BULAN', 'JENIS'], array_map(fn ($u) => $u[0], $this->umur), ['TOTAL'])];
        $awal = $this->ringkasan['awal'][0];
        $data[] = array_merge(['AWAL', '', 'Awal'], $awal, [array_sum($awal)]);
        foreach ($this->periode as $i => $p) {
            foreach (self::JENIS as $jenis => $label) {
                $vals = $this->ringkasan[$jenis][$i];
                $data[] = array_merge(
                    [$p->year, strtoupper($p->translatedFormat('M')), $label],
                    $vals,
                    [array_sum($vals)]
                );
            }
        }

        return array_map(fn ($baris) => array_map(fn ($c) => (is_int($c) || is_float($c)) && $c == 0 ? '0' : $c, $baris), $data);
    }
}
