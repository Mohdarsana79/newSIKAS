<?php

namespace App\Services;

class RkaRekapService
{
    public const BELANJA_PEGAWAI_KEGIATAN_PREFIX = '07.12';

    /** @var array<string, string> */
    public const REKAP_HIERARCHY = [
        '5' => 'BELANJA',
        '5.1' => 'BELANJA OPERASI',
        '5.1.01' => 'BELANJA PEGAWAI',
        '5.1.02' => 'BELANJA BARANG DAN JASA',
        '5.1.02.01' => 'BELANJA BARANG',
        '5.1.02.02' => 'BELANJA JASA',
        '5.1.02.03' => 'BELANJA PEMELIHARAAN',
        '5.1.02.04' => 'BELANJA PERJALANAN DINAS',
        '5.2' => 'BELANJA MODAL',
        '5.2.02' => 'BELANJA MODAL PERALATAN DAN MESIN',
        '5.2.04' => 'BELANJA MODAL JALAN, JARINGAN, DAN IRIGASI',
        '5.2.05' => 'BELANJA MODAL ASET TETAP LAINNYA',
    ];

    /** @var array<int, string> */
    private const BARANG_JASA_PREFIXES = [
        '5.1.02',
        '5.1.02.01',
        '5.1.02.02',
        '5.1.02.03',
        '5.1.02.04',
    ];

    /** @var array<int, string> */
    private const MODAL_PREFIXES = [
        '5.2',
        '5.2.02',
        '5.2.04',
        '5.2.05',
    ];

    /**
     * Susun baris rekapitulasi anggaran (Tabel B) dengan klasifikasi Belanja Pegawai (5.1.01)
     * berbasis kode kegiatan 07.12* pada belanja operasi (5.1*) tanpa penghitungan ganda.
     *
     * @param  iterable<int, object>  $items
     * @return array<int, array{kode_rekening: string, uraian: string, jumlah: float}>
     */
    public function buildRekapData(iterable $items, float $totalPendapatan, bool $includePendapatanRow = false): array
    {
        $totals = array_fill_keys(array_keys(self::REKAP_HIERARCHY), 0.0);

        foreach ($items as $item) {
            $kodeRek = trim((string) ($item->rekeningBelanja->kode_rekening ?? ''));
            if ($kodeRek === '') {
                continue;
            }

            $kodeKeg = trim((string) ($item->kodeKegiatan->kode ?? ''));
            $amount = (float) $item->jumlah * (float) $item->harga_satuan;

            $isBelanjaPegawai = str_starts_with($kodeRek, '5.1')
                && str_starts_with($kodeKeg, self::BELANJA_PEGAWAI_KEGIATAN_PREFIX);

            if (str_starts_with($kodeRek, '5')) {
                $totals['5'] += $amount;
            }

            if (str_starts_with($kodeRek, '5.1')) {
                $totals['5.1'] += $amount;
            }

            if ($isBelanjaPegawai) {
                $totals['5.1.01'] += $amount;
            }

            $prefixesToAccumulate = $isBelanjaPegawai
                ? self::MODAL_PREFIXES
                : array_merge(self::BARANG_JASA_PREFIXES, self::MODAL_PREFIXES);

            foreach ($prefixesToAccumulate as $prefix) {
                if (str_starts_with($kodeRek, $prefix)) {
                    $totals[$prefix] += $amount;
                }
            }
        }

        $rekapData = [];

        if ($includePendapatanRow) {
            $rekapData[] = [
                'kode_rekening' => '',
                'uraian' => 'JUMLAH PENDAPATAN',
                'jumlah' => $totalPendapatan,
            ];
        }

        foreach (self::REKAP_HIERARCHY as $prefix => $label) {
            $rekapData[] = [
                'kode_rekening' => (string) $prefix,
                'uraian' => $label,
                'jumlah' => $totals[$prefix],
            ];
        }

        $totalBelanja = $totals['5'];
        $rekapData[] = [
            'kode_rekening' => '',
            'uraian' => 'JUMLAH BELANJA',
            'jumlah' => $totalBelanja,
        ];
        $rekapData[] = [
            'kode_rekening' => '',
            'uraian' => 'DEFISIT',
            'jumlah' => $totalPendapatan - $totalBelanja,
        ];

        return $rekapData;
    }
}
