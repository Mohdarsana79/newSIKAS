<?php

namespace App\Exports\Sarpras;

use App\Models\SarprasBarang;
use App\Models\SarprasKebutuhan;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SarprasKebutuhanExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, SarprasKebutuhan>  $kebutuhans
     */
    public function __construct(
        protected Collection $kebutuhans,
        protected ?int $tahunRencana = null,
    ) {}

    public function title(): string
    {
        return 'Usulan Kebutuhan';
    }

    public function array(): array
    {
        $rows = [
            ['DAFTAR USULAN KEBUTUHAN SARPRAS SEKOLAH'.($this->tahunRencana ? " TAHUN {$this->tahunRencana}" : '')],
            ['Dicetak pada', now()->format('d-m-Y H:i')],
            [],
            [
                'No', 'Tahun', 'Ruangan', 'Jenis Kebutuhan', 'Kategori KIB',
                'Nama Kebutuhan', 'Spesifikasi', 'Volume', 'Satuan',
                'Estimasi Harga Satuan (Rp)', 'Estimasi Total (Rp)', 'Sumber Dana',
                'Prioritas', 'Status', 'Alasan / Keterangan',
            ],
        ];

        $total = 0.0;
        foreach ($this->kebutuhans as $i => $k) {
            $total += (float) $k->estimasi_total;
            $rows[] = [
                $i + 1,
                $k->tahun_rencana,
                $k->ruangan?->nama_ruangan ?? '-',
                SarprasKebutuhan::JENIS_LABELS[$k->jenis_kebutuhan] ?? $k->jenis_kebutuhan,
                SarprasBarang::KATEGORI_KIB[$k->kategori_kib] ?? $k->kategori_kib,
                $k->nama_kebutuhan,
                $k->spesifikasi ?? '-',
                (float) $k->volume,
                $k->satuan,
                (float) $k->estimasi_harga_satuan,
                (float) $k->estimasi_total,
                $k->sumber_dana_rencana,
                SarprasKebutuhan::PRIORITAS_LABELS[$k->prioritas] ?? $k->prioritas,
                SarprasKebutuhan::STATUS_LABELS[$k->status] ?? $k->status,
                $k->alasan_kebutuhan ?? '',
            ];
        }

        $rows[] = ['', '', '', '', '', 'TOTAL ESTIMASI', '', '', '', '', $total, '', '', '', ''];

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            4 => ['font' => ['bold' => true]],
        ];
    }
}
