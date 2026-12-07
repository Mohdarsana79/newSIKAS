<?php

namespace App\Exports\Pbd;

use App\Models\PbdPlan;
use App\Models\SekolahProfile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class PbdArkasSheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    protected int $dataCount = 0;

    public function __construct(
        protected PbdPlan $plan,
        protected ?SekolahProfile $sekolah = null,
        protected string $uraianMode = 'arkas',
    ) {}

    public function title(): string
    {
        return '3. LEMBAR KERJA ARKAS';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 30,
            'C' => 34,
            'D' => 32,
            'E' => 34,
            'F' => 18,
            'G' => 11,
            'H' => 14,
            'I' => 16,
            'J' => 18,
        ];
    }

    public function array(): array
    {
        $namaSatuan = $this->plan->nama_satuan ?: ($this->sekolah?->nama_sekolah ?? '-');
        $npsn = $this->plan->npsn ?: ($this->sekolah?->npsn ?? '-');

        $rows = [
            ["LEMBAR KERJA RANCANGAN ARKAS TAHUN {$this->plan->tahun_perencanaan}"],
            ["Satuan Pendidikan: {$namaSatuan} (NPSN: {$npsn}) | Sumber Dana: {$this->plan->sumber_dana_acuan}"],
            [''],
            [
                'No',
                'Kegiatan Benahi',
                'Penjelasan Implementasi Kegiatan',
                'Kegiatan ARKAS',
                $this->uraianMode === 'sikas' ? 'Uraian Kegiatan (SIKAS)' : 'Uraian Kegiatan ARKAS (SSH)',
                'Bulan Dianggarkan',
                'Jumlah',
                'Satuan',
                'Harga Satuan',
                'Total',
            ],
        ];

        $items = $this->plan->arkasItems()->orderBy('urutan')->orderBy('id')->get();
        $this->dataCount = $items->count();

        foreach ($items as $idx => $item) {
            $excelRow = 5 + $idx;
            $kegiatanLabel = $item->kegiatan_arkas;
            if ($item->kode_kegiatan_ref) {
                $kegiatanLabel = "[{$item->kode_kegiatan_ref}] {$kegiatanLabel}";
            }

            $uraianLabel = $this->uraianMode === 'sikas'
                ? $item->formattedUraianSikas()
                : $item->formattedUraianArkas();

            $rows[] = [
                $idx + 1,
                $item->kegiatan_benahi,
                $item->penjelasan_implementasi,
                $kegiatanLabel,
                $uraianLabel,
                $item->bulan_dianggarkan,
                $item->jumlah,
                $item->satuan,
                $item->harga_satuan,
                "=G{$excelRow}*I{$excelRow}",
            ];
        }

        if ($this->dataCount > 0) {
            $lastRow = 4 + $this->dataCount;
            $rows[] = [
                'TOTAL RANCANGAN ANGGARAN ARKAS',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                "=SUM(J5:J{$lastRow})",
            ];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->mergeCells('A1:J1');
                $sheet->mergeCells('A2:J2');

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

                $sheet->getStyle('A4:J4')->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);

                if ($this->dataCount > 0) {
                    $lastDataRow = 4 + $this->dataCount;
                    $totalRow = $lastDataRow + 1;

                    $sheet->getStyle("A5:J{$lastDataRow}")->applyFromArray([
                        'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    ]);
                    $sheet->getStyle("A5:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("F5:F{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("H5:H{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("I5:J{$totalRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);

                    $sheet->mergeCells("A{$totalRow}:I{$totalRow}");
                    $sheet->getStyle("A{$totalRow}:J{$totalRow}")->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    ]);
                    $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            },
        ];
    }
}
