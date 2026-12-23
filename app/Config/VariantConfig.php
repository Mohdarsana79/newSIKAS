<?php

namespace App\Config;

use App\Models\Bap;
use App\Models\Bast;
use App\Models\BosdaBap;
use App\Models\BosdaBast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaBukuKasUmumUraianDetail;
use App\Models\BosdaDokumen;
use App\Models\BosdaKwitansi;
use App\Models\BosdaLph;
use App\Models\BosdaPenarikanTunai;
use App\Models\BosdaPenerimaanDana;
use App\Models\BosdaPenganggaran;
use App\Models\BosdaRkas;
use App\Models\BosdaSetorTunai;
use App\Models\BosdaShp;
use App\Models\BosdaSp2b;
use App\Models\BosdaSpk;
use App\Models\BosdaSpmth;
use App\Models\BosdaSptj;
use App\Models\BosdaSts;
use App\Models\BosdaSuratPesanan;
use App\Models\BosdaTandaTerima;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\Dokumen;
use App\Models\KinerjaBap;
use App\Models\KinerjaBast;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaBukuKasUmumUraianDetail;
use App\Models\KinerjaDokumen;
use App\Models\KinerjaKwitansi;
use App\Models\KinerjaLph;
use App\Models\KinerjaPenarikanTunai;
use App\Models\KinerjaPenerimaanDana;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRekamanPerubahan;
use App\Models\KinerjaRkas;
use App\Models\KinerjaRkasPerubahan;
use App\Models\KinerjaSetorTunai;
use App\Models\KinerjaShp;
use App\Models\KinerjaSilpaBap;
use App\Models\KinerjaSilpaBast;
use App\Models\KinerjaSilpaBukuKasUmum;
use App\Models\KinerjaSilpaBukuKasUmumUraianDetail;
use App\Models\KinerjaSilpaDokumen;
use App\Models\KinerjaSilpaKwitansi;
use App\Models\KinerjaSilpaLph;
use App\Models\KinerjaSilpaPenarikanTunai;
use App\Models\KinerjaSilpaPenerimaanDana;
use App\Models\KinerjaSilpaPenganggaran;
use App\Models\KinerjaSilpaRkas;
use App\Models\KinerjaSilpaSetorTunai;
use App\Models\KinerjaSilpaShp;
use App\Models\KinerjaSilpaSp2b;
use App\Models\KinerjaSilpaSpk;
use App\Models\KinerjaSilpaSpmth;
use App\Models\KinerjaSilpaSptj;
use App\Models\KinerjaSilpaSts;
use App\Models\KinerjaSilpaSuratPesanan;
use App\Models\KinerjaSilpaTandaTerima;
use App\Models\KinerjaSp2b;
use App\Models\KinerjaSpk;
use App\Models\KinerjaSpmth;
use App\Models\KinerjaSptj;
use App\Models\KinerjaSts;
use App\Models\KinerjaSuratPesanan;
use App\Models\KinerjaTandaTerima;
use App\Models\Kwitansi;
use App\Models\Lph;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekamanPerubahan;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Models\SetorTunai;
use App\Models\Shp;
use App\Models\SilpaBap;
use App\Models\SilpaBast;
use App\Models\SilpaBukuKasUmum;
use App\Models\SilpaBukuKasUmumUraianDetail;
use App\Models\SilpaDokumen;
use App\Models\SilpaKwitansi;
use App\Models\SilpaLph;
use App\Models\SilpaPenarikanTunai;
use App\Models\SilpaPenerimaanDana;
use App\Models\SilpaPenganggaran;
use App\Models\SilpaRkas;
use App\Models\SilpaSetorTunai;
use App\Models\SilpaShp;
use App\Models\SilpaSp2b;
use App\Models\SilpaSpk;
use App\Models\SilpaSpmth;
use App\Models\SilpaSptj;
use App\Models\SilpaSts;
use App\Models\SilpaSuratPesanan;
use App\Models\SilpaTandaTerima;
use App\Models\Sp2b;
use App\Models\Spk;
use App\Models\Spmth;
use App\Models\Sptj;
use App\Models\Sts;
use App\Models\SuratPesanan;
use App\Models\TandaTerima;
use InvalidArgumentException;

/**
 * Central configuration for budget variants.
 *
 * This is the SINGLE SOURCE OF TRUTH for all variant-specific
 * model classes, table names, FK names, route prefixes, and titles.
 *
 * Variants:
 *   - reguler       : BOSP Reguler (default)
 *   - kinerja       : BOSP Kinerja
 *   - silpa         : SiLPA BOSP Reguler
 *   - kinerja_silpa : SiLPA BOSP Kinerja
 *   - bosda         : BOS Daerah (tanpa sinkronisasi ARKAS, pencairan per tahap)
 */
class VariantConfig
{
    // ─── Variant Constants ─────────────────────────────────────────
    const REGULER = 'reguler';

    const KINERJA = 'kinerja';

    const SILPA = 'silpa';

    const KINERJA_SILPA = 'kinerja_silpa';

    const BOSDA = 'bosda';

    const VARIANTS = [self::REGULER, self::KINERJA, self::SILPA, self::KINERJA_SILPA, self::BOSDA];

    // ─── Model Resolution ──────────────────────────────────────────

    /**
     * Returns model class for a given domain concept and variant.
     *
     * @param  string  $concept  Domain concept key (e.g. 'penganggaran', 'bku', 'rkas')
     * @param  string  $variant  One of the VARIANT constants
     * @return string Fully qualified model class name
     *
     * @throws InvalidArgumentException if concept/variant combination is unknown
     */
    public static function getModelClass(string $concept, string $variant): ?string
    {
        self::validateVariant($variant);

        $map = self::modelMap();
        if (! array_key_exists($concept, $map)) {
            throw new InvalidArgumentException(
                "Unknown concept: {$concept}. ".
                'Available concepts: '.implode(', ', array_keys($map))
            );
        }

        if (! array_key_exists($variant, $map[$concept])) {
            return null;
        }

        return $map[$concept][$variant];
    }

    /**
     * Returns ALL model classes for a given domain concept (all variants).
     */
    public static function getAllModelClasses(string $concept): array
    {
        $map = self::modelMap();

        return $map[$concept] ?? throw new InvalidArgumentException("Unknown concept: {$concept}");
    }

    // ─── Foreign Key Resolution ────────────────────────────────────

    /**
     * Returns the foreign key name for the penganggaran relationship in a given variant.
     */
    public static function penganggaranFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'penganggaran_id',
            self::KINERJA => 'kinerja_penganggaran_id',
            self::SILPA => 'silpa_penganggaran_id',
            self::KINERJA_SILPA => 'kinerja_silpa_penganggaran_id',
            self::BOSDA => 'bosda_penganggaran_id',
        };
    }

    /**
     * Returns the foreign key name for the BKU relationship in a given variant.
     */
    public static function bkuFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'buku_kas_umum_id',
            self::KINERJA => 'kinerja_buku_kas_umum_id',
            self::SILPA => 'silpa_buku_kas_umum_id',
            self::KINERJA_SILPA => 'kinerja_silpa_buku_kas_umum_id',
            self::BOSDA => 'bosda_buku_kas_umum_id',
        };
    }

    /**
     * Returns the foreign key name for the BAST relationship in a given variant.
     */
    public static function bastFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'bast_id',
            self::KINERJA => 'kinerja_bast_id',
            self::SILPA => 'silpa_bast_id',
            self::KINERJA_SILPA => 'kinerja_silpa_bast_id',
            self::BOSDA => 'bosda_bast_id',
        };
    }

    /**
     * Returns the pivot table name linking BAST and BKU records in a given variant.
     */
    public static function bastPivotTable(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'bast_buku_kas_umums',
            self::KINERJA => 'kinerja_bast_buku_kas_umums',
            self::SILPA => 'silpa_bast_buku_kas_umums',
            self::KINERJA_SILPA => 'kinerja_silpa_bast_buku_kas_umums',
            self::BOSDA => 'bosda_bast_buku_kas_umums',
        };
    }

    /**
     * Returns the foreign key name for the Surat Pesanan relationship in a given variant.
     */
    public static function suratPesananFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'surat_pesanan_id',
            self::KINERJA => 'kinerja_surat_pesanan_id',
            self::SILPA => 'silpa_surat_pesanan_id',
            self::KINERJA_SILPA => 'kinerja_silpa_surat_pesanan_id',
            self::BOSDA => 'bosda_surat_pesanan_id',
        };
    }

    /**
     * Returns the pivot table name linking Surat Pesanan and BKU records in a given variant.
     */
    public static function suratPesananPivotTable(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'surat_pesanan_buku_kas_umums',
            self::KINERJA => 'kinerja_surat_pesanan_buku_kas_umums',
            self::SILPA => 'silpa_surat_pesanan_buku_kas_umums',
            self::KINERJA_SILPA => 'kinerja_silpa_surat_pesanan_buku_kas_umums',
            self::BOSDA => 'bosda_surat_pesanan_buku_kas_umums',
        };
    }

    /**
     * Returns the foreign key name for the BAP relationship in a given variant.
     */
    public static function bapFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'bap_id',
            self::KINERJA => 'kinerja_bap_id',
            self::SILPA => 'silpa_bap_id',
            self::KINERJA_SILPA => 'kinerja_silpa_bap_id',
            self::BOSDA => 'bosda_bap_id',
        };
    }

    /**
     * Returns the pivot table name linking BAP and BKU records in a given variant.
     */
    public static function bapPivotTable(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'bap_buku_kas_umums',
            self::KINERJA => 'kinerja_bap_buku_kas_umums',
            self::SILPA => 'silpa_bap_buku_kas_umums',
            self::KINERJA_SILPA => 'kinerja_silpa_bap_buku_kas_umums',
            self::BOSDA => 'bosda_bap_buku_kas_umums',
        };
    }

    /**
     * Returns the foreign key name for the SHP relationship in a given variant.
     */
    public static function shpFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'shp_id',
            self::KINERJA => 'kinerja_shp_id',
            self::SILPA => 'silpa_shp_id',
            self::KINERJA_SILPA => 'kinerja_silpa_shp_id',
            self::BOSDA => 'bosda_shp_id',
        };
    }

    /**
     * Returns the pivot table name linking SHP and BKU records in a given variant.
     */
    public static function shpPivotTable(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'shp_buku_kas_umums',
            self::KINERJA => 'kinerja_shp_buku_kas_umums',
            self::SILPA => 'silpa_shp_buku_kas_umums',
            self::KINERJA_SILPA => 'kinerja_silpa_shp_buku_kas_umums',
            self::BOSDA => 'bosda_shp_buku_kas_umums',
        };
    }

    /**
     * Returns the foreign key name for the Penerimaan Dana relationship in a given variant.
     */
    public static function penerimaanDanaFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'penerimaan_dana_id',
            self::KINERJA => 'kinerja_penerimaan_dana_id',
            self::SILPA => 'silpa_penerimaan_dana_id',
            self::KINERJA_SILPA => 'kinerja_silpa_penerimaan_dana_id',
            self::BOSDA => 'bosda_penerimaan_dana_id',
        };
    }

    /**
     * Returns the foreign key name for the BKU Uraian Detail relationship in a given variant.
     */
    public static function bkuUraianDetailFk(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'bku_uraian_detail_id',
            self::KINERJA => 'kinerja_bku_uraian_detail_id',
            self::SILPA => 'silpa_bku_uraian_detail_id',
            self::KINERJA_SILPA => 'kinerja_silpa_bku_uraian_detail_id',
            self::BOSDA => 'bosda_bku_uraian_detail_id',
        };
    }

    /**
     * Menentukan apakah varian ini mendukung penarikan/pengecekan data dari database ARKAS.
     */
    public static function supportsArkas(string $variant): bool
    {
        self::validateVariant($variant);

        return $variant !== self::BOSDA;
    }

    /**
     * Memetakan varian newSIKAS ke id_ref_sumber_dana pada database ARKAS.
     * Mengembalikan null untuk varian non-ARKAS (seperti BOS Daerah).
     */
    public static function arkasSumberDanaId(string $variant): ?int
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 1,
            self::KINERJA => 12,
            self::SILPA => 33,
            self::KINERJA_SILPA => 35,
            self::BOSDA => null,
        };
    }

    // ─── Penerimaan Dana (sumber_dana) ──────────────────────────────

    /**
     * Nilai sumber_dana yang valid untuk formulir Penerimaan Dana per varian.
     *
     * Reguler, Kinerja, dan BOS Daerah memiliki dua tahap; SiLPA hanya satu nilai.
     */
    public static function sumberDanaOptions(string $variant): array
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => ['Bosp Reguler Tahap 1', 'Bosp Reguler Tahap 2'],
            self::KINERJA => ['Bosp Kinerja Tahap 1', 'Bosp Kinerja Tahap 2'],
            self::SILPA => ['SiLPA BOSP Reguler'],
            self::KINERJA_SILPA => ['SiLPA BOSP Kinerja'],
            self::BOSDA => ['BOS Daerah Tahap 1', 'BOS Daerah Tahap 2'],
        };
    }

    /**
     * Nilai sumber_dana tahap awal yang membawa saldo_awal carryover.
     *
     * Berlaku khusus untuk BOSP Reguler (Tahap 1). BOS Daerah tidak menggunakan SiLPA / saldo_awal.
     */
    public static function sumberDanaTahap1(string $variant): ?string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'Bosp Reguler Tahap 1',
            default => null,
        };
    }

    /**
     * Nilai sumber_dana "Tahap 2" (digunakan untuk opsi tahap 2 & gating bulan Juli-Desember bila berlaku).
     */
    public static function sumberDanaTahap2(string $variant): ?string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'Bosp Reguler Tahap 2',
            self::KINERJA => 'Bosp Kinerja Tahap 2',
            self::BOSDA => 'BOS Daerah Tahap 2',
            default => null,
        };
    }

    /**
     * Mengecek apakah sumber_dana adalah tahap awal pembawa carryover saldo_awal untuk varian ini.
     */
    public static function isInitialCarryoverStage(string $variant, ?string $sumberDana): bool
    {
        self::validateVariant($variant);

        if (! is_string($sumberDana) || $sumberDana === '') {
            return false;
        }

        return match ($variant) {
            self::REGULER => $sumberDana === 'Bosp Reguler Tahap 1',
            default => false,
        };
    }

    /**
     * Kolom penghubung RKAS pada tabel *_buku_kas_umum_uraian_details.
     *
     * Reguler & Kinerja memakai dua kolom (*_rkas_id untuk Tahap 1, *_rkas_perubahan_id untuk Tahap 2).
     * Varian SiLPA dan BOS Daerah hanya memakai satu kolom *_rkas_id untuk seluruh tahap.
     */
    public static function uraianDetailRkasFk(string $variant, bool $isTahap2 = false): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => $isTahap2 ? 'rkas_perubahan_id' : 'rkas_id',
            self::KINERJA => $isTahap2 ? 'kinerja_rkas_perubahan_id' : 'kinerja_rkas_id',
            self::SILPA => 'silpa_rkas_id',
            self::KINERJA_SILPA => 'kinerja_silpa_rkas_id',
            self::BOSDA => 'bosda_rkas_id',
        };
    }

    // ─── Capability Flags ──────────────────────────────────────────

    /**
     * Menentukan apakah varian ini mendukung dokumen RKAS Perubahan.
     */
    public static function supportsRkasPerubahan(string $variant): bool
    {
        self::validateVariant($variant);

        return in_array($variant, [self::REGULER, self::KINERJA], true);
    }

    /**
     * Menentukan apakah akses BKU bulan Juli-Desember wajib menunggu penerimaan Tahap 2 (atau pagu penuh).
     */
    public static function requiresTahap2ForSemester2(string $variant): bool
    {
        self::validateVariant($variant);

        return in_array($variant, [self::REGULER, self::KINERJA], true);
    }

    /**
     * Menentukan apakah perencanaan RKAS memakai target pembagian 50%/50% per semester.
     */
    public static function enforcesHalfYearSplit(string $variant): bool
    {
        self::validateVariant($variant);

        return $variant !== self::BOSDA;
    }

    /**
     * Menentukan apakah periode realisasi Tahap 1 vs Tahap 2 di laporan memakai cutoff tanggal terima Tahap 2.
     */
    public static function usesDynamicTahapDateCutoff(string $variant): bool
    {
        self::validateVariant($variant);

        return $variant === self::BOSDA;
    }

    // ─── Route Resolution ──────────────────────────────────────────

    /**
     * Returns the URL/route prefix for a given variant.
     * Example: 'kinerja' → 'kinerja-'
     */
    public static function routePrefix(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => '',
            self::KINERJA => 'kinerja-',
            self::SILPA => 'silpa-',
            self::KINERJA_SILPA => 'kinerja-silpa-',
            self::BOSDA => 'bosda-',
        };
    }

    /**
     * Daftar prefix route non-reguler yang diurutkan dari terpanjang ke terpendek
     * agar 'kinerja-silpa-' selalu dicocokkan sebelum 'kinerja-'.
     *
     * @return array<int, string>
     */
    public static function nonRegulerRoutePrefixes(): array
    {
        $prefixes = [];
        foreach (self::VARIANTS as $variant) {
            $prefix = self::routePrefix($variant);
            if ($prefix !== '') {
                $prefixes[] = $prefix;
            }
        }

        usort($prefixes, static fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $prefixes;
    }

    /**
     * Returns the route name prefix for a given variant.
     * Example: 'kinerja' → 'kinerja-'
     */
    public static function routeNamePrefix(string $variant): string
    {
        return self::routePrefix($variant);
    }

    /**
     * Build a full route name for a given variant and base route name.
     * Example: routeName('kinerja', 'bku.store') → 'kinerja-bku.store'
     */
    public static function routeName(string $variant, string $baseRouteName): string
    {
        return self::routePrefix($variant).$baseRouteName;
    }

    // ─── Display / UI ──────────────────────────────────────────────

    /**
     * Returns the display title for a given variant.
     */
    public static function title(string $variant): string
    {
        self::validateVariant($variant);

        return match ($variant) {
            self::REGULER => 'BOSP Reguler',
            self::KINERJA => 'BOSP Kinerja',
            self::SILPA => 'SiLPA BOSP Reguler',
            self::KINERJA_SILPA => 'SiLPA BOSP Kinerja',
            self::BOSDA => 'BOS Daerah',
        };
    }

    /**
     * Returns the Inertia page component prefix for a given variant.
     * Used when rendering: Inertia::render($pagePrefix . 'Penatausahaan/Bku', ...)
     */
    public static function pagePrefix(string $variant): string
    {
        self::validateVariant($variant);

        // All variants now share the same frontend components!
        return '';
    }

    // ─── Validation ────────────────────────────────────────────────

    /**
     * Validates that a variant string is one of the known variants.
     *
     * @throws InvalidArgumentException if variant is unknown
     */
    public static function validateVariant(string $variant): void
    {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException(
                "Unknown variant: '{$variant}'. Must be one of: ".implode(', ', self::VARIANTS)
            );
        }
    }

    /**
     * Check if a variant string is valid.
     */
    public static function isValid(string $variant): bool
    {
        return in_array($variant, self::VARIANTS, true);
    }

    // ─── Model Map ─────────────────────────────────────────────────

    /**
     * Master mapping of domain concepts to variant model classes.
     *
     * Each key is a domain concept (lowercase), each value is an array
     * mapping variant constants to fully-qualified model class names.
     */
    private static function modelMap(): array
    {
        return [
            // ── Core ────────────────────────────────────────
            'penganggaran' => [
                self::REGULER => Penganggaran::class,
                self::KINERJA => KinerjaPenganggaran::class,
                self::SILPA => SilpaPenganggaran::class,
                self::KINERJA_SILPA => KinerjaSilpaPenganggaran::class,
                self::BOSDA => BosdaPenganggaran::class,
            ],
            'rkas' => [
                self::REGULER => Rkas::class,
                self::KINERJA => KinerjaRkas::class,
                self::SILPA => SilpaRkas::class,
                self::KINERJA_SILPA => KinerjaSilpaRkas::class,
                self::BOSDA => BosdaRkas::class,
            ],
            'rkas_perubahan' => [
                self::REGULER => RkasPerubahan::class,
                self::KINERJA => KinerjaRkasPerubahan::class,
                // Silpa, KinerjaSilpa, and Bosda do not use RKAS Perubahan
            ],

            // ── Penatausahaan ───────────────────────────────
            'bku' => [
                self::REGULER => BukuKasUmum::class,
                self::KINERJA => KinerjaBukuKasUmum::class,
                self::SILPA => SilpaBukuKasUmum::class,
                self::KINERJA_SILPA => KinerjaSilpaBukuKasUmum::class,
                self::BOSDA => BosdaBukuKasUmum::class,
            ],
            'buku_kas_umum' => [
                self::REGULER => BukuKasUmum::class,
                self::KINERJA => KinerjaBukuKasUmum::class,
                self::SILPA => SilpaBukuKasUmum::class,
                self::KINERJA_SILPA => KinerjaSilpaBukuKasUmum::class,
                self::BOSDA => BosdaBukuKasUmum::class,
            ],
            'bku_uraian_detail' => [
                self::REGULER => BukuKasUmumUraianDetail::class,
                self::KINERJA => KinerjaBukuKasUmumUraianDetail::class,
                self::SILPA => SilpaBukuKasUmumUraianDetail::class,
                self::KINERJA_SILPA => KinerjaSilpaBukuKasUmumUraianDetail::class,
                self::BOSDA => BosdaBukuKasUmumUraianDetail::class,
            ],
            'buku_kas_umum_uraian_detail' => [
                self::REGULER => BukuKasUmumUraianDetail::class,
                self::KINERJA => KinerjaBukuKasUmumUraianDetail::class,
                self::SILPA => SilpaBukuKasUmumUraianDetail::class,
                self::KINERJA_SILPA => KinerjaSilpaBukuKasUmumUraianDetail::class,
                self::BOSDA => BosdaBukuKasUmumUraianDetail::class,
            ],
            'penerimaan_dana' => [
                self::REGULER => PenerimaanDana::class,
                self::KINERJA => KinerjaPenerimaanDana::class,
                self::SILPA => SilpaPenerimaanDana::class,
                self::KINERJA_SILPA => KinerjaSilpaPenerimaanDana::class,
                self::BOSDA => BosdaPenerimaanDana::class,
            ],
            'penarikan_tunai' => [
                self::REGULER => PenarikanTunai::class,
                self::KINERJA => KinerjaPenarikanTunai::class,
                self::SILPA => SilpaPenarikanTunai::class,
                self::KINERJA_SILPA => KinerjaSilpaPenarikanTunai::class,
                self::BOSDA => BosdaPenarikanTunai::class,
            ],
            'setor_tunai' => [
                self::REGULER => SetorTunai::class,
                self::KINERJA => KinerjaSetorTunai::class,
                self::SILPA => SilpaSetorTunai::class,
                self::KINERJA_SILPA => KinerjaSilpaSetorTunai::class,
                self::BOSDA => BosdaSetorTunai::class,
            ],

            // ── Fitur Pelengkap ─────────────────────────────
            'kwitansi' => [
                self::REGULER => Kwitansi::class,
                self::KINERJA => KinerjaKwitansi::class,
                self::SILPA => SilpaKwitansi::class,
                self::KINERJA_SILPA => KinerjaSilpaKwitansi::class,
                self::BOSDA => BosdaKwitansi::class,
            ],
            'tanda_terima' => [
                self::REGULER => TandaTerima::class,
                self::KINERJA => KinerjaTandaTerima::class,
                self::SILPA => SilpaTandaTerima::class,
                self::KINERJA_SILPA => KinerjaSilpaTandaTerima::class,
                self::BOSDA => BosdaTandaTerima::class,
            ],
            'dokumen' => [
                self::REGULER => Dokumen::class,
                self::KINERJA => KinerjaDokumen::class,
                self::SILPA => SilpaDokumen::class,
                self::KINERJA_SILPA => KinerjaSilpaDokumen::class,
                self::BOSDA => BosdaDokumen::class,
            ],
            'bast' => [
                self::REGULER => Bast::class,
                self::KINERJA => KinerjaBast::class,
                self::SILPA => SilpaBast::class,
                self::KINERJA_SILPA => KinerjaSilpaBast::class,
                self::BOSDA => BosdaBast::class,
            ],
            'surat_pesanan' => [
                self::REGULER => SuratPesanan::class,
                self::KINERJA => KinerjaSuratPesanan::class,
                self::SILPA => SilpaSuratPesanan::class,
                self::KINERJA_SILPA => KinerjaSilpaSuratPesanan::class,
                self::BOSDA => BosdaSuratPesanan::class,
            ],
            'shp' => [
                self::REGULER => Shp::class,
                self::KINERJA => KinerjaShp::class,
                self::SILPA => SilpaShp::class,
                self::KINERJA_SILPA => KinerjaSilpaShp::class,
                self::BOSDA => BosdaShp::class,
            ],
            'bap' => [
                self::REGULER => Bap::class,
                self::KINERJA => KinerjaBap::class,
                self::SILPA => SilpaBap::class,
                self::KINERJA_SILPA => KinerjaSilpaBap::class,
                self::BOSDA => BosdaBap::class,
            ],
            'spk' => [
                self::REGULER => Spk::class,
                self::KINERJA => KinerjaSpk::class,
                self::SILPA => SilpaSpk::class,
                self::KINERJA_SILPA => KinerjaSilpaSpk::class,
                self::BOSDA => BosdaSpk::class,
            ],

            // ── Laporan ─────────────────────────────────────
            'spmth' => [
                self::REGULER => Spmth::class,
                self::KINERJA => KinerjaSpmth::class,
                self::SILPA => SilpaSpmth::class,
                self::KINERJA_SILPA => KinerjaSilpaSpmth::class,
                self::BOSDA => BosdaSpmth::class,
            ],
            'sptj' => [
                self::REGULER => Sptj::class,
                self::KINERJA => KinerjaSptj::class,
                self::SILPA => SilpaSptj::class,
                self::KINERJA_SILPA => KinerjaSilpaSptj::class,
                self::BOSDA => BosdaSptj::class,
            ],
            'sp2b' => [
                self::REGULER => Sp2b::class,
                self::KINERJA => KinerjaSp2b::class,
                self::SILPA => SilpaSp2b::class,
                self::KINERJA_SILPA => KinerjaSilpaSp2b::class,
                self::BOSDA => BosdaSp2b::class,
            ],
            'lph' => [
                self::REGULER => Lph::class,
                self::KINERJA => KinerjaLph::class,
                self::SILPA => SilpaLph::class,
                self::KINERJA_SILPA => KinerjaSilpaLph::class,
                self::BOSDA => BosdaLph::class,
            ],
            'sts' => [
                self::REGULER => Sts::class,
                self::KINERJA => KinerjaSts::class,
                self::SILPA => SilpaSts::class,
                self::KINERJA_SILPA => KinerjaSilpaSts::class,
                self::BOSDA => BosdaSts::class,
            ],

            // ── Rekaman Perubahan ────────────────────────────
            'rekaman_perubahan' => [
                self::REGULER => RekamanPerubahan::class,
                self::KINERJA => KinerjaRekamanPerubahan::class,
            ],
        ];
    }
}
