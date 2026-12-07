<?php

namespace App\Exports\Pbd;

use App\Models\PbdPlan;
use App\Models\SekolahProfile;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PbdRkjpSheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    protected int $dataCount = 0;

    public function __construct(
        protected PbdPlan $plan,
        protected ?SekolahProfile $sekolah = null,
    ) {}

    public function title(): string
    {
        return '2. LEMBAR KERJA RKJP';
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 28,
            'C' => 30,
            'D' => 36,
            'E' => 45,
            'F' => 20,
        ];
    }

    public function array(): array
    {
        $namaSatuan = $this->plan->nama_satuan ?: ($this->sekolah?->nama_sekolah ?? '-');
        $npsn = $this->plan->npsn ?: ($this->sekolah?->npsn ?? '-');

        $rows = [
            ["LEMBAR RENCANA KERJA JANGKA PENDEK (RKJP) TAHUN {$this->plan->tahun_perencanaan}"],
            ["Dasar Rapor Pendidikan Tahun {$this->plan->tahun_rapor}"],
            ['Nama Satuan', $namaSatuan, '', '', '', ''],
            ['NPSN', $npsn, '', '', '', ''],
            [''],
            [
                'No',
                'Identifikasi',
                'Akar Masalah',
                'Kegiatan Benahi',
                'Penjelasan Implementasi Kegiatan',
                'Apakah Kegiatan Membutuhkan Biaya?',
            ],
        ];

        $items = $this->plan->rkjpItems()->orderBy('urutan')->orderBy('id')->get();
        $this->dataCount = $items->count();

        foreach ($items as $idx => $item) {
            $rows[] = [
                $idx + 1,
                $item->identifikasi,
                $item->akar_masalah,
                $item->kegiatan_benahi,
                $item->penjelasan_implementasi,
                $item->butuh_biaya ? 'Ya' : 'Tidak',
            ];
        }

        $tempat = $this->plan->tempat_pengesahan ?: ($this->sekolah?->kecamatan ?? $this->sekolah?->kabupaten_kota ?? 'Tempat');
        $tanggal = $this->plan->tanggal_pengesahan
            ? Carbon::parse($this->plan->tanggal_pengesahan)->locale('id')->isoFormat('D MMMM YYYY')
            : Carbon::now()->locale('id')->isoFormat('D MMMM YYYY');

        $rows[] = [''];
        $rows[] = ["Dokumen Rencana Kerja Jangka Pendek (RKJP) ini telah disusun berdasarkan tahapan Perencanaan Berbasis Data (PBD) menggunakan data Rapor Pendidikan Tahun {$this->plan->tahun_rapor}."];
        $rows[] = [''];
        $rows[] = ['Mengetahui,', '', '', '', "{$tempat}, {$tanggal}"];
        $rows[] = [$this->plan->mengetahui_jabatan ?: 'Ketua Komite Sekolah', '', '', '', "Mengesahkan Kepala {$namaSatuan}"];
        $rows[] = [''];
        $rows[] = [''];
        $rows[] = [''];
        $rows[] = [$this->plan->mengetahui_nama ?: 'Nama Lengkap:', '', '', '', $this->plan->mengesahkan_nama ?: 'Nama Lengkap:'];
        $rows[] = ['', '', '', '', ($this->plan->mengesahkan_jenis_nip ?: 'NIP').'. '.($this->plan->mengesahkan_nip ?: '-')];

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->mergeCells('A1:F1');
                $sheet->mergeCells('A2:F2');
                $sheet->mergeCells('B3:F3');
                $sheet->mergeCells('B4:F4');

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
                $sheet->getStyle('A3:A4')->getFont()->setBold(true);

                $sheet->getStyle('A6:F6')->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);

                $lastDataRow = 6 + $this->dataCount;
                if ($lastDataRow > 6) {
                    $sheet->getStyle("A7:F{$lastDataRow}")->applyFromArray([
                        'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                    ]);
                    $sheet->getStyle("A7:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("F7:F{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
            },
        ];
    }
}
