<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Models\KwitansiPerjis;
use Carbon\Carbon;

class PerjisCalculatorService
{
    public const KATEGORI_UANG_HARIAN = 'uang_harian';

    public const KATEGORI_TRANSPORTASI = 'transportasi';

    public const KATEGORI_PENGINAPAN = 'penginapan';

    public const KATEGORI_LAINNYA = 'lainnya';

    /** @var array<int, string> */
    public const ALLOWED_KATEGORI = [
        self::KATEGORI_UANG_HARIAN,
        self::KATEGORI_TRANSPORTASI,
        self::KATEGORI_PENGINAPAN,
        self::KATEGORI_LAINNYA,
    ];

    /** @var array<string, string> */
    public const KATEGORI_LABELS = [
        self::KATEGORI_UANG_HARIAN => 'Uang Harian Perjalanan Dinas',
        self::KATEGORI_TRANSPORTASI => 'Biaya Transportasi',
        self::KATEGORI_PENGINAPAN => 'Biaya Penginapan',
        self::KATEGORI_LAINNYA => 'Biaya Lainnya',
    ];

    /**
     * Hitung lama perjalanan dinas secara inklusif: (tanggal_kembali - tanggal_berangkat) + 1.
     */
    public function calculateLamaDinas(?string $tanggalBerangkat, ?string $tanggalKembali, ?int $manualOverride = null): int
    {
        if ($tanggalBerangkat && $tanggalKembali) {
            try {
                $start = Carbon::parse($tanggalBerangkat)->startOfDay();
                $end = Carbon::parse($tanggalKembali)->startOfDay();
                if ($end->greaterThanOrEqualTo($start)) {
                    $computed = (int) $start->diffInDays($end) + 1;

                    return max(1, $manualOverride !== null && $manualOverride > 0 ? $manualOverride : $computed);
                }
            } catch (\Throwable) {
                // fallback below
            }
        }

        return max(1, (int) ($manualOverride ?? 1));
    }

    /**
     * Normalisasi seluruh baris rincian biaya dan hitung ulang subtotal, total per kategori,
     * grand total jumlah_biaya, serta teks terbilang Indonesia.
     *
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array{
     *     items: array<int, array{kategori: string, uraian: string, qty: float, satuan: string, tarif: float, subtotal: float}>,
     *     total_uang_harian: float,
     *     total_transportasi: float,
     *     total_penginapan: float,
     *     total_lainnya: float,
     *     jumlah_biaya: float,
     *     terbilang: string
     * }
     */
    public function normalizeAndCalculateRincian(array $rawItems): array
    {
        $items = [];
        $totals = [
            self::KATEGORI_UANG_HARIAN => 0.0,
            self::KATEGORI_TRANSPORTASI => 0.0,
            self::KATEGORI_PENGINAPAN => 0.0,
            self::KATEGORI_LAINNYA => 0.0,
        ];

        foreach ($rawItems as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $kategori = strtolower(trim((string) ($raw['kategori'] ?? self::KATEGORI_LAINNYA)));
            if (! in_array($kategori, self::ALLOWED_KATEGORI, true)) {
                $kategori = self::KATEGORI_LAINNYA;
            }

            $uraian = trim((string) ($raw['uraian'] ?? ''));
            $qty = max(0.0, round((float) ($raw['qty'] ?? 0), 2));
            $tarif = max(0.0, round((float) ($raw['tarif'] ?? 0), 2));
            $satuan = trim((string) ($raw['satuan'] ?? ''));
            $subtotal = round($qty * $tarif, 2);

            if ($uraian === '' && $subtotal <= 0.0) {
                continue;
            }

            if ($uraian === '') {
                $uraian = self::KATEGORI_LABELS[$kategori] ?? 'Rincian Biaya';
            }

            $items[] = [
                'kategori' => $kategori,
                'uraian' => $uraian,
                'qty' => $qty,
                'satuan' => $satuan,
                'tarif' => $tarif,
                'subtotal' => $subtotal,
            ];

            $totals[$kategori] = round($totals[$kategori] + $subtotal, 2);
        }

        $jumlahBiaya = round(
            $totals[self::KATEGORI_UANG_HARIAN]
            + $totals[self::KATEGORI_TRANSPORTASI]
            + $totals[self::KATEGORI_PENGINAPAN]
            + $totals[self::KATEGORI_LAINNYA],
            2
        );

        return [
            'items' => $items,
            'total_uang_harian' => $totals[self::KATEGORI_UANG_HARIAN],
            'total_transportasi' => $totals[self::KATEGORI_TRANSPORTASI],
            'total_penginapan' => $totals[self::KATEGORI_PENGINAPAN],
            'total_lainnya' => $totals[self::KATEGORI_LAINNYA],
            'jumlah_biaya' => $jumlahBiaya,
            'terbilang' => $this->terbilangRupiah($jumlahBiaya),
        ];
    }

    /**
     * Susun kalimat "Untuk keperluan" pada halaman Kwitansi dari data perjalanan dinas.
     *
     * @param  array<string, mixed>  $data
     */
    public function composeUntukKeperluan(array $data): string
    {
        $override = trim((string) ($data['uraian_keperluan_override'] ?? ''));
        if ($override !== '') {
            return $override;
        }

        $tujuan = trim((string) ($data['tujuan_singkat'] ?? '')) !== ''
            ? trim((string) $data['tujuan_singkat'])
            : trim((string) ($data['tempat_tujuan'] ?? ''));

        $nama = trim((string) ($data['peserta_nama'] ?? ''));
        $jabatan = trim((string) ($data['peserta_jabatan'] ?? ''));
        $maksud = trim((string) ($data['maksud_perjalanan'] ?? ''));
        $nomor = trim((string) ($data['nomor_rincian'] ?? ''));

        $lines = [];
        $lines[] = $tujuan !== '' ? "Biaya Perjalanan Dinas ke {$tujuan}" : 'Biaya Perjalanan Dinas';

        if ($nama !== '') {
            $lines[] = $jabatan !== '' ? "an. {$nama} ({$jabatan})" : "an. {$nama}";
        }

        if ($maksud !== '') {
            $startsWithDalamRangka = preg_match('/^dalam rangka\b/i', $maksud) === 1;
            $lines[] = $startsWithDalamRangka ? $maksud : "Dalam rangka {$maksud}";
        }

        if ($nomor !== '') {
            $lines[] = "Sesuai dengan perincian Nomor: {$nomor}";
        }

        return implode("\n", $lines);
    }

    /**
     * Evaluasi perbandingan akumulasi nominal Kwitansi Perjis terhadap nominal BKU (non-blocking).
     *
     * @return array{
     *     bku_id: int,
     *     bku_nominal: float,
     *     total_perjis: float,
     *     selisih: float,
     *     status: 'match'|'under'|'over',
     *     warning: string|null
     * }|null
     */
    public function evaluateBkuComparison(
        string $variant,
        ?int $bkuId,
        ?int $excludeKwitansiId = null,
        ?float $pendingAmount = null
    ): ?array {
        if (! $bkuId || ! VariantConfig::isValid($variant)) {
            return null;
        }

        $bkuClass = VariantConfig::getModelClass('bku', $variant);
        if (! $bkuClass) {
            return null;
        }

        $bku = $bkuClass::query()->find($bkuId);
        if (! $bku) {
            return null;
        }

        $existingSumQuery = KwitansiPerjis::query()
            ->forVariant($variant)
            ->where('buku_kas_umum_id', $bkuId);

        if ($excludeKwitansiId !== null) {
            $existingSumQuery->where('id', '!=', $excludeKwitansiId);
        }

        $existingSum = (float) $existingSumQuery->sum('jumlah_biaya');
        $totalPerjis = round($existingSum + max(0.0, (float) ($pendingAmount ?? 0.0)), 2);
        $bkuNominal = round((float) ($bku->total_transaksi_kotor ?? 0), 2);
        $selisih = round($totalPerjis - $bkuNominal, 2);

        $status = 'match';
        $warning = null;

        if (abs($selisih) >= 1.0) {
            if ($selisih > 0) {
                $status = 'over';
                $warning = 'Total Kwitansi Perjis pada BKU ini (Rp '.number_format($totalPerjis, 0, ',', '.').') melebihi nominal BKU (Rp '.number_format($bkuNominal, 0, ',', '.').') sebesar Rp '.number_format(abs($selisih), 0, ',', '.').'.';
            } else {
                $status = 'under';
                $warning = 'Total Kwitansi Perjis pada BKU ini (Rp '.number_format($totalPerjis, 0, ',', '.').') lebih kecil dari nominal BKU (Rp '.number_format($bkuNominal, 0, ',', '.').') dengan sisa Rp '.number_format(abs($selisih), 0, ',', '.').'.';
            }
        }

        return [
            'bku_id' => (int) $bku->id,
            'bku_nominal' => $bkuNominal,
            'total_perjis' => $totalPerjis,
            'selisih' => $selisih,
            'status' => $status,
            'warning' => $warning,
        ];
    }

    /**
     * Format nominal menjadi terbilang Rupiah dalam Title Case ("Tujuh Juta Delapan Ratus Ribu Rupiah").
     */
    public function terbilangRupiah(float|int $amount): string
    {
        $rounded = (int) round(max(0.0, (float) $amount));
        if ($rounded === 0) {
            return 'Nol Rupiah';
        }

        return ucwords(strtolower($this->terbilangAngka($rounded).' rupiah'));
    }

    /**
     * Konversi bilangan bulat menjadi kata Bahasa Indonesia huruf kecil (mis. "empat", "tujuh juta delapan ratus ribu").
     */
    public function terbilangAngka(int $number): string
    {
        if ($number <= 0) {
            return 'nol';
        }

        $units = ['', 'ribu', 'juta', 'miliar', 'triliun'];
        $words = [];
        $unitIndex = 0;

        while ($number > 0) {
            $chunk = $number % 1000;
            if ($chunk !== 0) {
                if ($unitIndex === 1 && $chunk === 1) {
                    array_unshift($words, 'seribu');
                } else {
                    $chunkWords = $this->convertChunk($chunk);
                    if ($unitIndex > 0) {
                        $chunkWords .= ' '.$units[$unitIndex];
                    }
                    array_unshift($words, $chunkWords);
                }
            }
            $number = (int) floor($number / 1000);
            $unitIndex++;
        }

        return strtolower(implode(' ', $words));
    }

    protected function convertChunk(int $number): string
    {
        $ones = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
        $tens = ['', '', 'dua puluh', 'tiga puluh', 'empat puluh', 'lima puluh', 'enam puluh', 'tujuh puluh', 'delapan puluh', 'sembilan puluh'];
        $teens = ['sepuluh', 'sebelas', 'dua belas', 'tiga belas', 'empat belas', 'lima belas', 'enam belas', 'tujuh belas', 'delapan belas', 'sembilan belas'];

        $words = [];
        $hundreds = (int) floor($number / 100);
        if ($hundreds > 0) {
            $words[] = $hundreds === 1 ? 'seratus' : $ones[$hundreds].' ratus';
            $number %= 100;
        }

        if ($number >= 10 && $number <= 19) {
            $words[] = $teens[$number - 10];
        } else {
            $tensDigit = (int) floor($number / 10);
            $onesDigit = $number % 10;
            if ($tensDigit > 0) {
                $words[] = $tens[$tensDigit];
            }
            if ($onesDigit > 0) {
                $words[] = $ones[$onesDigit];
            }
        }

        return implode(' ', $words);
    }

    /**
     * Format tanggal menjadi bahasa Indonesia: "04 Agustus 2026".
     */
    public function formatTanggalIndonesia(string|\DateTimeInterface|null $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }

        try {
            $carbon = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date);
        } catch (\Throwable) {
            return '-';
        }

        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $day = $carbon->format('d');
        $monthName = $bulan[(int) $carbon->month] ?? $carbon->format('F');

        return "{$day} {$monthName} {$carbon->year}";
    }

    /**
     * Format rentang tanggal tugas: "20 s.d 23 April 2026" (jika bulan & tahun sama) atau "29 April s.d 02 Mei 2026".
     */
    public function formatRentangTanggal(
        string|\DateTimeInterface|null $startDate,
        string|\DateTimeInterface|null $endDate
    ): string {
        if (! $startDate && ! $endDate) {
            return '-';
        }
        if (! $endDate) {
            return $this->formatTanggalIndonesia($startDate);
        }
        if (! $startDate) {
            return $this->formatTanggalIndonesia($endDate);
        }

        try {
            $start = $startDate instanceof \DateTimeInterface ? Carbon::instance($startDate) : Carbon::parse($startDate);
            $end = $endDate instanceof \DateTimeInterface ? Carbon::instance($endDate) : Carbon::parse($endDate);
        } catch (\Throwable) {
            return '-';
        }

        if ($start->isSameDay($end)) {
            return $this->formatTanggalIndonesia($start);
        }

        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        if ($start->year === $end->year && $start->month === $end->month) {
            $monthName = $bulan[(int) $end->month] ?? $end->format('F');

            return "{$start->format('d')} s.d {$end->format('d')} {$monthName} {$end->year}";
        }

        if ($start->year === $end->year) {
            $startMonth = $bulan[(int) $start->month] ?? $start->format('F');
            $endMonth = $bulan[(int) $end->month] ?? $end->format('F');

            return "{$start->format('d')} {$startMonth} s.d {$end->format('d')} {$endMonth} {$end->year}";
        }

        return $this->formatTanggalIndonesia($start).' s.d '.$this->formatTanggalIndonesia($end);
    }
}
