<?php

namespace App\Support;

class OfficialIdLabel
{
    /** @var array<int, string> */
    public const ALLOWED = ['NIP', 'NIY', 'NUPTK'];

    public static function normalize(?string $value): string
    {
        $upper = strtoupper(trim((string) ($value ?? '')));

        return in_array($upper, self::ALLOWED, true) ? $upper : 'NIP';
    }

    public static function forKepalaSekolah(mixed $source): string
    {
        if (is_array($source)) {
            $raw = $source['jenis_nip_kepala_sekolah']
                ?? $source['jenisNipKepalaSekolah']
                ?? $source['kepala_sekolah']['jenis_nip']
                ?? $source['penanggung_jawab']['jenis_nip_kepala_sekolah']
                ?? $source['jenis_nip']
                ?? null;

            return self::normalize(is_string($raw) ? $raw : null);
        }

        if (is_object($source)) {
            $raw = $source->jenis_nip_kepala_sekolah
                ?? $source->jenis_nip
                ?? null;

            return self::normalize(is_string($raw) ? $raw : null);
        }

        return 'NIP';
    }

    public static function forBendahara(mixed $source): string
    {
        if (is_array($source)) {
            $raw = $source['jenis_nip_bendahara']
                ?? $source['jenisNipBendahara']
                ?? $source['bendahara']['jenis_nip']
                ?? $source['penanggung_jawab']['jenis_nip_bendahara']
                ?? $source['jenis_nip']
                ?? null;

            return self::normalize(is_string($raw) ? $raw : null);
        }

        if (is_object($source)) {
            $raw = $source->jenis_nip_bendahara
                ?? $source->jenis_nip
                ?? null;

            return self::normalize(is_string($raw) ? $raw : null);
        }

        return 'NIP';
    }

    public static function format(?string $jenis, ?string $nomor, string $fallback = '-'): string
    {
        $label = self::normalize($jenis);
        $cleanNomor = trim((string) ($nomor ?? ''));

        return $label.'. '.($cleanNomor !== '' ? $cleanNomor : $fallback);
    }
}
