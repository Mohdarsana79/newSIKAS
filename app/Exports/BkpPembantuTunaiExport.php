<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class BkpPembantuTunaiExport implements FromView, ShouldAutoSize, WithTitle
{
    protected $reportData;

    protected string $sumberDana;

    public function __construct($reportData, string $sumberDana = 'BOSP Reguler')
    {
        $this->reportData = $reportData;
        $this->sumberDana = $sumberDana;
    }

    public function view(): View
    {
        return view('laporan.bkp_pembantu_tunai_excel', [
            'reportData' => $this->reportData,
            'sumberDana' => $this->sumberDana,
        ]);
    }

    public function title(): string
    {
        return 'BKP Pembantu Tunai';
    }
}
