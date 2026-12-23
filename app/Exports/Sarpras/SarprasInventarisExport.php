<?php

namespace App\Exports\Sarpras;

use App\Models\SarprasBarang;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SarprasInventarisExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, SarprasBarang>  $barangs
     */
    public function __construct(
        protected Collection $barangs,
    ) {}

    public function title(): string
    {
        return 'Buku Inventaris';
    }

    public function array(): array
    {
        $rows = [
            ['BUKU INVENTARIS BARANG SEKOLAH'],
            ['Dicetak pada', now()->format('d-m-Y H:i')],
            [],
            [
                'No', 'Kode Barang', 'Register', 'Nama Barang', 'Kategori KIB',
                'Mode', 'Ruangan', 'Merk / Model', 'Tahun', 'Asal Perolehan',
                'Jumlah', 'Baik', 'Rusak Ringan', 'Rusak Berat', 'Harga Satuan (Rp)',
                'Total Harga (Rp)', 'Status Aset',
            ],
        ];

        $totQty = 0;
        $totHarga = 0.0;
        $totB = 0;
        $totRr = 0;
        $totRb = 0;

        foreach ($this->barangs as $i => $b) {
            $totQty += (int) $b->jumlah_total;
            $totHarga += (float) $b->total_harga;
            $totB += (int) $b->jumlah_baik;
            $totRr += (int) $b->jumlah_rusak_ringan;
            $totRb += (int) $b->jumlah_rusak_berat;

            $rows[] = [
                $i + 1,
                $b->kode_barang,
                $b->registerLabel(),
                $b->nama_barang,
                SarprasBarang::KATEGORI_KIB[$b->kategori_kib] ?? $b->kategori_kib,
                strtoupper($b->tracking_mode),
                $b->ruangan?->nama_ruangan ?? 'Belum Ditempatkan',
                $b->merk_model ?? '-',
                $b->tahun_perolehan,
                SarprasBarang::ASAL_PEROLEHAN[$b->asal_perolehan] ?? $b->asal_perolehan,
                (int) $b->jumlah_total,
                (int) $b->jumlah_baik,
                (int) $b->jumlah_rusak_ringan,
                (int) $b->jumlah_rusak_berat,
                (float) $b->harga_satuan,
                (float) $b->total_harga,
                strtoupper($b->status_aset),
            ];
        }

        $rows[] = [
            '', 'TOTAL', '', '', '', '', '', '', '', '',
            $totQty, $totB, $totRr, $totRb, '', $totHarga, '',
        ];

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
