<?php

namespace App\Support;

/**
 * Daftar resmi NPSN sekolah yang memiliki lisensi aplikasi newSIKAS.
 * Disimpan di dalam app/ agar ikut di-obfuscate penuh oleh YAK Pro saat build produksi.
 */
class LicensedNpsnRegistry
{
    /**
     * Daftar 16 NPSN berlisensi resmi (sinkron dengan install_beta.iss).
     *
     * @var array<int, string>
     */
    private const OFFICIAL_NPSNS = [
        '40202255',
        '60726693',
        '40204209',
        '40202161',
        '40202325',
        '40202282',
        '40204366',
        '40204180',
        '40202297',
        '40206716',
        '20218349',
        '40202250',
        '70009721',
        '69960746',
        '20221601',
        '69900809',
        '40102018',
        '40402414',
        '60202078',
        '20213922',
        '20213915',
    ];

    /**
     * Mengembalikan seluruh NPSN resmi bawaan registry.
     *
     * @return array<int, string>
     */
    public static function all(): array
    {
        return self::OFFICIAL_NPSNS;
    }

    /**
     * Menggabungkan daftar NPSN resmi dengan override/tambahan dari config('license.allowed_npsn').
     *
     * @return array<int, string>
     */
    public static function allowedWithConfig(): array
    {
        $configured = array_map(
            static function ($value): string {
                return trim((string) $value);
            },
            (array) config('license.allowed_npsn', [])
        );

        $filtered = array_filter($configured, static function (string $value): bool {
            return $value !== '';
        });

        return array_values(array_unique(array_merge(self::OFFICIAL_NPSNS, $filtered)));
    }

    /**
     * Memeriksa apakah kode NPSN terdaftar pada lisensi resmi.
     */
    public static function isValid(string $npsn): bool
    {
        $trimmed = trim($npsn);
        if ($trimmed === '') {
            return false;
        }

        return in_array($trimmed, self::allowedWithConfig(), true);
    }
}
