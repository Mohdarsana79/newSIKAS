<?php

namespace App\Support;

use Carbon\CarbonInterface;

class IndonesianDateTextHelper
{
    public static function hari(CarbonInterface $date): string
    {
        return match ($date->format('l')) {
            'Monday' => 'Senin',
            'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu',
            'Thursday' => 'Kamis',
            'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
            'Sunday' => 'Minggu',
            default => $date->format('l'),
        };
    }

    public static function bulan(CarbonInterface $date): string
    {
        return match ($date->format('F')) {
            'January' => 'Januari',
            'February' => 'Februari',
            'March' => 'Maret',
            'April' => 'April',
            'May' => 'Mei',
            'June' => 'Juni',
            'July' => 'Juli',
            'August' => 'Agustus',
            'September' => 'September',
            'October' => 'Oktober',
            'November' => 'November',
            'December' => 'Desember',
            default => $date->format('F'),
        };
    }

    public static function terbilang(int $number): string
    {
        $words = self::terbilangLower($number);

        return ucwords($words);
    }

    public static function terbilangLower(int $number): string
    {
        if ($number < 0) {
            return 'minus '.self::terbilangLower(abs($number));
        }

        $ones = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($number === 0) {
            return 'nol';
        }
        if ($number < 12) {
            return $ones[$number];
        }
        if ($number < 20) {
            return trim($ones[$number - 10].' belas');
        }
        if ($number < 100) {
            return trim($ones[(int) floor($number / 10)].' puluh '.($number % 10 !== 0 ? self::terbilangLower($number % 10) : ''));
        }
        if ($number < 200) {
            return trim('seratus '.($number - 100 !== 0 ? self::terbilangLower($number - 100) : ''));
        }
        if ($number < 1000) {
            return trim($ones[(int) floor($number / 100)].' ratus '.($number % 100 !== 0 ? self::terbilangLower($number % 100) : ''));
        }
        if ($number < 2000) {
            return trim('seribu '.($number - 1000 !== 0 ? self::terbilangLower($number - 1000) : ''));
        }
        if ($number < 1000000) {
            return trim(self::terbilangLower((int) floor($number / 1000)).' ribu '.($number % 1000 !== 0 ? self::terbilangLower($number % 1000) : ''));
        }
        if ($number < 1000000000) {
            return trim(self::terbilangLower((int) floor($number / 1000000)).' juta '.($number % 1000000 !== 0 ? self::terbilangLower($number % 1000000) : ''));
        }
        if ($number < 1000000000000) {
            return trim(self::terbilangLower((int) floor($number / 1000000000)).' miliar '.($number % 1000000000 !== 0 ? self::terbilangLower($number % 1000000000) : ''));
        }

        return trim(self::terbilangLower((int) floor($number / 1000000000000)).' triliun '.($number % 1000000000000 !== 0 ? self::terbilangLower($number % 1000000000000) : ''));
    }

    /**
     * @return array{hari: string, tanggal_terbilang: string, bulan: string, tahun_terbilang: string}
     */
    public static function openingDateParts(CarbonInterface $date): array
    {
        return [
            'hari' => self::hari($date),
            'tanggal_terbilang' => self::terbilang((int) $date->format('j')),
            'bulan' => self::bulan($date),
            'tahun_terbilang' => self::terbilang((int) $date->format('Y')),
        ];
    }
}
