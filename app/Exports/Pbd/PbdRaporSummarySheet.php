<?php

namespace App\Exports\Pbd;

use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PbdRaporSummarySheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    /** @var array<int, array{level: string, has_label: bool}> */
    protected array $rowStates = [];

    public function __construct(protected PbdPlan $plan) {}

    public function title(): string
    {
        return '1. RINGKASAN RAPOR';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 11,
            'B' => 42,
            'C' => 26,
            'D' => 16,
            'E' => 42,
            'F' => 22,
            'G' => 16,
            'H' => 26,
            'I' => 26,
            'J' => 24,
        ];
    }

    public function array(): array
    {
        $tahunRapor = $this->plan->tahun_rapor;
        $tahunLalu = $tahunRapor - 1;

        $rows = [
            ["LAPORAN RAPOR PENDIDIKAN TAHUN {$tahunRapor} (ACUAN PERENCANAAN {$this->plan->tahun_perencanaan})"],
            ['Satuan Pendidikan: '.($this->plan->nama_satuan ?? '-').' | NPSN: '.($this->plan->npsn ?? '-')],
            [
                'No',
                'Indikator',
                'Capaian',
                "Skor Rapor {$tahunRapor}",
                'Definisi Capaian',
                "Perubahan Skor dari Tahun {$tahunLalu}",
                "Skor Rapor {$tahunLalu}",
                'Peringkat di Kab/Kota',
                'Peringkat secara Nasional',
                'Sumber Data',
            ],
        ];

        $this->rowStates = [];
        $indicators = $this->plan->indicators()->orderBy('urutan')->get();

        foreach ($indicators as $ind) {
            $indikatorText = $ind->deskripsi_indikator
                ? $ind->nama_indikator."\n".$ind->deskripsi_indikator
                : $ind->nama_indikator;

            $rows[] = [
                $ind->kode_indikator ?? '',
                $indikatorText,
                $ind->capaian_label ?? '',
                $ind->skor_sekarang ?? '',
                $ind->definisi_capaian ?? '',
                $ind->perubahan_skor_label ?? '',
                $ind->skor_tahun_lalu ?? '',
                $ind->peringkat_kab_kota ?? '',
                $ind->peringkat_nasional ?? '',
                $ind->sumber_data ?? '',
            ];
            $this->rowStates[] = [
                'level' => $ind->capaian_level,
                'has_label' => ! empty($ind->capaian_label),
            ];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(3, 3 + count($this->rowStates));

                $sheet->mergeCells('A1:J1');
                $sheet->mergeCells('A2:J2');

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
                $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);

                $sheet->getStyle('A3:J3')->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);

                if ($lastRow > 3) {
                    $sheet->getStyle("A4:J{$lastRow}")->applyFromArray([
                        'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    ]);

                    foreach ($this->rowStates as $idx => $state) {
                        if (! $state['has_label']) {
                            continue;
                        }
                        $rowNum = 4 + $idx;
                        $fill = match ($state['level']) {
                            PbdRaporIndicator::CAPAIAN_BELUM_MEMADAI => 'FFFDE8D7',
                            PbdRaporIndicator::CAPAIAN_KURANG => 'FFEED0D3',
                            PbdRaporIndicator::CAPAIAN_SEDANG => 'FFEED1A0',
                            PbdRaporIndicator::CAPAIAN_BAIK => 'FFCEE0D6',
                            default => null,
                        };
                        if ($fill !== null) {
                            $sheet->getStyle("C{$rowNum}")->getFill()
                                ->setFillType(Fill::FILL_SOLID)
                                ->getStartColor()->setARGB($fill);
                        }
                    }
                }
            },
        ];
    }
}
