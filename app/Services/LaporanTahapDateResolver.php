<?php

namespace App\Services;

use App\Config\VariantConfig;
use Carbon\Carbon;

/**
 * Menentukan rentang tanggal realisasi (dan daftar bulan RKAS untuk LPH) pada laporan Tahap 1 vs Tahap 2.
 *
 * Untuk varian dengan jadwal kalender tetap (reguler, kinerja, silpa, kinerja_silpa),
 * Tahap 1 = 1 Jan–30 Jun dan Tahap 2 = 1 Jul–31 Des.
 * Untuk varian dengan cutoff dinamis (bosda), batas periode ditentukan dari tanggal_terima
 * paling awal pada record Penerimaan Dana Tahap 2.
 */
class LaporanTahapDateResolver
{
    private const ALL_MONTHS = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    /**
     * Mengembalikan rentang tanggal ['start', 'end', 'is_empty', 'cutoff_date', 'has_tahap_2'].
     *
     * @return array{
     *     start: ?string,
     *     end: ?string,
     *     is_empty: bool,
     *     cutoff_date: ?string,
     *     has_tahap_2: bool
     * }
     */
    public function resolve(string $variant, int $penganggaranId, int $tahun, int|string $tahap): array
    {
        $tahapStr = (string) $tahap;

        if (! VariantConfig::usesDynamicTahapDateCutoff($variant)) {
            if ($tahapStr === '1') {
                return [
                    'start' => "{$tahun}-01-01",
                    'end' => "{$tahun}-06-30",
                    'is_empty' => false,
                    'cutoff_date' => null,
                    'has_tahap_2' => false,
                ];
            }

            return [
                'start' => "{$tahun}-07-01",
                'end' => "{$tahun}-12-31",
                'is_empty' => false,
                'cutoff_date' => null,
                'has_tahap_2' => true,
            ];
        }

        $cutoffDate = $this->findTahap2CutoffDate($variant, $penganggaranId);

        if ($cutoffDate !== null) {
            $cutoffStr = $cutoffDate->format('Y-m-d');

            if ($tahapStr === '1') {
                if ($cutoffStr <= "{$tahun}-01-01") {
                    return [
                        'start' => null,
                        'end' => null,
                        'is_empty' => true,
                        'cutoff_date' => $cutoffStr,
                        'has_tahap_2' => true,
                    ];
                }

                return [
                    'start' => "{$tahun}-01-01",
                    'end' => $cutoffDate->copy()->subDay()->format('Y-m-d'),
                    'is_empty' => false,
                    'cutoff_date' => $cutoffStr,
                    'has_tahap_2' => true,
                ];
            }

            return [
                'start' => $cutoffStr,
                'end' => "{$tahun}-12-31",
                'is_empty' => false,
                'cutoff_date' => $cutoffStr,
                'has_tahap_2' => true,
            ];
        }

        if ($tahapStr === '1') {
            return [
                'start' => "{$tahun}-01-01",
                'end' => "{$tahun}-12-31",
                'is_empty' => false,
                'cutoff_date' => null,
                'has_tahap_2' => false,
            ];
        }

        return [
            'start' => null,
            'end' => null,
            'is_empty' => true,
            'cutoff_date' => null,
            'has_tahap_2' => false,
        ];
    }

    /**
     * Mengembalikan daftar nama bulan RKAS pembanding anggaran (khususnya untuk LPH).
     *
     * @return array<int, string>
     */
    public function resolveRkasMonths(string $variant, int $penganggaranId, int $tahun, int|string $tahap): array
    {
        $tahapStr = (string) $tahap;

        if (! VariantConfig::usesDynamicTahapDateCutoff($variant)) {
            return $tahapStr === '1'
                ? array_slice(self::ALL_MONTHS, 0, 6)
                : array_slice(self::ALL_MONTHS, 6);
        }

        $cutoffDate = $this->findTahap2CutoffDate($variant, $penganggaranId);

        if ($cutoffDate === null) {
            return $tahapStr === '1' ? self::ALL_MONTHS : [];
        }

        $cutoffMonth = (int) $cutoffDate->month;

        if ($tahapStr === '1') {
            return $cutoffMonth <= 1
                ? []
                : array_slice(self::ALL_MONTHS, 0, $cutoffMonth - 1);
        }

        return array_slice(self::ALL_MONTHS, $cutoffMonth - 1);
    }

    private function findTahap2CutoffDate(string $variant, int $penganggaranId): ?Carbon
    {
        $tahap2Label = VariantConfig::sumberDanaTahap2($variant);
        if ($tahap2Label === null) {
            return null;
        }

        $penerimaanClass = VariantConfig::getModelClass('penerimaan_dana', $variant);
        $fk = VariantConfig::penganggaranFk($variant);

        $record = $penerimaanClass::query()
            ->where($fk, $penganggaranId)
            ->where('sumber_dana', $tahap2Label)
            ->whereNotNull('tanggal_terima')
            ->orderBy('tanggal_terima', 'asc')
            ->first();

        if (! $record || ! $record->tanggal_terima) {
            return null;
        }

        return Carbon::parse($record->tanggal_terima);
    }
}
