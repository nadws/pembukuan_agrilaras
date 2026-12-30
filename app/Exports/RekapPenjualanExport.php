<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Export tabel penjualan per item: header, baris data, baris TOTAL.
 *
 * @param array<int, string>        $headings  judul kolom
 * @param array<int, array<int,mixed>> $rows   baris data (urutan kolom = $headings)
 * @param int[]                     $sumCols   index kolom yang dijumlah di baris TOTAL
 * @param array<int, string>        $formats   index kolom => format angka Excel
 */
class RekapPenjualanExport implements FromArray, WithHeadings, WithEvents
{
    public function __construct(
        private array $headings,
        private array $rows,
        private array $sumCols = [],
        private array $formats = [],
    ) {}

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        $total = array_fill(0, count($this->headings), '');
        $total[0] = 'TOTAL';

        foreach ($this->sumCols as $col) {
            $total[$col] = array_sum(array_column($this->rows, $col));
        }

        return [...$this->rows, $total];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = count($this->rows) + 2; // header + data + total
                $lastCol = Coordinate::stringFromColumnIndex(count($this->headings));

                $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF29468F']],
                ]);
                $sheet->getStyle("A1:{$lastCol}{$lastRow}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);
                $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->getFont()->setBold(true);

                foreach ($this->formats as $col => $format) {
                    $letter = Coordinate::stringFromColumnIndex($col + 1);
                    $sheet->getStyle("{$letter}2:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode($format);
                }

                for ($i = 1; $i <= count($this->headings); $i++) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
                }
                $sheet->freezePane('A2');
            },
        ];
    }
}
