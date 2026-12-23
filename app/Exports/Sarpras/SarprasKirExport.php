<?php

namespace App\Exports\Sarpras;

use App\Models\SarprasBarang;
use App\Models\SarprasRuangan;
use App\Models\SekolahProfile;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SarprasKirExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  Collection<int, SarprasBarang>  $barangs
     */
    public function __construct(
        protected SarprasRuangan $ruangan,
        protected Collection $barangs,
        protected ?SekolahProfile $sekolah = null,
    ) {}

    public function title(): string
    {
        return 'KIR';
    }

    public function array(): array
    {
        $rows = [
            ['KARTU INVENTARIS RUANGAN (KIR)'],
            ['Nama Sekolah', $this->sekolah?->nama_sekolah ?? '-', '', 'Ruangan', $this->ruangan->nama_ruangan],
            ['NPSN', $this->sekolah?->npsn ?? '-', '', 'Kode Ruangan', $this->ruangan->kode_ruangan],
            ['Penanggung Jawab', $this->ruangan->penanggung_jawab_nama ?: ($this->ruangan->penanggungJawabPtk?->nama ?: ($this->sekolah?->pengurus_barang_nama ?? '-')), '', 'Tahun Cetak', (string) now()->year],
            [],
            [
                'No', 'Jenis / Nama Barang', 'Merk / Model', 'No. Seri Pabrik',
                'Ukuran', 'Bahan', 'Tahun', 'No. Kode Barang', 'Jumlah / Register',
                'Harga Perolehan (Rp)', 'Baik (B)', 'Kurang Baik (KB)', 'Rusak Berat (RB)', 'Keterangan',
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
                $b->nama_barang,
                $b->merk_model ?? '-',
                $b->no_seri_pabrik ?? '-',
                $b->ukuran ?? '-',
                $b->bahan ?? '-',
                $b->tahun_perolehan,
                $b->kode_barang,
                "{$b->jumlah_total} ({$b->registerLabel()})",
                (float) $b->total_harga,
                (int) $b->jumlah_baik,
                (int) $b->jumlah_rusak_ringan,
                (int) $b->jumlah_rusak_berat,
                $b->keterangan ?? '',
            ];
        }

        $rows[] = [
            '', 'TOTAL', '', '', '', '', '', '',
            $totQty,
            $totHarga,
            $totB,
            $totRr,
            $totRb,
            '',
        ];

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            6 => ['font' => ['bold' => true]],
        ];
    }
}
