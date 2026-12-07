<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LaporanPenutupanKasSetting extends Model
{
    use HasFactory;

    protected $table = 'laporan_penutupan_kas_settings';

    protected $fillable = [
        'variant',
        'penganggaran_id',
        'bulan',
        'nomor_surat',
    ];

    /** @var array<int, string> */
    public const BULAN_ROMAWI = [
        1 => 'I',
        2 => 'II',
        3 => 'III',
        4 => 'IV',
        5 => 'V',
        6 => 'VI',
        7 => 'VII',
        8 => 'VIII',
        9 => 'IX',
        10 => 'X',
        11 => 'XI',
        12 => 'XII',
    ];

    public static function bulanRomawi(int $bulanAngka): string
    {
        return self::BULAN_ROMAWI[$bulanAngka] ?? 'I';
    }

    public static function defaultNomorSurat(int $bulanAngka, int $tahun): string
    {
        $urut = str_pad((string) max(1, min(12, $bulanAngka)), 3, '0', STR_PAD_LEFT);
        $romawi = self::bulanRomawi($bulanAngka);

        return "421.2/{$urut}/LPKB/{$romawi}/{$tahun}";
    }

    /**
     * @return array{nomor_surat: string, is_custom: bool}
     */
    public static function resolveNomorSurat(
        string $variant,
        int $penganggaranId,
        string $bulan,
        int $bulanAngka,
        int $tahun,
    ): array {
        $record = self::query()
            ->where('variant', strtolower(trim($variant)))
            ->where('penganggaran_id', $penganggaranId)
            ->where('bulan', strtolower(trim($bulan)))
            ->first();

        $saved = trim((string) ($record?->nomor_surat ?? ''));
        if ($saved !== '') {
            return [
                'nomor_surat' => $saved,
                'is_custom' => true,
            ];
        }

        return [
            'nomor_surat' => self::defaultNomorSurat($bulanAngka, $tahun),
            'is_custom' => false,
        ];
    }
}
