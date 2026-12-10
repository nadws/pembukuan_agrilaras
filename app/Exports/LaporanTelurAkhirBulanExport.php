<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithTitle;

class LaporanTelurAkhirBulanExport implements FromView, WithTitle
{
    public function __construct(private array $data, private ?string $judul = null) {}

    public function view(): View
    {
        return view('laporan.akhir_bulan_telur_excel', $this->data);
    }

    public function title(): string
    {
        return $this->judul ?? 'HPP Telur';
    }
}
