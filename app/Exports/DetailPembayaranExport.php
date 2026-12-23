<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class DetailPembayaranExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithTitle
{
    private const HEADER_ROW = 7;

    private int $recipientCount = 0;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(protected array $payload)
    {
        $this->recipientCount = count($this->payload['recipients'] ?? []);
    }

    public function title(): string
    {
        return 'Detail Pembayaran';
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'G' => '#,##0',
            'H' => '#,##0',
            'I' => '#,##0',
            'J' => '#,##0',
            'K' => '#,##0',
            'L' => '#,##0',
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        $anggaran = $this->payload['anggaran'] ?? [];
        $filters = $this->payload['filters'] ?? [];
        $recipients = $this->payload['recipients'] ?? [];
        $summary = $this->payload['summary'] ?? [];

        $tahap = $filters['tahap'] ?? 1;
        $bulan = $filters['bulan'] ?? 'Semua';
        $isPerubahan = ! empty($filters['is_perubahan']);
        $judulSumber = $anggaran['sumber_dana'] ?? 'BOS Reguler';
        $judulJenis = $isPerubahan ? 'RKAS Perubahan' : 'RKAS Awal';
        $periode = $bulan !== 'Semua' ? 'Bulan '.$bulan : '(Semua Bulan)';

        $rows = [
            ['Program', ':', strtoupper((string) $judulSumber)],
            ['Laporan', ':', "Detail Pembayaran Penerima ({$judulJenis}) Tahap {$tahap} {$periode} Tahun ".($anggaran['tahun_anggaran'] ?? '')],
            ['Nama Satuan', ':', $anggaran['sekolah']['nama_sekolah'] ?? '-'],
            ['NPSN', ':', (string) ($anggaran['sekolah']['npsn'] ?? '-')],
            ['Kecamatan', ':', $anggaran['sekolah']['kecamatan'] ?? '-'],
            [''],
            [
                'No',
                'Nomor Rekening',
                'Bank',
                'Nama Penerima',
                'Jabatan',
                'Jumlah Item',
                'Penghasilan (Rp)',
                'Pot. PPN (Rp)',
                'Pot. PPh 23 (Rp)',
                'Pot. PPh 21 (Rp)',
                'Total Pajak (Rp)',
                'Diterima Bersih (Rp)',
            ],
        ];

        if (empty($recipients)) {
            $rows[] = ['Tidak ada data detail pembayaran pada filter yang dipilih.'];
        } else {
            foreach ($recipients as $index => $recipient) {
                $rows[] = [
                    $index + 1,
                    (string) ($recipient['nomor_rekening'] ?? '-'),
                    (string) ($recipient['bank'] ?? '-'),
                    (string) ($recipient['nama_penerima'] ?? '-'),
                    (string) ($recipient['jabatan'] ?? '-'),
                    (int) ($recipient['item_count'] ?? 0),
                    (float) ($recipient['penghasilan'] ?? 0),
                    (float) ($recipient['pot_ppn'] ?? 0),
                    (float) ($recipient['pot_pph23'] ?? 0),
                    (float) ($recipient['pot_pph21'] ?? 0),
                    (float) ($recipient['pajak'] ?? 0),
                    (float) ($recipient['diterima'] ?? 0),
                ];
            }
        }

        $rows[] = [
            'TOTAL KESELURUHAN',
            '',
            '',
            '',
            '',
            (int) ($summary['total_items'] ?? 0),
            (float) ($summary['total_penghasilan'] ?? 0),
            (float) ($summary['total_ppn'] ?? 0),
            (float) ($summary['total_pph23'] ?? 0),
            (float) ($summary['total_pph21'] ?? 0),
            (float) ($summary['total_pajak'] ?? 0),
            (float) ($summary['total_diterima'] ?? 0),
        ];

        return $rows;
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $dataStart = self::HEADER_ROW + 1;
                $dataRowsCount = max(1, $this->recipientCount);
                $dataEnd = self::HEADER_ROW + $dataRowsCount;
                $totalRow = $dataEnd + 1;

                // Pastikan nomor rekening selalu disimpan sebagai string (menjaga angka nol di depan)
                if ($this->recipientCount > 0) {
                    for ($r = $dataStart; $r <= $dataEnd; $r++) {
                        $val = (string) ($sheet->getCell("B{$r}")->getValue() ?? '-');
                        $sheet->setCellValueExplicit("B{$r}", $val, DataType::TYPE_STRING);
                    }
                } else {
                    $sheet->mergeCells("A{$dataStart}:L{$dataStart}");
                    $sheet->getStyle("A{$dataStart}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }

                $sheet->mergeCells("A{$totalRow}:E{$totalRow}");

                $sheet->getStyle('A1:A5')->getFont()->setBold(true);
                $sheet->getStyle('A'.self::HEADER_ROW.':L'.self::HEADER_ROW)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '111827']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9F99D']],
                ]);

                $sheet->getStyle("A{$totalRow}:L{$totalRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
                ]);
                $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $sheet->getStyle('A'.self::HEADER_ROW.":L{$totalRow}")
                    ->getBorders()
                    ->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN);
            },
        ];
    }
}
