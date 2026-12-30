<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PenjualanTelurExport implements FromArray, WithHeadings, WithEvents
{
    /** @param array<int, array<string, mixed>> $rows baris per item invoice_telur */
    public function __construct(private array $rows) {}

    public function headings(): array
    {
        return ['No Nota', 'Tanggal', 'Customer', 'Customer 2', 'Tipe', 'Status', 'Produk', 'Pcs', 'Kg', 'Harga Satuan', 'Total Rp'];
    }

    public function array(): array
    {
        $data = [];
        $pcs = $kg = $total = 0;

        foreach ($this->rows as $r) {
            $pcs += (float) $r['pcs'];
            $kg += (float) $r['kg_jual'];
            $total += (float) $r['total_rp'];

            $data[] = [
                $r['no_nota'],
                $r['tgl'],
                $r['nm_customer'] ?? '-',
                $r['nm_customer2'] ?? '-',
                strtoupper((string) $r['tipe']),
                $r['status'] === 'unpaid' ? 'Belum Lunas' : 'Lunas',
                $r['nm_telur'] ?? '-',
                (float) $r['pcs'],
                (float) $r['kg_jual'],
                (float) $r['rp_satuan'],
                (float) $r['total_rp'],
            ];
        }

        // baris TOTAL: sama dengan kartu total di halaman index
        $data[] = ['', '', '', '', '', '', 'TOTAL', $pcs, $kg, '', $total];

        return $data;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = count($this->rows) + 2; // header + data + total
                $lastCol = 'K';

                $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF29468F']],
                ]);
                $sheet->getStyle("A1:{$lastCol}{$last}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);
                $sheet->getStyle("A{$last}:{$lastCol}{$last}")->getFont()->setBold(true);
                $sheet->getStyle("H2:I{$last}")->getNumberFormat()->setFormatCode('#,##0.##');
                $sheet->getStyle("J2:K{$last}")->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle("B2:B" . ($last - 1))->getNumberFormat()->setFormatCode('yyyy-mm-dd');
                foreach (range('A', $lastCol) as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
                $sheet->freezePane('A2');
            },
        ];
    }
}
