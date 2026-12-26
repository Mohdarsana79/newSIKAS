<?php

namespace App\Services\Canvas;

use App\Config\VariantConfig;
use App\Http\Controllers\BeritaAcaraPenutupanController;
use App\Http\Controllers\BhmController;
use App\Http\Controllers\BhpController;
use App\Http\Controllers\BukuBankController;
use App\Http\Controllers\BukuKasPembantuTunaiController;
use App\Http\Controllers\BukuKasUmumController;
use App\Http\Controllers\BukuPajakController;
use App\Http\Controllers\BukuRobController;
use App\Http\Controllers\LaporanPenutupanKasController;
use App\Http\Controllers\RegistrasiPenutupanKasController;
use App\Http\Controllers\RekapitulasiRealisasiController;
use App\Models\KwitansiPerjis;
use App\Models\PbdPlan;
use App\Models\RefPtk;
use App\Models\RekeningKoran;
use App\Models\SarprasBarang;
use App\Models\SarprasKebutuhan;
use App\Models\SarprasRuangan;
use App\Models\SekolahProfile;
use App\Models\SkDokumen;
use App\Models\Sppd;
use App\Services\RkaRekapService;
use App\Services\RkasPaymentDetailService;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CanvasDataService
{
    /** @var array<int, string> */
    public const VALID_BLOCKS = [
        'cover_sekolah',
        'ringkasan_eksekutif',
        'catatan_rapat',
        'rka_tahapan',
        'rka_tahapan_v1',
        'rka_tahapan_v2',
        'rka_rekap',
        'lembar_kerja_221',
        'rka_bulanan',
        'rka_rincian',
        'grafik_anggaran',
        'alur_kas',
        'detail_pembayaran',
        'realisasi_bku',
        'rekap_kas_pajak',
        // 12 Buku Rekapitulasi BKU (Penatausahaan/Rekapitulasi.tsx)
        'bkp_bank',
        'bkp_pembantu',
        'bkp_umum',
        'bkp_pajak',
        'bkp_rob',
        'bkp_reg',
        'ba_penutupan',
        'lpkb',
        'rekap_realisasi',
        'rekap_realisasi_rekening',
        'bhp',
        'bhm',
        // 5 Laporan Resmi Pertanggungjawaban & STS
        'laporan_sp2b',
        'laporan_sptj',
        'laporan_spmth',
        'laporan_lph',
        'status_sts',
        // Administrasi SPJ & Data PTK
        'kelengkapan_spj',
        'ringkasan_ptk',
        // PBD & Sarpras & Penutup
        'ringkasan_pbd',
        'ringkasan_sarpras',
        'penutup_pengesahan',
    ];

    /** @var array<string, string> */
    public const LK221_HIERARCHY = [
        '5' => 'BELANJA',
        '5.1' => 'BELANJA OPERASI',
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
    public const MONTHS = [
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];

    /** @var array<int, string> */
    public const TAHAP_1_MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni'];

    /** @var array<int, string> */
    public const TAHAP_2_MONTHS = ['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** @var array<string, string> */
    public const SNP_LABELS = [
        '01' => 'Pengembangan Kompetensi Lulusan',
        '02' => 'Pengembangan Standar Isi',
        '03' => 'Pengembangan Standar Proses',
        '04' => 'Pengembangan Pendidik dan Tenaga Kependidikan',
        '05' => 'Pengembangan Sarana dan Prasarana Sekolah',
        '06' => 'Pengembangan Standar Pengelolaan',
        '07' => 'Pengembangan Standar Pembiayaan',
        '08' => 'Pengembangan dan Implementasi Sistem Penilaian',
    ];

    /** @var array<string, bool> */
    private array $tableExistsCache = [];

    public function __construct(
        private readonly RkaRekapService $rkaRekapService,
        private readonly RkasPaymentDetailService $paymentDetailService,
    ) {}

    /**
     * Metadata awal untuk halaman Studio SIKAS Canvas.
     *
     * @return array<string, mixed>
     */
    public function getInitialMeta(): array
    {
        $sekolah = $this->resolveSekolahProfile();
        $yearsSet = [];
        $availability = [];

        foreach (VariantConfig::VARIANTS as $variant) {
            $pengClass = VariantConfig::getModelClass('penganggaran', $variant);
            if ($pengClass === null || ! $this->hasModelTable($pengClass)) {
                continue;
            }

            $rows = $pengClass::query()
                ->select(['id', 'tahun_anggaran', 'pagu_anggaran'])
                ->orderByDesc('tahun_anggaran')
                ->orderByDesc('id')
                ->get();

            $fk = VariantConfig::penganggaranFk($variant);
            $rkasClass = VariantConfig::getModelClass('rkas', $variant);
            $rkasPerubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            $bkuClass = VariantConfig::getModelClass('bku', $variant);

            $rkasIds = ($rkasClass !== null && $this->hasModelTable($rkasClass))
                ? $rkasClass::query()->select($fk)->distinct()->pluck($fk)->map(fn ($id) => (int) $id)->flip()->all()
                : [];
            $perubahanIds = ($rkasPerubahanClass !== null && $this->hasModelTable($rkasPerubahanClass))
                ? $rkasPerubahanClass::query()->select($fk)->distinct()->pluck($fk)->map(fn ($id) => (int) $id)->flip()->all()
                : [];
            $bkuIds = ($bkuClass !== null && $this->hasModelTable($bkuClass))
                ? $bkuClass::query()->select($fk)->distinct()->pluck($fk)->map(fn ($id) => (int) $id)->flip()->all()
                : [];

            foreach ($rows as $row) {
                $year = (int) $row->tahun_anggaran;
                if ($year <= 0) {
                    continue;
                }
                $yearsSet[$year] = true;

                // Ambil record terbaru jika ada duplikat tahun
                if (isset($availability[$year][$variant])) {
                    continue;
                }

                $id = (int) $row->id;
                $availability[$year][$variant] = [
                    'penganggaran_id' => $id,
                    'has_awal' => isset($rkasIds[$id]),
                    'has_perubahan' => isset($perubahanIds[$id]),
                    'has_bku' => isset($bkuIds[$id]),
                    'pagu' => round((float) ($row->pagu_anggaran ?? 0), 2),
                ];
            }
        }

        if ($this->hasModelTable(PbdPlan::class)) {
            foreach (PbdPlan::query()->pluck('tahun_perencanaan') as $year) {
                $y = (int) $year;
                if ($y >= 2000 && $y <= 2100) {
                    $yearsSet[$y] = true;
                }
            }
        }

        if ($this->hasModelTable(SarprasKebutuhan::class)) {
            foreach (SarprasKebutuhan::query()->pluck('tahun_rencana') as $year) {
                $y = (int) $year;
                if ($y >= 2000 && $y <= 2100) {
                    $yearsSet[$y] = true;
                }
            }
        }

        $years = array_keys($yearsSet);
        rsort($years);
        if (empty($years)) {
            $years = [(int) now()->year];
        }

        // Pastikan seluruh 5 varian memiliki entri di availability per tahun
        foreach ($years as $year) {
            foreach (VariantConfig::VARIANTS as $variant) {
                if (! isset($availability[$year][$variant])) {
                    $availability[$year][$variant] = [
                        'penganggaran_id' => null,
                        'has_awal' => false,
                        'has_perubahan' => false,
                        'has_bku' => false,
                        'pagu' => 0.0,
                    ];
                }
            }
        }

        $variants = [];
        foreach (VariantConfig::VARIANTS as $variant) {
            $variants[] = [
                'key' => $variant,
                'title' => VariantConfig::title($variant),
            ];
        }
        $variants[] = [
            'key' => 'all',
            'title' => 'Gabungan 5 Varian',
        ];

        $defaultYear = $years[0];
        $defaultVariant = VariantConfig::REGULER;
        foreach (VariantConfig::VARIANTS as $v) {
            $info = $availability[$defaultYear][$v] ?? null;
            if ($info && ($info['penganggaran_id'] !== null)) {
                $defaultVariant = $v;
                break;
            }
        }

        return [
            'sekolah' => $sekolah,
            'years' => $years,
            'availability' => $availability,
            'variants' => $variants,
            'defaultYear' => $defaultYear,
            'defaultVariant' => $defaultVariant,
            'defaultRkasMode' => 'awal',
        ];
    }

    /**
     * Ambil payload data untuk satu blok presentasi.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function getBlockData(string $blockKey, array $params): array
    {
        $year = isset($params['year']) ? (int) $params['year'] : (int) now()->year;
        if ($year < 2000 || $year > 2100) {
            $year = (int) now()->year;
        }

        $rawVariant = (string) ($params['variant'] ?? VariantConfig::REGULER);
        $variant = ($rawVariant === 'all' || VariantConfig::isValid($rawVariant))
            ? $rawVariant
            : VariantConfig::REGULER;

        $rkasMode = ($params['rkas_mode'] ?? 'awal') === 'perubahan' ? 'perubahan' : 'awal';
        $rawTahap = (string) ($params['tahap'] ?? 'all');
        $tahap = in_array($rawTahap, ['all', '1', '2'], true) ? $rawTahap : 'all';

        $rawBulan = (string) ($params['bulan'] ?? 'Semua');
        $bulan = in_array($rawBulan, self::MONTHS, true) ? $rawBulan : 'Semua';

        $rawPeriodeType = (string) ($params['periode_type'] ?? 'tahunan');
        $periodeType = in_array($rawPeriodeType, ['bulanan', 'tahap', 'tahunan'], true)
            ? $rawPeriodeType
            : 'tahunan';

        $rawFormat = (string) ($params['tahapan_format'] ?? '');
        $defaultFormat = match ($blockKey) {
            'rka_tahapan_v1' => 'tahapan_v1',
            'rka_tahapan_v2' => 'tahapan_v2',
            default => 'tahapan',
        };
        $tahapanFormat = in_array($rawFormat, ['tahapan', 'tahapan_v1', 'tahapan_v2'], true)
            ? $rawFormat
            : $defaultFormat;

        $programCode = trim((string) ($params['program_code'] ?? 'all'));
        if ($programCode === '') {
            $programCode = 'all';
        }
        $uraianMode = ($params['uraian_mode'] ?? 'sikas') === 'arkas' ? 'arkas' : 'sikas';

        $activeVariants = $variant === 'all' ? VariantConfig::VARIANTS : [$variant];
        $variantTitle = $variant === 'all' ? 'Gabungan 5 Varian' : VariantConfig::title($variant);

        $meta = [
            'year' => $year,
            'variant' => $variant,
            'variant_title' => $variantTitle,
            'rkas_mode' => $rkasMode,
            'tahap' => $tahap,
            'bulan' => $bulan,
            'periode_type' => $periodeType,
            'tahapan_format' => $tahapanFormat,
            'program_code' => $programCode,
            'uraian_mode' => $uraianMode,
            'updated_at' => now()->toIso8601String(),
        ];

        $result = match ($blockKey) {
            'cover_sekolah' => $this->buildCoverSekolah($year, $activeVariants, $rkasMode),
            'ringkasan_eksekutif' => $this->buildRingkasanEksekutif($year, $rkasMode),
            'catatan_rapat' => [
                'empty' => false,
                'message' => null,
                'data' => ['editable' => true],
            ],
            'rka_tahapan' => $this->buildOfficialTahapanData($year, $activeVariants, $rkasMode, $tahapanFormat, $tahap, $bulan, $programCode, $uraianMode),
            'rka_tahapan_v1' => $this->buildOfficialTahapanData($year, $activeVariants, $rkasMode, 'tahapan_v1', $tahap, $bulan, $programCode, $uraianMode),
            'rka_tahapan_v2' => $this->buildOfficialTahapanData($year, $activeVariants, 'perubahan', 'tahapan_v2', $tahap, $bulan, $programCode, $uraianMode),
            'rka_rekap' => $this->buildRkaRekap($year, $activeVariants, $rkasMode, $tahap, $bulan),
            'lembar_kerja_221' => $this->buildLembarKerja221($year, $activeVariants, $rkasMode, $uraianMode),
            'rka_bulanan' => $this->buildRkaBulanan($year, $activeVariants, $rkasMode, $bulan, $programCode, $uraianMode),
            'rka_rincian' => $this->buildRkaRincian($year, $activeVariants, $rkasMode, $uraianMode),
            'grafik_anggaran' => $this->buildGrafikAnggaran($year, $activeVariants, $rkasMode, $tahap, $bulan),
            'alur_kas' => $this->buildAlurKas($year, $activeVariants, $rkasMode),
            'detail_pembayaran' => $this->buildDetailPembayaran($year, $activeVariants, $rkasMode, $tahap, $bulan),
            'realisasi_bku' => $this->buildRealisasiBku($year, $activeVariants, $rkasMode),
            'rekap_kas_pajak' => $this->buildRekapKasPajak($year, $activeVariants),
            // 12 Buku Rekapitulasi BKU
            'bkp_bank' => $this->buildBkpBank($year, $variant, $bulan),
            'bkp_pembantu' => $this->buildBkpPembantu($year, $variant, $bulan),
            'bkp_umum' => $this->buildBkpUmum($year, $variant, $bulan),
            'bkp_pajak' => $this->buildBkpPajak($year, $variant, $bulan),
            'bkp_rob' => $this->buildBkpRob($year, $variant, $bulan),
            'bkp_reg' => $this->buildBkpReg($year, $variant, $bulan),
            'ba_penutupan' => $this->buildBaPenutupan($year, $variant, $bulan),
            'lpkb' => $this->buildLpkb($year, $variant, $bulan),
            'rekap_realisasi' => $this->buildRekapRealisasi($year, $variant, $periodeType, $tahap, $bulan),
            'rekap_realisasi_rekening' => $this->buildRekapRealisasiRekening($year, $variant, $tahap),
            'bhp' => $this->buildBhpOrBhm('bhp', $year, $variant, $periodeType, $tahap, $bulan),
            'bhm' => $this->buildBhpOrBhm('bhm', $year, $variant, $periodeType, $tahap, $bulan),
            // 5 Laporan Resmi & STS
            'laporan_sp2b' => $this->buildLaporanSp2b($year, $activeVariants),
            'laporan_sptj' => $this->buildLaporanSptj($year, $activeVariants),
            'laporan_spmth' => $this->buildLaporanSpmth($year, $activeVariants),
            'laporan_lph' => $this->buildLaporanLph($year, $activeVariants),
            'status_sts' => $this->buildStatusSts($year, $activeVariants),
            // Administrasi SPJ & PTK
            'kelengkapan_spj' => $this->buildKelengkapanSpj($year, $activeVariants),
            'ringkasan_ptk' => $this->buildRingkasanPtk($year),
            // PBD & Sarpras & Penutup
            'ringkasan_pbd' => $this->buildRingkasanPbd($year),
            'ringkasan_sarpras' => $this->buildRingkasanSarpras($year),
            'penutup_pengesahan' => $this->buildPenutupPengesahan($year, $activeVariants),
            default => [
                'empty' => true,
                'message' => 'Blok presentasi tidak dikenal.',
                'data' => [],
            ],
        };

        return [
            'success' => true,
            'block_key' => $blockKey,
            'meta' => $meta,
            'empty' => (bool) ($result['empty'] ?? false),
            'message' => $result['message'] ?? null,
            'data' => $result['data'] ?? [],
        ];
    }

    // ─── Block Builders ───────────────────────────────────────────

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildCoverSekolah(int $year, array $variants, string $rkasMode): array
    {
        $sekolah = $this->resolveSekolahProfile();
        $totalPagu = 0.0;
        $activeCount = 0;
        $kepalaSekolah = null;
        $bendahara = null;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $activeCount++;
            $totalPagu += (float) ($peng->pagu_anggaran ?? 0);
            if (! $kepalaSekolah && ! empty($peng->kepala_sekolah)) {
                $kepalaSekolah = (string) $peng->kepala_sekolah;
            }
            if (! $bendahara && ! empty($peng->bendahara)) {
                $bendahara = (string) $peng->bendahara;
            }
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'sekolah' => $sekolah,
                'total_pagu' => round($totalPagu, 2),
                'active_variants_count' => $activeCount,
                'kepala_sekolah' => $kepalaSekolah,
                'bendahara' => $bendahara,
                'rkas_mode' => $rkasMode,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRingkasanEksekutif(int $year, string $rkasMode): array
    {
        $items = [];
        $totalPagu = 0.0;
        $totalRencana = 0.0;
        $totalDiterima = 0.0;
        $totalRealisasi = 0.0;
        $activeVariants = 0;

        foreach (VariantConfig::VARIANTS as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            $pagu = $peng ? (float) ($peng->pagu_anggaran ?? 0) : 0.0;
            $rencana = 0.0;
            $diterima = 0.0;
            $realisasi = 0.0;
            $hasData = $peng !== null;
            $usedMode = 'awal';

            if ($peng) {
                $activeVariants++;
                [$rkasItems, $resolvedMode] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, true);
                $usedMode = $resolvedMode;
                $rencana = $rkasItems->sum(fn ($it) => (float) $it->jumlah * (float) $it->harga_satuan);

                $penerimaan = $this->fetchPenerimaanRows($variant, $peng->id);
                $diterima = $penerimaan['total'];

                $bkuRows = $this->fetchBkuExpenseRows($variant, $peng->id);
                $realisasi = $bkuRows->sum('nominal');
            }

            $basisKas = $diterima > 0 ? $diterima : $pagu;
            $sisaKas = $basisKas - $realisasi;
            $serapanBasis = $pagu > 0 ? $pagu : ($diterima > 0 ? $diterima : $rencana);
            $persenSerapan = $serapanBasis > 0 ? round(($realisasi / $serapanBasis) * 100, 1) : 0.0;

            $totalPagu += $pagu;
            $totalRencana += $rencana;
            $totalDiterima += $diterima;
            $totalRealisasi += $realisasi;

            $items[] = [
                'variant' => $variant,
                'title' => VariantConfig::title($variant),
                'has_data' => $hasData,
                'rkas_mode_used' => $usedMode,
                'pagu_anggaran' => round($pagu, 2),
                'total_rencana' => round($rencana, 2),
                'dana_diterima' => round($diterima, 2),
                'realisasi_bku' => round($realisasi, 2),
                'sisa_kas' => round($sisaKas, 2),
                'persentase_serapan' => $persenSerapan,
            ];
        }

        $totalBasisKas = $totalDiterima > 0 ? $totalDiterima : $totalPagu;
        $totalSisa = $totalBasisKas - $totalRealisasi;
        $totalSerapanBasis = $totalPagu > 0 ? $totalPagu : ($totalDiterima > 0 ? $totalDiterima : $totalRencana);
        $totalPersenSerapan = $totalSerapanBasis > 0 ? round(($totalRealisasi / $totalSerapanBasis) * 100, 1) : 0.0;

        if ($activeVariants === 0) {
            return [
                'empty' => true,
                'message' => "Belum ada data penganggaran pada tahun {$year}.",
                'data' => [
                    'variants' => $items,
                    'summary' => [
                        'total_pagu' => 0.0,
                        'total_rencana' => 0.0,
                        'total_diterima' => 0.0,
                        'total_realisasi' => 0.0,
                        'sisa_kas' => 0.0,
                        'persentase_serapan' => 0.0,
                        'active_variants' => 0,
                    ],
                ],
            ];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'variants' => $items,
                'summary' => [
                    'total_pagu' => round($totalPagu, 2),
                    'total_rencana' => round($totalRencana, 2),
                    'total_diterima' => round($totalDiterima, 2),
                    'total_realisasi' => round($totalRealisasi, 2),
                    'sisa_kas' => round($totalSisa, 2),
                    'persentase_serapan' => $totalPersenSerapan,
                    'active_variants' => $activeVariants,
                ],
            ],
        ];
    }

    /**
     * Kertas Kerja Resmi RKAS Per Tahap (selaras Summary.tsx RKAS Awal & Perubahan).
     * Mendukung format: tahapan | tahapan_v1 | tahapan_v2, filter program_code & uraian_mode.
     *
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildOfficialTahapanData(
        int $year,
        array $variants,
        string $rkasMode,
        string $tahapanFormat,
        string $tahap,
        string $bulan,
        string $programCode,
        string $uraianMode,
    ): array {
        $sekolah = $this->resolveSekolahProfile();
        $activeMonths = $this->resolveActiveMonths($tahap, $bulan);
        $useArkas = $uraianMode === 'arkas';

        $totalPagu = 0.0;
        $hasPerubahan = false;
        $hasAnyVariantPenganggaran = false;
        $sourceLabels = [];

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $hasAnyVariantPenganggaran = true;
            $totalPagu += (float) ($peng->pagu_anggaran ?? 0);
            $sourceLabels[] = VariantConfig::title($variant);

            $perubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if ($perubahanClass !== null && $this->hasModelTable($perubahanClass)) {
                [$pCheck] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, 'perubahan', false);
                if ($pCheck->isNotEmpty()) {
                    $hasPerubahan = true;
                }
            }
        }

        if ($rkasMode === 'perubahan' && ! $hasPerubahan) {
            return [
                'empty' => true,
                'message' => 'Belum tersedia data RKAS Perubahan untuk tahun dan sumber dana ini.',
                'data' => [],
            ];
        }

        if (! $hasAnyVariantPenganggaran) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $isComparisonMode = $rkasMode === 'perubahan' && $tahapanFormat === 'tahapan';
        $programs = [];

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }

            $variantLabel = VariantConfig::title($variant);
            $perubahanItems = collect();
            $murniItems = collect();

            if ($rkasMode === 'perubahan') {
                [$perubahanItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, 'perubahan', false);
                if ($isComparisonMode) {
                    [$murniItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, 'awal', false);
                }
                if ($perubahanItems->isEmpty() && $murniItems->isEmpty()) {
                    continue;
                }
            } else {
                [$murniItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, 'awal', false);
                if ($murniItems->isEmpty()) {
                    continue;
                }
            }

            $filterFn = function ($item) use ($activeMonths) {
                if ($activeMonths === null) {
                    return true;
                }

                return in_array(trim((string) ($item->bulan ?? '')), $activeMonths, true);
            };

            $perubahanFiltered = $perubahanItems->filter($filterFn);
            $murniFiltered = $murniItems->filter($filterFn);

            $bucketSet = $rkasMode === 'perubahan'
                ? ($isComparisonMode
                    ? [['items' => $murniFiltered, 'is_murni' => true], ['items' => $perubahanFiltered, 'is_murni' => false]]
                    : [['items' => $perubahanFiltered, 'is_murni' => false]])
                : [['items' => $murniFiltered, 'is_murni' => false]];

            foreach ($bucketSet as $bucket) {
                $isMurniBucket = $bucket['is_murni'];
                foreach ($bucket['items'] as $item) {
                    $kode = trim((string) (optional($item->kodeKegiatan)->kode ?? '00.00.00'));
                    if ($kode === '') {
                        $kode = '00.00.00';
                    }
                    $parts = explode('.', $kode);
                    $progKey = $parts[0] !== '' ? $parts[0] : '00';
                    $subKey = count($parts) > 1 ? $parts[0].'.'.$parts[1] : $progKey;
                    $urKey = $kode;

                    if (! isset($programs[$progKey])) {
                        $progName = trim((string) (optional($item->kodeKegiatan)->program ?? ''));
                        $programs[$progKey] = [
                            'kode' => $progKey,
                            'uraian' => $progName !== '' ? $progName : (self::SNP_LABELS[$progKey] ?? 'Program '.$progKey),
                            'jumlah' => 0.0,
                            'jumlah_murni' => 0.0,
                            'tahap1' => 0.0,
                            'tahap2' => 0.0,
                            'bertambah' => 0.0,
                            'berkurang' => 0.0,
                            'sub_programs' => [],
                        ];
                    }

                    if (! isset($programs[$progKey]['sub_programs'][$subKey])) {
                        $programs[$progKey]['sub_programs'][$subKey] = [
                            'kode' => $subKey,
                            'uraian' => trim((string) (optional($item->kodeKegiatan)->sub_program ?? '-')) ?: '-',
                            'jumlah' => 0.0,
                            'jumlah_murni' => 0.0,
                            'tahap1' => 0.0,
                            'tahap2' => 0.0,
                            'bertambah' => 0.0,
                            'berkurang' => 0.0,
                            'uraian_programs' => [],
                        ];
                    }

                    if (! isset($programs[$progKey]['sub_programs'][$subKey]['uraian_programs'][$urKey])) {
                        $programs[$progKey]['sub_programs'][$subKey]['uraian_programs'][$urKey] = [
                            'kode' => $urKey,
                            'uraian' => trim((string) (optional($item->kodeKegiatan)->uraian ?? '-')) ?: '-',
                            'jumlah' => 0.0,
                            'jumlah_murni' => 0.0,
                            'tahap1' => 0.0,
                            'tahap2' => 0.0,
                            'bertambah' => 0.0,
                            'berkurang' => 0.0,
                            'items' => [],
                        ];
                    }

                    $kodeRek = trim((string) (optional($item->rekeningBelanja)->kode_rekening ?? '-')) ?: '-';
                    $uraianSikas = trim((string) ($item->uraian ?? '-')) ?: '-';
                    $uraianArkas = filled($item->uraian_arkas) ? trim((string) $item->uraian_arkas) : null;
                    $harga = (float) ($item->harga_satuan ?? 0);
                    $qty = (float) ($item->jumlah ?? 0);
                    $amt = $qty * $harga;
                    $bulanItem = trim((string) ($item->bulan ?? ''));
                    $isT1 = in_array($bulanItem, self::TAHAP_1_MONTHS, true);

                    $itemKey = $kodeRek.'|'.$uraianSikas.'|'.$harga.'|'.$variant;
                    $targetItems = &$programs[$progKey]['sub_programs'][$subKey]['uraian_programs'][$urKey]['items'];

                    if (! isset($targetItems[$itemKey])) {
                        $targetItems[$itemKey] = [
                            'kode_rekening' => $kodeRek,
                            'kode_kegiatan' => $kode,
                            'uraian' => ($useArkas && $uraianArkas) ? $uraianArkas : $uraianSikas,
                            'uraian_sikas' => $uraianSikas,
                            'uraian_arkas' => $uraianArkas,
                            'satuan' => trim((string) ($item->satuan ?? '-')) ?: '-',
                            'tarif' => round($harga, 2),
                            'volume' => 0.0,
                            'vol_t1' => 0.0,
                            'vol_t2' => 0.0,
                            'jumlah' => 0.0,
                            'tahap1' => 0.0,
                            'tahap2' => 0.0,
                            'volume_murni' => 0.0,
                            'jumlah_murni' => 0.0,
                            'bertambah' => 0.0,
                            'berkurang' => 0.0,
                            'variant_label' => $variantLabel,
                            'bulanan' => [],
                        ];
                    } elseif (empty($targetItems[$itemKey]['uraian_arkas']) && $uraianArkas) {
                        $targetItems[$itemKey]['uraian_arkas'] = $uraianArkas;
                        if ($useArkas) {
                            $targetItems[$itemKey]['uraian'] = $uraianArkas;
                        }
                    }

                    if ($isMurniBucket) {
                        $targetItems[$itemKey]['volume_murni'] += $qty;
                        $targetItems[$itemKey]['jumlah_murni'] += $amt;
                    } else {
                        $targetItems[$itemKey]['volume'] += $qty;
                        $targetItems[$itemKey]['jumlah'] += $amt;
                        if ($isT1) {
                            $targetItems[$itemKey]['vol_t1'] += $qty;
                            $targetItems[$itemKey]['tahap1'] += $amt;
                        } else {
                            $targetItems[$itemKey]['vol_t2'] += $qty;
                            $targetItems[$itemKey]['tahap2'] += $amt;
                        }
                        if ($bulanItem !== '') {
                            if (! isset($targetItems[$itemKey]['bulanan'][$bulanItem])) {
                                $targetItems[$itemKey]['bulanan'][$bulanItem] = ['volume' => 0.0, 'total' => 0.0];
                            }
                            $targetItems[$itemKey]['bulanan'][$bulanItem]['volume'] += $qty;
                            $targetItems[$itemKey]['bulanan'][$bulanItem]['total'] += $amt;
                        }
                    }
                    unset($targetItems);
                }
            }
        }

        if (empty($programs)) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        ksort($programs);
        $programOptions = [];
        $finalPrograms = [];

        foreach ($programs as $prog) {
            ksort($prog['sub_programs']);
            $finalSubs = [];
            $progJumlah = 0.0;
            $progMurni = 0.0;
            $progT1 = 0.0;
            $progT2 = 0.0;
            $progAdd = 0.0;
            $progSub = 0.0;

            foreach ($prog['sub_programs'] as $sub) {
                ksort($sub['uraian_programs']);
                $finalUraians = [];
                $subJumlah = 0.0;
                $subMurni = 0.0;
                $subT1 = 0.0;
                $subT2 = 0.0;
                $subAdd = 0.0;
                $subSub = 0.0;

                foreach ($sub['uraian_programs'] as $ur) {
                    $finalItems = [];
                    $urJumlah = 0.0;
                    $urMurni = 0.0;
                    $urT1 = 0.0;
                    $urT2 = 0.0;
                    $urAdd = 0.0;
                    $urSub = 0.0;

                    foreach ($ur['items'] as $it) {
                        $j = round($it['jumlah'], 2);
                        $jm = round($it['jumlah_murni'], 2);
                        // Pada format perubahan v1/v2, hanya tampilkan item aktif seperti Summary.tsx
                        if ($rkasMode === 'perubahan' && ! $isComparisonMode && $it['volume'] <= 0 && $j <= 0) {
                            continue;
                        }
                        $diff = $j - $jm;
                        $add = $isComparisonMode && $diff > 0 ? round($diff, 2) : 0.0;
                        $subAmt = $isComparisonMode && $diff < 0 ? round(abs($diff), 2) : 0.0;

                        $it['volume'] = round($it['volume'], 2);
                        $it['vol_t1'] = round($it['vol_t1'], 2);
                        $it['vol_t2'] = round($it['vol_t2'], 2);
                        $it['volume_murni'] = round($it['volume_murni'], 2);
                        $it['jumlah'] = $j;
                        $it['jumlah_murni'] = $jm;
                        $it['tahap1'] = round($it['tahap1'], 2);
                        $it['tahap2'] = round($it['tahap2'], 2);
                        $it['bertambah'] = $add;
                        $it['berkurang'] = $subAmt;

                        $urJumlah += $j;
                        $urMurni += $jm;
                        $urT1 += $it['tahap1'];
                        $urT2 += $it['tahap2'];
                        $urAdd += $add;
                        $urSub += $subAmt;

                        $finalItems[] = $it;
                    }

                    if (empty($finalItems)) {
                        continue;
                    }

                    usort($finalItems, fn (array $a, array $b) => strnatcasecmp($a['kode_rekening'], $b['kode_rekening']) ?: strnatcasecmp($a['uraian'], $b['uraian']));

                    $finalUraians[] = [
                        'kode' => $ur['kode'],
                        'uraian' => $ur['uraian'],
                        'jumlah' => round($urJumlah, 2),
                        'jumlah_murni' => round($urMurni, 2),
                        'tahap1' => round($urT1, 2),
                        'tahap2' => round($urT2, 2),
                        'bertambah' => round($urAdd, 2),
                        'berkurang' => round($urSub, 2),
                        'items' => $finalItems,
                    ];

                    $subJumlah += $urJumlah;
                    $subMurni += $urMurni;
                    $subT1 += $urT1;
                    $subT2 += $urT2;
                    $subAdd += $urAdd;
                    $subSub += $urSub;
                }

                if (empty($finalUraians)) {
                    continue;
                }

                $finalSubs[] = [
                    'kode' => $sub['kode'],
                    'uraian' => $sub['uraian'],
                    'jumlah' => round($subJumlah, 2),
                    'jumlah_murni' => round($subMurni, 2),
                    'tahap1' => round($subT1, 2),
                    'tahap2' => round($subT2, 2),
                    'bertambah' => round($subAdd, 2),
                    'berkurang' => round($subSub, 2),
                    'uraian_programs' => $finalUraians,
                ];

                $progJumlah += $subJumlah;
                $progMurni += $subMurni;
                $progT1 += $subT1;
                $progT2 += $subT2;
                $progAdd += $subAdd;
                $progSub += $subSub;
            }

            if (empty($finalSubs)) {
                continue;
            }

            $programOptions[] = [
                'kode' => $prog['kode'],
                'uraian' => $prog['uraian'],
                'jumlah' => round($progJumlah, 2),
            ];

            if ($programCode !== 'all' && $prog['kode'] !== $programCode) {
                continue;
            }

            $finalPrograms[] = [
                'kode' => $prog['kode'],
                'uraian' => $prog['uraian'],
                'jumlah' => round($progJumlah, 2),
                'jumlah_murni' => round($progMurni, 2),
                'tahap1' => round($progT1, 2),
                'tahap2' => round($progT2, 2),
                'bertambah' => round($progAdd, 2),
                'berkurang' => round($progSub, 2),
                'sub_programs' => $finalSubs,
            ];
        }

        $totalAll = 0.0;
        $totalMurni = 0.0;
        $totalT1 = 0.0;
        $totalT2 = 0.0;
        $totalAdd = 0.0;
        $totalSub = 0.0;
        $kegCount = 0;
        $itemCount = 0;

        foreach ($finalPrograms as $fp) {
            $totalAll += $fp['jumlah'];
            $totalMurni += $fp['jumlah_murni'];
            $totalT1 += $fp['tahap1'];
            $totalT2 += $fp['tahap2'];
            $totalAdd += $fp['bertambah'];
            $totalSub += $fp['berkurang'];
            foreach ($fp['sub_programs'] as $fs) {
                $kegCount += count($fs['uraian_programs']);
                foreach ($fs['uraian_programs'] as $fu) {
                    $itemCount += count($fu['items']);
                }
            }
        }

        return [
            'empty' => empty($finalPrograms),
            'message' => empty($finalPrograms) ? 'Tidak ada data untuk program yang dipilih.' : null,
            'data' => [
                'sekolah' => $sekolah,
                'penerimaan' => [
                    'kode' => '4.3.1.01.',
                    'sumber_dana' => count($sourceLabels) > 1 ? 'Gabungan ('.implode(', ', $sourceLabels).')' : ($sourceLabels[0] ?? 'BOSP Reguler'),
                    'pagu_anggaran' => round($totalPagu, 2),
                ],
                'rkas_source_used' => $rkasMode,
                'tahapan_format' => $tahapanFormat,
                'is_comparison' => $isComparisonMode,
                'has_perubahan' => $hasPerubahan,
                'program_code' => $programCode,
                'uraian_mode' => $uraianMode,
                'program_options' => $programOptions,
                'summary' => [
                    'total_pagu' => round($totalPagu, 2),
                    'total_murni' => round($totalMurni, 2),
                    'total_all' => round($totalAll, 2),
                    'total_tahap1' => round($totalT1, 2),
                    'total_tahap2' => round($totalT2, 2),
                    'bertambah' => round($totalAdd, 2),
                    'berkurang' => round($totalSub, 2),
                    'program_count' => count($finalPrograms),
                    'kegiatan_count' => $kegCount,
                    'item_count' => $itemCount,
                ],
                'programs' => $finalPrograms,
            ],
        ];
    }

    /**
     * Lembar Kerja 221 (selaras Summary.tsx TabLembarKerja221).
     *
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildLembarKerja221(int $year, array $variants, string $rkasMode, string $uraianMode): array
    {
        $models = collect();
        $totalPagu = 0.0;
        $useArkas = $uraianMode === 'arkas';

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $totalPagu += (float) ($peng->pagu_anggaran ?? 0);
            [$items] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, true);
            $models = $models->concat($items);
        }

        if ($models->isEmpty()) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $headerTotals = [];
        $itemRows = [];
        $totalBelanja = 0.0;

        foreach ($models as $item) {
            $code = trim((string) (optional($item->rekeningBelanja)->kode_rekening ?? ''));
            $qty = (float) ($item->jumlah ?? 0);
            $price = (float) ($item->harga_satuan ?? 0);
            $val = $qty * $price;
            $totalBelanja += $val;

            foreach (self::LK221_HIERARCHY as $hCode => $hName) {
                if (str_starts_with($code, $hCode)) {
                    $headerTotals[$hCode] = ($headerTotals[$hCode] ?? 0.0) + $val;
                }
            }

            $uraianArkas = filled($item->uraian_arkas) ? trim((string) $item->uraian_arkas) : null;
            $itemRows[] = [
                'type' => 'item',
                'kode_rekening' => $code,
                'uraian' => ($useArkas && $uraianArkas) ? $uraianArkas : trim((string) ($item->uraian ?? '-')),
                'volume' => round($qty, 2),
                'satuan' => trim((string) ($item->satuan ?? '-')) ?: '-',
                'harga_satuan' => round($price, 2),
                'jumlah' => round($val, 2),
                'sort_key' => $code.'Z',
            ];
        }

        $rows = [];
        foreach ($headerTotals as $hCode => $total) {
            $rows[] = [
                'type' => 'header',
                'kode_rekening' => $hCode,
                'uraian' => self::LK221_HIERARCHY[$hCode] ?? $hCode,
                'volume' => null,
                'satuan' => null,
                'harga_satuan' => null,
                'jumlah' => round($total, 2),
                'sort_key' => $hCode,
            ];
        }

        $rows = array_merge($rows, $itemRows);
        usort($rows, fn (array $a, array $b) => strcmp((string) $a['sort_key'], (string) $b['sort_key']));

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'sekolah' => $this->resolveSekolahProfile(),
                'pagu_anggaran' => round($totalPagu, 2),
                'total_belanja' => round($totalBelanja, 2),
                'operasi_total' => round((float) ($headerTotals['5.1'] ?? 0.0), 2),
                'modal_total' => round((float) ($headerTotals['5.2'] ?? 0.0), 2),
                'indikator' => [
                    ['indikator' => 'Capaian Program', 'tolok_ukur' => 'Peningkatan mutu layanan pendidikan', 'target' => '100%'],
                    ['indikator' => 'Masukan', 'tolok_ukur' => 'Dana', 'target' => 'Rp '.number_format($totalPagu, 0, ',', '.')],
                    ['indikator' => 'Keluaran', 'tolok_ukur' => 'Terlaksananya program RKAS', 'target' => count($itemRows).' item'],
                    ['indikator' => 'Hasil', 'tolok_ukur' => 'Akuntabilitas pengelolaan dana', 'target' => 'Tepat sasaran'],
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * Rincian Belanja per Sub-Program (selaras Summary.tsx TabRincian).
     *
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRkaRincian(int $year, array $variants, string $rkasMode, string $uraianMode): array
    {
        $entries = $this->collectFilteredRkasEntries($year, $variants, $rkasMode, 'all', 'Semua');
        if ($entries->isEmpty()) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $groups = [];
        $grandTotal = 0.0;

        foreach ($entries as $entry) {
            $sub = $entry['sub_program'] !== '' ? $entry['sub_program'] : ($entry['program'] !== '' ? $entry['program'] : 'Umum');
            $uraian = $entry['uraian'] !== '' ? $entry['uraian'] : '-';
            if (! isset($groups[$sub])) {
                $groups[$sub] = ['sub_program' => $sub, 'total' => 0.0, 'items' => []];
            }
            $groups[$sub]['items'][$uraian] = ($groups[$sub]['items'][$uraian] ?? 0.0) + $entry['total'];
            $groups[$sub]['total'] += $entry['total'];
            $grandTotal += $entry['total'];
        }

        $result = [];
        foreach ($groups as $g) {
            $items = [];
            foreach ($g['items'] as $u => $amt) {
                $items[] = ['uraian' => $u, 'jumlah' => round($amt, 2)];
            }
            usort($items, fn (array $a, array $b) => $b['jumlah'] <=> $a['jumlah']);
            $result[] = [
                'sub_program' => $g['sub_program'],
                'total' => round($g['total'], 2),
                'persentase' => $grandTotal > 0 ? round(($g['total'] / $grandTotal) * 100, 1) : 0.0,
                'items' => $items,
            ];
        }

        usort($result, fn (array $a, array $b) => $b['total'] <=> $a['total']);

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'uraian_mode' => $uraianMode,
                'grand_total' => round($grandTotal, 2),
                'group_count' => count($result),
                'groups' => $result,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRkaTahapan(int $year, array $variants, string $rkasMode, string $tahap, string $bulan): array
    {
        $entries = $this->collectFilteredRkasEntries($year, $variants, $rkasMode, $tahap, $bulan);

        if ($entries->isEmpty()) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $programs = [];
        $totalTahap1 = 0.0;
        $totalTahap2 = 0.0;
        $totalAll = 0.0;

        foreach ($entries as $entry) {
            $kode = trim((string) ($entry['kode_kegiatan'] ?: '00.00.00'));
            $snpCode = $this->extractSnpCode($kode);
            $programTitle = $entry['program'] !== ''
                ? $entry['program']
                : (self::SNP_LABELS[$snpCode] ?? 'Program Lainnya');
            $kegTitle = $entry['kegiatan_uraian'] !== '' ? $entry['kegiatan_uraian'] : 'Kegiatan Tanpa Uraian';
            $kegKey = $kode.'|'.$entry['variant'];

            $amount = $entry['total'];
            $isT1 = in_array($entry['bulan'], self::TAHAP_1_MONTHS, true);
            $t1 = $isT1 ? $amount : 0.0;
            $t2 = $isT1 ? 0.0 : $amount;

            $totalTahap1 += $t1;
            $totalTahap2 += $t2;
            $totalAll += $amount;

            if (! isset($programs[$snpCode])) {
                $programs[$snpCode] = [
                    'kode_program' => $snpCode,
                    'nama_program' => $programTitle,
                    'tahap1' => 0.0,
                    'tahap2' => 0.0,
                    'total' => 0.0,
                    'kegiatan_count' => 0,
                    'kegiatans' => [],
                ];
            }

            $programs[$snpCode]['tahap1'] += $t1;
            $programs[$snpCode]['tahap2'] += $t2;
            $programs[$snpCode]['total'] += $amount;

            if (! isset($programs[$snpCode]['kegiatans'][$kegKey])) {
                $programs[$snpCode]['kegiatans'][$kegKey] = [
                    'key' => $kegKey,
                    'kode' => $kode,
                    'program' => $programTitle,
                    'sub_program' => $entry['sub_program'],
                    'uraian' => $kegTitle,
                    'variant' => $entry['variant'],
                    'variant_label' => $entry['variant_label'],
                    'tahap1' => 0.0,
                    'tahap2' => 0.0,
                    'total' => 0.0,
                    'item_count' => 0,
                    'items' => [],
                ];
            }

            $programs[$snpCode]['kegiatans'][$kegKey]['tahap1'] += $t1;
            $programs[$snpCode]['kegiatans'][$kegKey]['tahap2'] += $t2;
            $programs[$snpCode]['kegiatans'][$kegKey]['total'] += $amount;
            $programs[$snpCode]['kegiatans'][$kegKey]['item_count']++;
            $programs[$snpCode]['kegiatans'][$kegKey]['items'][] = [
                'uraian' => $entry['uraian'],
                'kode_rekening' => $entry['kode_rekening'],
                'bulan' => $entry['bulan'],
                'jumlah' => $entry['jumlah'],
                'satuan' => $entry['satuan'],
                'harga_satuan' => $entry['harga_satuan'],
                'total' => $entry['total'],
                'variant_label' => $entry['variant_label'],
            ];
        }

        ksort($programs);
        $programList = [];
        $totalKegiatan = 0;

        foreach ($programs as $prog) {
            $kegs = array_values($prog['kegiatans']);
            usort($kegs, fn (array $a, array $b) => strnatcasecmp($a['kode'], $b['kode']));
            $totalKegiatan += count($kegs);

            foreach ($kegs as &$k) {
                $k['tahap1'] = round($k['tahap1'], 2);
                $k['tahap2'] = round($k['tahap2'], 2);
                $k['total'] = round($k['total'], 2);
            }
            unset($k);

            $programList[] = [
                'kode_program' => $prog['kode_program'],
                'nama_program' => $prog['nama_program'],
                'tahap1' => round($prog['tahap1'], 2),
                'tahap2' => round($prog['tahap2'], 2),
                'total' => round($prog['total'], 2),
                'kegiatan_count' => count($kegs),
                'kegiatans' => $kegs,
            ];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => [
                    'total_tahap1' => round($totalTahap1, 2),
                    'total_tahap2' => round($totalTahap2, 2),
                    'total_all' => round($totalAll, 2),
                    'program_count' => count($programList),
                    'kegiatan_count' => $totalKegiatan,
                    'item_count' => $entries->count(),
                ],
                'programs' => $programList,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRkaTahapanV1(int $year, array $variants, string $rkasMode, string $tahap, string $bulan): array
    {
        $entries = $this->collectFilteredRkasEntries($year, $variants, $rkasMode, $tahap, $bulan);

        if ($entries->isEmpty()) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $grouped = [];
        $totalAll = 0.0;
        $totalT1 = 0.0;
        $totalT2 = 0.0;

        foreach ($entries as $entry) {
            $snpCode = $this->extractSnpCode($entry['kode_kegiatan']);
            $snpLabel = self::SNP_LABELS[$snpCode] ?? ($entry['program'] !== '' ? $entry['program'] : 'Lainnya');
            $isT1 = in_array($entry['bulan'], self::TAHAP_1_MONTHS, true);
            $amount = $entry['total'];
            $t1 = $isT1 ? $amount : 0.0;
            $t2 = $isT1 ? 0.0 : $amount;

            $totalAll += $amount;
            $totalT1 += $t1;
            $totalT2 += $t2;

            if (! isset($grouped[$snpCode])) {
                $grouped[$snpCode] = [
                    'kode_snp' => $snpCode,
                    'nama_snp' => $snpLabel,
                    'tahap1' => 0.0,
                    'tahap2' => 0.0,
                    'total' => 0.0,
                    'kegiatan_codes' => [],
                ];
            }

            $grouped[$snpCode]['tahap1'] += $t1;
            $grouped[$snpCode]['tahap2'] += $t2;
            $grouped[$snpCode]['total'] += $amount;
            if ($entry['kode_kegiatan'] !== '') {
                $grouped[$snpCode]['kegiatan_codes'][$entry['kode_kegiatan']] = true;
            }
        }

        ksort($grouped);
        $rows = [];
        foreach ($grouped as $g) {
            $total = round($g['total'], 2);
            $rows[] = [
                'kode_snp' => $g['kode_snp'],
                'nama_snp' => $g['nama_snp'],
                'tahap1' => round($g['tahap1'], 2),
                'tahap2' => round($g['tahap2'], 2),
                'total' => $total,
                'persentase' => $totalAll > 0 ? round(($total / $totalAll) * 100, 1) : 0.0,
                'jumlah_kegiatan' => count($g['kegiatan_codes']),
            ];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => [
                    'total_tahap1' => round($totalT1, 2),
                    'total_tahap2' => round($totalT2, 2),
                    'total_all' => round($totalAll, 2),
                    'snp_count' => count($rows),
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRkaTahapanV2(int $year, array $variants, string $tahap, string $bulan): array
    {
        $hasAnyPerubahan = false;
        $murniMap = [];
        $perubahanMap = [];
        $labels = [];

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }

            $perubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if ($perubahanClass === null || ! $this->hasModelTable($perubahanClass)) {
                continue;
            }

            [$perubahanItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, 'perubahan', false);
            if ($perubahanItems->isEmpty()) {
                continue;
            }

            $hasAnyPerubahan = true;
            [$murniItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, 'awal', false);

            foreach ($this->normalizeRkasItems($murniItems, $variant, $tahap, $bulan) as $entry) {
                $key = ($entry['kode_kegiatan'] ?: '00.00.00').'|'.$variant;
                $murniMap[$key] = ($murniMap[$key] ?? 0.0) + $entry['total'];
                $labels[$key] = [
                    'kode' => $entry['kode_kegiatan'] ?: '00.00.00',
                    'uraian' => $entry['kegiatan_uraian'] ?: 'Kegiatan Tanpa Uraian',
                    'variant_label' => $entry['variant_label'],
                ];
            }

            foreach ($this->normalizeRkasItems($perubahanItems, $variant, $tahap, $bulan) as $entry) {
                $key = ($entry['kode_kegiatan'] ?: '00.00.00').'|'.$variant;
                $perubahanMap[$key] = ($perubahanMap[$key] ?? 0.0) + $entry['total'];
                if (! isset($labels[$key])) {
                    $labels[$key] = [
                        'kode' => $entry['kode_kegiatan'] ?: '00.00.00',
                        'uraian' => $entry['kegiatan_uraian'] ?: 'Kegiatan Tanpa Uraian',
                        'variant_label' => $entry['variant_label'],
                    ];
                }
            }
        }

        if (! $hasAnyPerubahan) {
            return [
                'empty' => true,
                'message' => 'Belum tersedia data RKAS Perubahan untuk tahun dan sumber dana ini.',
                'data' => [],
            ];
        }

        $allKeys = array_unique(array_merge(array_keys($murniMap), array_keys($perubahanMap)));
        $rows = [];
        $totalMurni = 0.0;
        $totalPerubahan = 0.0;
        $naikCount = 0;
        $turunCount = 0;
        $baruCount = 0;
        $hapusCount = 0;

        foreach ($allKeys as $key) {
            $murni = round((float) ($murniMap[$key] ?? 0.0), 2);
            $perubahan = round((float) ($perubahanMap[$key] ?? 0.0), 2);
            $selisih = round($perubahan - $murni, 2);
            $persen = $murni > 0 ? round(($selisih / $murni) * 100, 1) : ($perubahan > 0 ? 100.0 : 0.0);

            if ($murni == 0.0 && $perubahan > 0.0) {
                $status = 'baru';
                $baruCount++;
            } elseif ($murni > 0.0 && $perubahan == 0.0) {
                $status = 'dihapus';
                $hapusCount++;
            } elseif ($selisih > 0.01) {
                $status = 'naik';
                $naikCount++;
            } elseif ($selisih < -0.01) {
                $status = 'turun';
                $turunCount++;
            } else {
                $status = 'tetap';
            }

            $totalMurni += $murni;
            $totalPerubahan += $perubahan;

            $rows[] = [
                'key' => $key,
                'kode' => $labels[$key]['kode'] ?? '-',
                'uraian' => $labels[$key]['uraian'] ?? '-',
                'variant_label' => $labels[$key]['variant_label'] ?? '-',
                'murni' => $murni,
                'perubahan' => $perubahan,
                'selisih' => $selisih,
                'persen_selisih' => $persen,
                'status' => $status,
            ];
        }

        usort($rows, fn (array $a, array $b) => abs($b['selisih']) <=> abs($a['selisih']) ?: strnatcasecmp($a['kode'], $b['kode']));

        $totalSelisih = round($totalPerubahan - $totalMurni, 2);
        $totalPersen = $totalMurni > 0 ? round(($totalSelisih / $totalMurni) * 100, 1) : 0.0;

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => [
                    'total_murni' => round($totalMurni, 2),
                    'total_perubahan' => round($totalPerubahan, 2),
                    'selisih' => $totalSelisih,
                    'persen_selisih' => $totalPersen,
                    'naik_count' => $naikCount,
                    'turun_count' => $turunCount,
                    'baru_count' => $baruCount,
                    'hapus_count' => $hapusCount,
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRkaRekap(int $year, array $variants, string $rkasMode, string $tahap, string $bulan): array
    {
        $models = collect();
        $totalPagu = 0.0;
        $activeMonths = $this->resolveActiveMonths($tahap, $bulan);

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $totalPagu += (float) ($peng->pagu_anggaran ?? 0);
            [$rkasItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, true);
            $filtered = $rkasItems->filter(function ($item) use ($activeMonths) {
                $m = trim((string) ($item->bulan ?? ''));

                return $activeMonths === null || in_array($m, $activeMonths, true);
            });
            $models = $models->concat($filtered);
        }

        if ($models->isEmpty()) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        // Gunakan service resmi SIKAS tanpa menduplikasi rumus klasifikasi belanja
        $rows = $this->rkaRekapService->buildRekapData($models, $totalPagu, true);
        $byCode = [];
        foreach ($rows as $row) {
            if ($row['kode_rekening'] !== '') {
                $byCode[$row['kode_rekening']] = (float) $row['jumlah'];
            }
        }

        $totalBelanja = (float) ($byCode['5'] ?? 0.0);

        // Ringkasan per Tahap (selaras Summary.tsx TabRkaRekap)
        $opsItems = $models->filter(fn ($i) => str_starts_with(trim((string) (optional($i->rekeningBelanja)->kode_rekening ?? '')), '5.1'));
        $modalItems = $models->filter(fn ($i) => str_starts_with(trim((string) (optional($i->rekeningBelanja)->kode_rekening ?? '')), '5.2'));

        $opsT1 = $opsItems->filter(fn ($i) => in_array(trim((string) ($i->bulan ?? '')), self::TAHAP_1_MONTHS, true))
            ->sum(fn ($i) => (float) $i->jumlah * (float) $i->harga_satuan);
        $opsT2 = $opsItems->filter(fn ($i) => ! in_array(trim((string) ($i->bulan ?? '')), self::TAHAP_1_MONTHS, true))
            ->sum(fn ($i) => (float) $i->jumlah * (float) $i->harga_satuan);
        $modalT1 = $modalItems->filter(fn ($i) => in_array(trim((string) ($i->bulan ?? '')), self::TAHAP_1_MONTHS, true))
            ->sum(fn ($i) => (float) $i->jumlah * (float) $i->harga_satuan);
        $modalT2 = $modalItems->filter(fn ($i) => ! in_array(trim((string) ($i->bulan ?? '')), self::TAHAP_1_MONTHS, true))
            ->sum(fn ($i) => (float) $i->jumlah * (float) $i->harga_satuan);

        $perTahap = [
            [
                'no' => '1',
                'uraian' => 'Pendapatan',
                'tahap1' => round($totalPagu / 2, 2),
                'tahap2' => round($totalPagu / 2, 2),
                'total' => round($totalPagu, 2),
            ],
            [
                'no' => '2.1',
                'uraian' => 'Belanja Operasi',
                'tahap1' => round($opsT1, 2),
                'tahap2' => round($opsT2, 2),
                'total' => round($opsT1 + $opsT2, 2),
            ],
            [
                'no' => '2.2',
                'uraian' => 'Belanja Modal',
                'tahap1' => round($modalT1, 2),
                'tahap2' => round($modalT2, 2),
                'total' => round($modalT1 + $modalT2, 2),
            ],
        ];

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'rows' => $rows,
                'per_tahap' => $perTahap,
                'summary' => [
                    'total_pendapatan' => round($totalPagu, 2),
                    'total_belanja' => round($totalBelanja, 2),
                    'belanja_operasi' => round((float) ($byCode['5.1'] ?? 0.0), 2),
                    'belanja_pegawai' => round((float) ($byCode['5.1.01'] ?? 0.0), 2),
                    'belanja_barang_jasa' => round((float) ($byCode['5.1.02'] ?? 0.0), 2),
                    'belanja_modal' => round((float) ($byCode['5.2'] ?? 0.0), 2),
                    'defisit' => round($totalPagu - $totalBelanja, 2),
                ],
            ],
        ];
    }

    /**
     * Kertas Kerja Resmi RKA Per Bulan (selaras Summary.tsx TabRkaBulanan)
     * sekaligus tetap menyertakan ringkasan 12 bulan untuk Grafik 12 Bulan.
     *
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRkaBulanan(
        int $year,
        array $variants,
        string $rkasMode,
        string $requestedBulan = 'Semua',
        string $programCode = 'all',
        string $uraianMode = 'sikas',
    ): array {
        $monthTotals = array_fill_keys(self::MONTHS, 0.0);
        $totalPagu = 0.0;
        $sourceLabels = [];
        $hasPerubahan = false;
        $hasAnyItems = false;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $totalPagu += (float) ($peng->pagu_anggaran ?? 0);
            $sourceLabels[] = VariantConfig::title($variant);

            [$items] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, false);
            if ($rkasMode === 'perubahan' && $items->isNotEmpty()) {
                $hasPerubahan = true;
            }
            if ($items->isEmpty()) {
                continue;
            }

            $hasAnyItems = true;
            foreach ($items as $item) {
                $m = trim((string) ($item->bulan ?? ''));
                if (isset($monthTotals[$m])) {
                    $monthTotals[$m] += (float) ($item->jumlah ?? 0) * (float) ($item->harga_satuan ?? 0);
                }
            }
        }

        if ($rkasMode === 'perubahan' && ! $hasPerubahan) {
            return [
                'empty' => true,
                'message' => 'Belum tersedia data RKAS Perubahan untuk tahun dan sumber dana ini.',
                'data' => [],
            ];
        }

        if (! $hasAnyItems) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $months = [];
        $totalT1 = 0.0;
        $totalT2 = 0.0;
        $peakMonth = '-';
        $peakValue = -1.0;
        $firstNonZeroMonth = null;

        foreach (self::MONTHS as $idx => $name) {
            $val = round($monthTotals[$name], 2);
            $t = $idx < 6 ? 1 : 2;
            if ($t === 1) {
                $totalT1 += $val;
            } else {
                $totalT2 += $val;
            }
            if ($val > $peakValue) {
                $peakValue = $val;
                $peakMonth = $name;
            }
            if ($firstNonZeroMonth === null && $val > 0) {
                $firstNonZeroMonth = $name;
            }
            $months[] = [
                'bulan' => $name,
                'short' => mb_substr($name, 0, 3),
                'tahap' => $t,
                'total' => $val,
            ];
        }

        $totalAll = round($totalT1 + $totalT2, 2);

        $selectedMonth = ($requestedBulan !== 'Semua' && in_array($requestedBulan, self::MONTHS, true))
            ? $requestedBulan
            : ($firstNonZeroMonth ?? 'Januari');

        // Gunakan format 'tahapan_v2' saat rkasMode === 'perubahan' agar tidak memicu mode perbandingan murni vs perubahan
        $tahapanFormat = $rkasMode === 'perubahan' ? 'tahapan_v2' : 'tahapan';
        $official = $this->buildOfficialTahapanData(
            $year,
            $variants,
            $rkasMode,
            $tahapanFormat,
            'all',
            $selectedMonth,
            $programCode,
            $uraianMode,
        );

        $officialData = (! ($official['empty'] ?? true) && is_array($official['data'] ?? null))
            ? $official['data']
            : [];

        $defaultPenerimaan = [
            'kode' => '4.3.1.01.',
            'sumber_dana' => count($sourceLabels) > 1
                ? 'Gabungan ('.implode(', ', $sourceLabels).')'
                : ($sourceLabels[0] ?? 'BOSP Reguler'),
            'pagu_anggaran' => round($totalPagu, 2),
        ];

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'sekolah' => $officialData['sekolah'] ?? $this->resolveSekolahProfile(),
                'selected_month' => $selectedMonth,
                'rkas_source_used' => $rkasMode,
                'uraian_mode' => $uraianMode,
                'program_code' => $programCode,
                'penerimaan' => $officialData['penerimaan'] ?? $defaultPenerimaan,
                'month_total' => round((float) ($officialData['summary']['total_all'] ?? 0.0), 2),
                'month_kegiatan_count' => (int) ($officialData['summary']['kegiatan_count'] ?? 0),
                'month_item_count' => (int) ($officialData['summary']['item_count'] ?? 0),
                'program_options' => $officialData['program_options'] ?? [],
                'programs' => $officialData['programs'] ?? [],
                'months' => $months,
                'summary' => [
                    'total_tahap1' => round($totalT1, 2),
                    'total_tahap2' => round($totalT2, 2),
                    'total_tahunan' => $totalAll,
                    'bulan_tertinggi' => $peakMonth,
                    'nilai_tertinggi' => max(0.0, round($peakValue, 2)),
                    'rata_rata_bulanan' => round($totalAll / 12, 2),
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildGrafikAnggaran(int $year, array $variants, string $rkasMode, string $tahap, string $bulan): array
    {
        $entries = $this->collectFilteredRkasEntries($year, $variants, $rkasMode, $tahap, $bulan);

        if ($entries->isEmpty()) {
            return [
                'empty' => true,
                'message' => $this->emptyRkasMessage($year, $variants, $rkasMode),
                'data' => [],
            ];
        }

        $bySnpMap = [];
        $byKegMap = [];
        $jenisMap = [
            'Belanja Pegawai' => 0.0,
            'Belanja Barang' => 0.0,
            'Belanja Jasa' => 0.0,
            'Belanja Pemeliharaan' => 0.0,
            'Perjalanan Dinas' => 0.0,
            'Belanja Modal' => 0.0,
            'Lainnya' => 0.0,
        ];
        $totalAll = 0.0;

        foreach ($entries as $entry) {
            $amount = $entry['total'];
            $totalAll += $amount;

            $snpCode = $this->extractSnpCode($entry['kode_kegiatan']);
            $snpName = self::SNP_LABELS[$snpCode] ?? 'Lainnya';
            $bySnpMap[$snpCode] = [
                'label' => "SNP {$snpCode}",
                'full_label' => $snpName,
                'total' => ($bySnpMap[$snpCode]['total'] ?? 0.0) + $amount,
            ];

            $kegKey = ($entry['kode_kegiatan'] ?: '00.00.00').'|'.$entry['kegiatan_uraian'];
            $byKegMap[$kegKey] = [
                'kode' => $entry['kode_kegiatan'] ?: '-',
                'label' => $entry['kegiatan_uraian'] ?: 'Kegiatan Tanpa Nama',
                'total' => ($byKegMap[$kegKey]['total'] ?? 0.0) + $amount,
            ];

            $rek = $entry['kode_rekening'];
            $kodeKeg = $entry['kode_kegiatan'];
            if (str_starts_with($rek, '5.1') && str_starts_with($kodeKeg, RkaRekapService::BELANJA_PEGAWAI_KEGIATAN_PREFIX)) {
                $jenisMap['Belanja Pegawai'] += $amount;
            } elseif (str_starts_with($rek, '5.2')) {
                $jenisMap['Belanja Modal'] += $amount;
            } elseif (str_starts_with($rek, '5.1.02.01')) {
                $jenisMap['Belanja Barang'] += $amount;
            } elseif (str_starts_with($rek, '5.1.02.02')) {
                $jenisMap['Belanja Jasa'] += $amount;
            } elseif (str_starts_with($rek, '5.1.02.03')) {
                $jenisMap['Belanja Pemeliharaan'] += $amount;
            } elseif (str_starts_with($rek, '5.1.02.04')) {
                $jenisMap['Perjalanan Dinas'] += $amount;
            } else {
                $jenisMap['Lainnya'] += $amount;
            }
        }

        ksort($bySnpMap);
        $bySnp = array_values(array_map(fn (array $row) => [
            'label' => $row['label'],
            'full_label' => $row['full_label'],
            'total' => round($row['total'], 2),
            'persentase' => $totalAll > 0 ? round(($row['total'] / $totalAll) * 100, 1) : 0.0,
        ], $bySnpMap));

        $topKegiatan = array_values($byKegMap);
        usort($topKegiatan, fn (array $a, array $b) => $b['total'] <=> $a['total']);
        $topKegiatan = array_slice(array_map(fn (array $row) => [
            'kode' => $row['kode'],
            'label' => $row['label'],
            'total' => round($row['total'], 2),
            'persentase' => $totalAll > 0 ? round(($row['total'] / $totalAll) * 100, 1) : 0.0,
        ], $topKegiatan), 0, 10);

        $byJenis = [];
        foreach ($jenisMap as $label => $val) {
            if ($val <= 0) {
                continue;
            }
            $byJenis[] = [
                'label' => $label,
                'total' => round($val, 2),
                'persentase' => $totalAll > 0 ? round(($val / $totalAll) * 100, 1) : 0.0,
            ];
        }

        // Kepatuhan Juknis BOSP (selaras RkasController::summary / getGrafikData)
        $totalPagu = 0.0;
        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if ($peng) {
                $totalPagu += (float) ($peng->pagu_anggaran ?? 0);
            }
        }
        $basisPagu = $totalPagu > 0 ? $totalPagu : $totalAll;
        $bukuTotal = 0.0;
        $honorTotal = 0.0;
        $pemeliharaanTotal = 0.0;

        foreach ($entries as $entry) {
            $kk = $entry['kode_kegiatan'];
            $kr = trim((string) ($entry['kode_rekening'] ?? ''));
            $subLower = mb_strtolower($entry['sub_program']);
            $urLower = mb_strtolower($entry['kegiatan_uraian']);
            $amt = $entry['total'];

            if (str_starts_with($kr, '5.2.05.01.01.') || $kr === '5.2.05.01.01') {
                $bukuTotal += $amt;
            }

            if (
                str_starts_with($kk, '07.12.') ||
                str_contains($subLower, 'honor') ||
                str_contains($subLower, 'gaji') ||
                str_contains($urLower, 'honor') ||
                str_contains($urLower, 'gaji')
            ) {
                $honorTotal += $amt;
            }

            if (str_starts_with($kk, '05.08.01') || str_starts_with($kk, '05.08.03')) {
                $pemeliharaanTotal += $amt;
            }
        }

        $sekolahRow = $this->hasModelTable(SekolahProfile::class) ? SekolahProfile::query()->first() : null;
        $isNegeri = stripos((string) ($sekolahRow->status_sekolah ?? 'Swasta'), 'negeri') !== false;
        $maxHonor = $isNegeri ? 20 : 40;

        $bukuPct = $basisPagu > 0 ? round(($bukuTotal / $basisPagu) * 100, 1) : 0.0;
        $honorPct = $basisPagu > 0 ? round(($honorTotal / $basisPagu) * 100, 1) : 0.0;
        $pemeliharaanPct = $basisPagu > 0 ? round(($pemeliharaanTotal / $basisPagu) * 100, 1) : 0.0;

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'total_all' => round($totalAll, 2),
                'by_snp' => $bySnp,
                'top_kegiatan' => $topKegiatan,
                'by_jenis_belanja' => $byJenis,
                'compliance' => [
                    'basis_pagu' => round($basisPagu, 2),
                    'buku' => [
                        'value' => round($bukuTotal, 2),
                        'percentage' => $bukuPct,
                        'valid' => $bukuPct >= 10,
                        'target_label' => 'Minimal 10%',
                    ],
                    'honor' => [
                        'value' => round($honorTotal, 2),
                        'percentage' => $honorPct,
                        'valid' => $honorPct <= $maxHonor,
                        'target_label' => "Maksimal {$maxHonor}% (".($isNegeri ? 'Negeri' : 'Swasta').')',
                    ],
                    'pemeliharaan' => [
                        'value' => round($pemeliharaanTotal, 2),
                        'percentage' => $pemeliharaanPct,
                        'valid' => $pemeliharaanPct <= 20,
                        'target_label' => 'Maksimal 20%',
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildAlurKas(int $year, array $variants, string $rkasMode): array
    {
        $masuk = array_fill(1, 12, 0.0);
        $keluar = array_fill(1, 12, 0.0);
        $saldoAwal = 0.0;
        $hasData = false;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $hasData = true;

            $penerimaan = $this->fetchPenerimaanRows($variant, $peng->id);
            $saldoAwal += $penerimaan['saldo_awal'];
            for ($m = 1; $m <= 12; $m++) {
                $masuk[$m] += $penerimaan['by_month'][$m];
            }

            [$rkasItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, true);
            foreach ($rkasItems as $item) {
                $monthIdx = $this->monthIndex((string) ($item->bulan ?? ''));
                if ($monthIdx !== null) {
                    $keluar[$monthIdx] += (float) $item->jumlah * (float) $item->harga_satuan;
                }
            }
        }

        if (! $hasData) {
            return [
                'empty' => true,
                'message' => "Belum ada data penerimaan dana atau RKAS untuk tahun {$year}.",
                'data' => [],
            ];
        }

        $saldoRunning = $saldoAwal;
        $totalMasuk = 0.0;
        $totalKeluar = 0.0;
        $defisitCount = 0;
        $points = [];

        for ($m = 1; $m <= 12; $m++) {
            $inVal = round($masuk[$m], 2);
            $outVal = round($keluar[$m], 2);
            $saldoRunning = round($saldoRunning + $inVal - $outVal, 2);
            $totalMasuk += $inVal;
            $totalKeluar += $outVal;
            if ($saldoRunning < 0) {
                $defisitCount++;
            }

            $points[] = [
                'bulan' => self::MONTHS[$m - 1],
                'short' => mb_substr(self::MONTHS[$m - 1], 0, 3),
                'masuk' => $inVal,
                'keluar' => $outVal,
                'saldo_kumulatif' => $saldoRunning,
            ];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => [
                    'saldo_awal' => round($saldoAwal, 2),
                    'total_masuk' => round($totalMasuk, 2),
                    'total_keluar' => round($totalKeluar, 2),
                    'saldo_akhir_proyeksi' => round($saldoRunning, 2),
                    'bulan_defisit_count' => $defisitCount,
                ],
                'points' => $points,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildDetailPembayaran(int $year, array $variants, string $rkasMode, string $tahap, string $bulan): array
    {
        $isPerubahan = $rkasMode === 'perubahan';
        $requestedTahap = $tahap === '2' ? 2 : 1;
        $requestedBulan = $bulan !== 'Semua' ? $bulan : null;

        $recipientGroups = [];
        $bankMap = [];
        $monthlyMap = [];
        $summary = [
            'total_penghasilan' => 0.0,
            'total_ppn' => 0.0,
            'total_pph23' => 0.0,
            'total_pph21' => 0.0,
            'total_pajak' => 0.0,
            'total_diterima' => 0.0,
            'recipient_count' => 0,
            'assigned_recipient_count' => 0,
            'unassigned_item_count' => 0,
            'total_items' => 0,
        ];
        $usedAny = false;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }

            // Cek eksplisit sebelum memanggil build() karena build() memicu abort(404) bila model class null
            $targetConcept = $isPerubahan ? 'rkas_perubahan' : 'rkas';
            $targetClass = VariantConfig::getModelClass($targetConcept, $variant);
            $effectiveIsPerubahan = $isPerubahan;

            if ($targetClass === null || ! $this->hasModelTable($targetClass)) {
                if ($isPerubahan) {
                    $fallbackClass = VariantConfig::getModelClass('rkas', $variant);
                    if ($fallbackClass === null || ! $this->hasModelTable($fallbackClass)) {
                        continue;
                    }
                    $effectiveIsPerubahan = false;
                } else {
                    continue;
                }
            }

            $tahapList = $tahap === 'all'
                ? ($effectiveIsPerubahan ? [2] : [1, 2])
                : [$effectiveIsPerubahan ? 2 : $requestedTahap];

            foreach ($tahapList as $tItem) {
                $payload = $this->paymentDetailService->build(
                    variant: $variant,
                    penganggaranId: $peng->id,
                    isPerubahan: $effectiveIsPerubahan,
                    requestedTahap: $tItem,
                    requestedBulan: $requestedBulan,
                );

                // Jika varian non-silpa mengunci ke tahap 1, hindari duplikasi saat loop [1, 2]
                $actualTahap = (int) ($payload['filters']['tahap'] ?? $tItem);
                if ($tahap === 'all' && $tItem === 2 && $actualTahap !== 2) {
                    continue;
                }

                $usedAny = true;
                $s = $payload['summary'] ?? [];
                $summary['total_penghasilan'] += (float) ($s['total_penghasilan'] ?? 0);
                $summary['total_ppn'] += (float) ($s['total_ppn'] ?? 0);
                $summary['total_pph23'] += (float) ($s['total_pph23'] ?? 0);
                $summary['total_pph21'] += (float) ($s['total_pph21'] ?? 0);
                $summary['total_pajak'] += (float) ($s['total_pajak'] ?? 0);
                $summary['total_diterima'] += (float) ($s['total_diterima'] ?? 0);
                $summary['unassigned_item_count'] += (int) ($s['unassigned_item_count'] ?? 0);
                $summary['total_items'] += (int) ($s['total_items'] ?? 0);

                foreach ($payload['monthly_trend'] ?? [] as $mt) {
                    $mName = (string) ($mt['bulan'] ?? '');
                    if ($mName === '') {
                        continue;
                    }
                    if (! isset($monthlyMap[$mName])) {
                        $monthlyMap[$mName] = ['bulan' => $mName, 'penghasilan' => 0.0, 'pajak' => 0.0, 'diterima' => 0.0];
                    }
                    $monthlyMap[$mName]['penghasilan'] += (float) ($mt['penghasilan'] ?? 0);
                    $monthlyMap[$mName]['pajak'] += (float) ($mt['pajak'] ?? 0);
                    $monthlyMap[$mName]['diterima'] += (float) ($mt['diterima'] ?? 0);
                }

                foreach ($payload['recipients'] ?? [] as $rec) {
                    $isUnassigned = (bool) ($rec['is_unassigned'] ?? false);
                    $recKey = $isUnassigned
                        ? RkasPaymentDetailService::UNASSIGNED_KEY
                        : mb_strtolower(trim((string) ($rec['nama_penerima'] ?? '')).'|'.trim((string) ($rec['nomor_rekening'] ?? '')));

                    if (! isset($recipientGroups[$recKey])) {
                        $recipientGroups[$recKey] = [
                            'key' => $recKey,
                            'nama_penerima' => (string) ($rec['nama_penerima'] ?? '-'),
                            'nomor_rekening' => (string) ($rec['nomor_rekening'] ?? '-'),
                            'bank' => (string) ($rec['bank'] ?? '-'),
                            'jabatan' => (string) ($rec['jabatan'] ?? '-'),
                            'is_unassigned' => $isUnassigned,
                            'penghasilan' => 0.0,
                            'pot_ppn' => 0.0,
                            'pot_pph23' => 0.0,
                            'pot_pph21' => 0.0,
                            'pajak' => 0.0,
                            'diterima' => 0.0,
                            'item_count' => 0,
                            'months' => [],
                            'items' => [],
                        ];
                    }

                    $recipientGroups[$recKey]['penghasilan'] += (float) ($rec['penghasilan'] ?? 0);
                    $recipientGroups[$recKey]['pot_ppn'] += (float) ($rec['pot_ppn'] ?? 0);
                    $recipientGroups[$recKey]['pot_pph23'] += (float) ($rec['pot_pph23'] ?? 0);
                    $recipientGroups[$recKey]['pot_pph21'] += (float) ($rec['pot_pph21'] ?? 0);
                    $recipientGroups[$recKey]['pajak'] += (float) ($rec['pajak'] ?? 0);
                    $recipientGroups[$recKey]['diterima'] += (float) ($rec['diterima'] ?? 0);
                    $recipientGroups[$recKey]['item_count'] += (int) ($rec['item_count'] ?? 0);
                    $recipientGroups[$recKey]['months'] = array_values(array_unique(array_merge(
                        $recipientGroups[$recKey]['months'],
                        $rec['months'] ?? []
                    )));

                    foreach ($rec['items'] ?? [] as $it) {
                        $recipientGroups[$recKey]['items'][] = [
                            'bulan' => (string) ($it['bulan'] ?? '-'),
                            'kode_rekening' => (string) ($it['kode_rekening'] ?? '-'),
                            'kode_kegiatan' => (string) ($it['kode_kegiatan'] ?? '-'),
                            'uraian' => (string) ($it['uraian'] ?? '-'),
                            'penghasilan' => (float) ($it['penghasilan'] ?? 0),
                            'pot_ppn' => (float) ($it['pot_ppn'] ?? 0),
                            'pot_pph23' => (float) ($it['pot_pph23'] ?? 0),
                            'pot_pph21' => (float) ($it['pot_pph21'] ?? 0),
                            'pajak' => (float) ($it['pajak'] ?? 0),
                            'diterima' => (float) ($it['diterima'] ?? 0),
                            'variant_label' => VariantConfig::title($variant),
                        ];
                    }
                }
            }
        }

        if (! $usedAny || empty($recipientGroups)) {
            return [
                'empty' => true,
                'message' => 'Belum ada rincian pencairan atau detail pembayaran untuk filter yang dipilih.',
                'data' => [],
            ];
        }

        $recipients = array_values($recipientGroups);
        usort($recipients, function (array $a, array $b) {
            if ($a['is_unassigned'] !== $b['is_unassigned']) {
                return $a['is_unassigned'] ? 1 : -1;
            }

            return $b['penghasilan'] <=> $a['penghasilan'];
        });

        $assignedCount = 0;
        foreach ($recipients as &$r) {
            $r['penghasilan'] = round($r['penghasilan'], 2);
            $r['pot_ppn'] = round($r['pot_ppn'], 2);
            $r['pot_pph23'] = round($r['pot_pph23'], 2);
            $r['pot_pph21'] = round($r['pot_pph21'], 2);
            $r['pajak'] = round($r['pajak'], 2);
            $r['diterima'] = round($r['diterima'], 2);

            if (! $r['is_unassigned']) {
                $assignedCount++;
                $bName = ($r['bank'] !== '' && $r['bank'] !== '-') ? $r['bank'] : 'Bank Lainnya';
                if (! isset($bankMap[$bName])) {
                    $bankMap[$bName] = ['bank' => $bName, 'count' => 0, 'total' => 0.0];
                }
                $bankMap[$bName]['count']++;
                $bankMap[$bName]['total'] += $r['diterima'];
            }
        }
        unset($r);

        $banks = array_values($bankMap);
        usort($banks, fn (array $a, array $b) => $b['total'] <=> $a['total']);
        foreach ($banks as &$b) {
            $b['total'] = round($b['total'], 2);
        }
        unset($b);

        $summary['total_penghasilan'] = round($summary['total_penghasilan'], 2);
        $summary['total_ppn'] = round($summary['total_ppn'], 2);
        $summary['total_pph23'] = round($summary['total_pph23'], 2);
        $summary['total_pph21'] = round($summary['total_pph21'], 2);
        $summary['total_pajak'] = round($summary['total_pajak'], 2);
        $summary['total_diterima'] = round($summary['total_diterima'], 2);
        $summary['recipient_count'] = count($recipients);
        $summary['assigned_recipient_count'] = $assignedCount;

        $monthlyTrend = [];
        foreach (self::MONTHS as $mName) {
            if (isset($monthlyMap[$mName])) {
                $monthlyTrend[] = [
                    'bulan' => $mName,
                    'penghasilan' => round($monthlyMap[$mName]['penghasilan'], 2),
                    'pajak' => round($monthlyMap[$mName]['pajak'], 2),
                    'diterima' => round($monthlyMap[$mName]['diterima'], 2),
                ];
            }
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => $summary,
                'banks' => $banks,
                'recipients' => array_slice($recipients, 0, 100),
                'monthly_trend' => $monthlyTrend,
                'filters' => [
                    'tahap' => $tahap,
                    'bulan' => $bulan,
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRealisasiBku(int $year, array $variants, string $rkasMode): array
    {
        $rencana = array_fill(1, 12, 0.0);
        $realisasi = array_fill(1, 12, 0.0);
        $totalPagu = 0.0;
        $hasData = false;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $hasData = true;
            $totalPagu += (float) ($peng->pagu_anggaran ?? 0);

            [$rkasItems] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, true);
            foreach ($rkasItems as $item) {
                $idx = $this->monthIndex((string) ($item->bulan ?? ''));
                if ($idx !== null) {
                    $rencana[$idx] += (float) $item->jumlah * (float) $item->harga_satuan;
                }
            }

            foreach ($this->fetchBkuExpenseRows($variant, $peng->id) as $bku) {
                $idx = $bku['month'];
                if ($idx >= 1 && $idx <= 12) {
                    $realisasi[$idx] += $bku['nominal'];
                }
            }
        }

        if (! $hasData) {
            return [
                'empty' => true,
                'message' => "Belum ada data RKAS maupun realisasi BKU pada tahun {$year}.",
                'data' => [],
            ];
        }

        $totalRencana = 0.0;
        $totalRealisasi = 0.0;
        $cumRealisasi = 0.0;
        $months = [];

        for ($m = 1; $m <= 12; $m++) {
            $r = round($rencana[$m], 2);
            $a = round($realisasi[$m], 2);
            $totalRencana += $r;
            $totalRealisasi += $a;
            $cumRealisasi += $a;
            $months[] = [
                'bulan' => self::MONTHS[$m - 1],
                'short' => mb_substr(self::MONTHS[$m - 1], 0, 3),
                'rencana' => $r,
                'realisasi' => $a,
                'serapan_kumulatif' => $totalPagu > 0
                    ? round(($cumRealisasi / $totalPagu) * 100, 1)
                    : ($totalRencana > 0 ? round(($cumRealisasi / $totalRencana) * 100, 1) : 0.0),
            ];
        }

        $basis = $totalPagu > 0 ? $totalPagu : $totalRencana;
        $persenSerapan = $basis > 0 ? round(($totalRealisasi / $basis) * 100, 1) : 0.0;

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => [
                    'pagu' => round($totalPagu, 2),
                    'total_rencana' => round($totalRencana, 2),
                    'total_realisasi' => round($totalRealisasi, 2),
                    'sisa_anggaran' => round($basis - $totalRealisasi, 2),
                    'persen_serapan' => $persenSerapan,
                ],
                'months' => $months,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildRekapKasPajak(int $year, array $variants): array
    {
        $totalPenerimaan = 0.0;
        $saldoAwal = 0.0;
        $belanjaTunai = 0.0;
        $belanjaNonTunai = 0.0;
        $totalPajakPusat = 0.0;
        $totalPajakDaerah = 0.0;
        $sudahLapor = 0.0;
        $belumLapor = 0.0;
        $belumLaporCount = 0;
        $jenisPajakMap = [];
        $allTransactions = [];
        $hasData = false;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            $hasData = true;

            $penerimaan = $this->fetchPenerimaanRows($variant, $peng->id);
            $saldoAwal += $penerimaan['saldo_awal'];
            $totalPenerimaan += $penerimaan['total'];

            foreach ($this->fetchBkuExpenseRows($variant, $peng->id) as $row) {
                if (str_contains(mb_strtolower($row['jenis_transaksi']), 'non')) {
                    $belanjaNonTunai += $row['nominal'];
                } else {
                    $belanjaTunai += $row['nominal'];
                }

                $pPusat = $row['total_pajak'];
                $pDaerah = $row['total_pajak_daerah'];
                $pTotal = $pPusat + $pDaerah;
                $totalPajakPusat += $pPusat;
                $totalPajakDaerah += $pDaerah;

                $isReported = $row['tanggal_lapor'] !== null || $row['ntpn'] !== '';
                if ($pTotal > 0) {
                    if ($isReported) {
                        $sudahLapor += $pTotal;
                    } else {
                        $belumLapor += $pTotal;
                        $belumLaporCount++;
                    }
                }

                if ($pPusat > 0) {
                    $label = $row['pajak_label'] !== '' ? $row['pajak_label'] : 'Pajak Pusat';
                    $jenisPajakMap[$label] = ($jenisPajakMap[$label] ?? 0.0) + $pPusat;
                }
                if ($pDaerah > 0) {
                    $label = $row['pajak_daerah_label'] !== '' ? $row['pajak_daerah_label'] : 'Pajak Daerah';
                    $jenisPajakMap[$label] = ($jenisPajakMap[$label] ?? 0.0) + $pDaerah;
                }

                $allTransactions[] = [
                    'tanggal' => $row['tanggal'],
                    'uraian' => $row['uraian'],
                    'toko' => $row['toko'],
                    'jenis_transaksi' => $row['jenis_transaksi'],
                    'nominal' => $row['nominal'],
                    'status_pajak' => $pTotal <= 0 ? 'tanpa_pajak' : ($isReported ? 'terlapor' : 'belum_lapor'),
                    'total_pajak' => round($pTotal, 2),
                    'variant_label' => VariantConfig::title($variant),
                ];
            }
        }

        if (! $hasData) {
            return [
                'empty' => true,
                'message' => "Belum ada data kas dan pajak BKU pada tahun {$year}.",
                'data' => [],
            ];
        }

        usort($allTransactions, fn (array $a, array $b) => $b['nominal'] <=> $a['nominal']);

        $totalBelanja = $belanjaTunai + $belanjaNonTunai;
        $totalPajak = $totalPajakPusat + $totalPajakDaerah;
        $rincianPajak = [];
        foreach ($jenisPajakMap as $label => $val) {
            $rincianPajak[] = ['label' => $label, 'total' => round($val, 2)];
        }
        usort($rincianPajak, fn (array $a, array $b) => $b['total'] <=> $a['total']);

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'kas' => [
                    'saldo_awal' => round($saldoAwal, 2),
                    'total_penerimaan' => round($totalPenerimaan, 2),
                    'belanja_tunai' => round($belanjaTunai, 2),
                    'belanja_nontunai' => round($belanjaNonTunai, 2),
                    'total_belanja' => round($totalBelanja, 2),
                    'saldo_kas_indikatif' => round(($saldoAwal + $totalPenerimaan) - $totalBelanja, 2),
                ],
                'pajak' => [
                    'total_pajak_pusat' => round($totalPajakPusat, 2),
                    'total_pajak_daerah' => round($totalPajakDaerah, 2),
                    'total_pajak' => round($totalPajak, 2),
                    'sudah_lapor' => round($sudahLapor, 2),
                    'belum_lapor' => round($belumLapor, 2),
                    'jumlah_transaksi_belum_lapor' => $belumLaporCount,
                    'rincian' => $rincianPajak,
                ],
                'top_transaksi' => array_slice($allTransactions, 0, 8),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRingkasanPbd(int $year): array
    {
        if (! $this->hasModelTable(PbdPlan::class)) {
            return [
                'empty' => true,
                'message' => 'Modul PBD ARKAS belum tersedia.',
                'data' => [],
            ];
        }

        $plan = PbdPlan::with(['indicators', 'rkjpItems', 'arkasItems'])
            ->where('tahun_perencanaan', $year)
            ->orderByDesc('id')
            ->first();

        if (! $plan) {
            $plan = PbdPlan::with(['indicators', 'rkjpItems', 'arkasItems'])
                ->orderByDesc('tahun_perencanaan')
                ->orderByDesc('id')
                ->first();
        }

        if (! $plan) {
            return [
                'empty' => true,
                'message' => 'Belum ada dokumen Perencanaan Berbasis Data (PBD) yang dibuat.',
                'data' => [],
            ];
        }

        $baik = 0;
        $sedang = 0;
        $kurang = 0;
        $priorityIndicators = [];

        foreach ($plan->indicators as $ind) {
            $level = mb_strtolower(trim((string) ($ind->capaian_level ?? '')));
            if (str_contains($level, 'baik') || str_contains($level, 'di atas') || str_contains($level, 'mencapai')) {
                $baik++;
            } elseif (str_contains($level, 'sedang') || str_contains($level, 'cukup')) {
                $sedang++;
            } elseif ($level !== '') {
                $kurang++;
            }

            if (count($priorityIndicators) < 6 && ($ind->is_parent || str_contains($level, 'kurang') || str_contains($level, 'sedang'))) {
                $priorityIndicators[] = [
                    'kode' => (string) ($ind->kode_indikator ?? '-'),
                    'nama' => (string) ($ind->nama_indikator ?? '-'),
                    'capaian_label' => (string) ($ind->capaian_label ?? '-'),
                    'capaian_level' => (string) ($ind->capaian_level ?? '-'),
                    'skor' => (string) ($ind->skor_sekarang ?? '-'),
                ];
            }
        }

        $rkjpItems = $plan->rkjpItems;
        $arkasItems = $plan->arkasItems;
        $totalEstimasi = (float) $arkasItems->sum(fn ($it) => (float) ($it->total ?? 0));

        $topBenahi = $rkjpItems->take(8)->map(fn ($it) => [
            'kode_indikator' => (string) ($it->kode_indikator ?? '-'),
            'kegiatan_benahi' => (string) ($it->kegiatan_benahi ?? '-'),
            'akar_masalah' => (string) ($it->akar_masalah ?? '-'),
            'butuh_biaya' => (bool) ($it->butuh_biaya ?? false),
        ])->values()->all();

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'plan' => [
                    'tahun_rapor' => (int) $plan->tahun_rapor,
                    'tahun_perencanaan' => (int) $plan->tahun_perencanaan,
                    'nama_satuan' => (string) ($plan->nama_satuan ?? '-'),
                    'status' => (string) ($plan->status ?? 'draft'),
                    'target_pagu' => round((float) ($plan->target_pagu_anggaran ?? 0), 2),
                ],
                'indicators' => [
                    'total' => $plan->indicators->count(),
                    'baik' => $baik,
                    'sedang' => $sedang,
                    'kurang' => $kurang,
                    'priority' => $priorityIndicators,
                ],
                'rkjp' => [
                    'jumlah_rkjp' => $rkjpItems->count(),
                    'butuh_biaya_count' => $rkjpItems->filter(fn ($it) => (bool) ($it->butuh_biaya ?? false))->count(),
                    'top_benahi' => $topBenahi,
                ],
                'arkas' => [
                    'jumlah_arkas' => $arkasItems->count(),
                    'total_estimasi' => round($totalEstimasi, 2),
                    'target_pagu' => round((float) ($plan->target_pagu_anggaran ?? 0), 2),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRingkasanSarpras(int $year): array
    {
        if (! $this->hasModelTable(SarprasRuangan::class) || ! $this->hasModelTable(SarprasBarang::class)) {
            return [
                'empty' => true,
                'message' => 'Modul Sarpras & KIR belum tersedia.',
                'data' => [],
            ];
        }

        $totalRuangan = SarprasRuangan::query()->count();
        $barangs = SarprasBarang::with('ruangan')
            ->where('status_aset', SarprasBarang::STATUS_AKTIF)
            ->get();

        $kebutuhans = collect();
        if ($this->hasModelTable(SarprasKebutuhan::class)) {
            $kebutuhans = SarprasKebutuhan::query()->where('tahun_rencana', $year)->get();
            if ($kebutuhans->isEmpty()) {
                $kebutuhans = SarprasKebutuhan::query()->get();
            }
        }

        if ($totalRuangan === 0 && $barangs->isEmpty() && $kebutuhans->isEmpty()) {
            return [
                'empty' => true,
                'message' => 'Belum ada data ruangan, inventaris, maupun usulan kebutuhan sarpras.',
                'data' => [],
            ];
        }

        $totalUnit = 0;
        $totalBaik = 0;
        $totalNilai = 0.0;
        $kibMap = [];
        $rusakBeratTop = [];

        foreach (SarprasBarang::KATEGORI_KIB as $kibKey => $kibLabel) {
            $kibMap[$kibKey] = [
                'key' => $kibKey,
                'label' => $kibLabel,
                'short' => strtoupper(str_replace('_', ' ', $kibKey === 'ekstrakomptabel' ? 'EKSTRA' : $kibKey)),
                'baik' => 0,
                'rusak_ringan' => 0,
                'rusak_berat' => 0,
                'nilai' => 0.0,
            ];
        }

        foreach ($barangs as $b) {
            $bQty = (int) ($b->jumlah_baik ?? 0);
            $rrQty = (int) ($b->jumlah_rusak_ringan ?? 0);
            $rbQty = (int) ($b->jumlah_rusak_berat ?? 0);
            $qty = max((int) ($b->jumlah_total ?? 0), $bQty + $rrQty + $rbQty);
            $nilai = (float) ($b->total_harga ?? 0);

            $totalUnit += $qty;
            $totalBaik += $bQty;
            $totalNilai += $nilai;

            $kibKey = (string) ($b->kategori_kib ?? 'ekstrakomptabel');
            if (! isset($kibMap[$kibKey])) {
                $kibMap[$kibKey] = [
                    'key' => $kibKey,
                    'label' => $kibKey,
                    'short' => strtoupper($kibKey),
                    'baik' => 0,
                    'rusak_ringan' => 0,
                    'rusak_berat' => 0,
                    'nilai' => 0.0,
                ];
            }
            $kibMap[$kibKey]['baik'] += $bQty;
            $kibMap[$kibKey]['rusak_ringan'] += $rrQty;
            $kibMap[$kibKey]['rusak_berat'] += $rbQty;
            $kibMap[$kibKey]['nilai'] += $nilai;

            if ($rbQty > 0) {
                $rusakBeratTop[] = [
                    'nama_barang' => (string) $b->nama_barang,
                    'ruangan' => (string) ($b->ruangan->nama_ruangan ?? '-'),
                    'kategori' => $kibMap[$kibKey]['short'],
                    'jumlah_rb' => $rbQty,
                    'nilai' => round($nilai, 2),
                ];
            }
        }

        usort($rusakBeratTop, fn (array $a, array $b) => $b['jumlah_rb'] <=> $a['jumlah_rb'] ?: $b['nilai'] <=> $a['nilai']);

        $byKib = [];
        foreach ($kibMap as $row) {
            if (($row['baik'] + $row['rusak_ringan'] + $row['rusak_berat']) === 0 && $row['nilai'] <= 0) {
                continue;
            }
            $row['nilai'] = round($row['nilai'], 2);
            $byKib[] = $row;
        }

        $totalEstimasiKebutuhan = (float) $kebutuhans->sum(fn ($k) => (float) ($k->estimasi_total ?? 0));
        $prioritasTinggi = $kebutuhans->filter(fn ($k) => ($k->prioritas ?? '') === 'tinggi')->count();
        $topKebutuhan = $kebutuhans->sortByDesc(fn ($k) => (float) ($k->estimasi_total ?? 0))
            ->take(5)
            ->map(fn ($k) => [
                'nama_kebutuhan' => (string) $k->nama_kebutuhan,
                'prioritas' => (string) ($k->prioritas ?? 'sedang'),
                'volume' => (float) ($k->volume ?? 0),
                'satuan' => (string) ($k->satuan ?? '-'),
                'estimasi_total' => round((float) ($k->estimasi_total ?? 0), 2),
                'status' => (string) ($k->status ?? 'usulan'),
            ])
            ->values()
            ->all();

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'summary' => [
                    'total_ruangan' => $totalRuangan,
                    'total_unit' => $totalUnit,
                    'persen_baik' => $totalUnit > 0 ? round(($totalBaik / $totalUnit) * 100, 1) : 0.0,
                    'total_nilai_perolehan' => round($totalNilai, 2),
                ],
                'by_kib' => $byKib,
                'rusak_berat_top' => array_slice($rusakBeratTop, 0, 6),
                'kebutuhan' => [
                    'jumlah_usulan' => $kebutuhans->count(),
                    'total_estimasi' => round($totalEstimasiKebutuhan, 2),
                    'prioritas_tinggi_count' => $prioritasTinggi,
                    'top_usulan' => $topKebutuhan,
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildPenutupPengesahan(int $year, array $variants): array
    {
        $sekolah = $this->resolveSekolahProfile();
        $kepala = '-';
        $nipKepala = '-';
        $bendahara = '-';
        $nipBendahara = '-';
        $komite = '-';

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            if ($kepala === '-' && ! empty($peng->kepala_sekolah)) {
                $kepala = (string) $peng->kepala_sekolah;
                $nipKepala = method_exists($peng, 'formatNipKepalaSekolah')
                    ? $peng->formatNipKepalaSekolah('-')
                    : (string) ($peng->nip_kepala_sekolah ?: '-');
            }
            if ($bendahara === '-' && ! empty($peng->bendahara)) {
                $bendahara = (string) $peng->bendahara;
                $nipBendahara = method_exists($peng, 'formatNipBendahara')
                    ? $peng->formatNipBendahara('-')
                    : (string) ($peng->nip_bendahara ?: '-');
            }
            if ($komite === '-' && ! empty($peng->komite)) {
                $komite = (string) $peng->komite;
            }
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'sekolah' => $sekolah,
                'signers' => [
                    'kepala_sekolah' => $kepala,
                    'nip_kepala_sekolah' => $nipKepala,
                    'bendahara' => $bendahara,
                    'nip_bendahara' => $nipBendahara,
                    'komite' => $komite,
                ],
            ],
        ];
    }

    // ─── Shared Helpers ───────────────────────────────────────────

    /**
     * @return array{nama_sekolah: string, npsn: string, alamat: string, kecamatan: string, kabupaten_kota: string, provinsi: string}
     */
    private function resolveSekolahProfile(): array
    {
        $profile = $this->hasModelTable(SekolahProfile::class)
            ? SekolahProfile::query()->first()
            : null;

        return [
            'nama_sekolah' => (string) ($profile->nama_sekolah ?? 'Sekolah SIKAS'),
            'npsn' => (string) ($profile->npsn ?? '-'),
            'alamat' => (string) ($profile->alamat ?? '-'),
            'kecamatan' => (string) ($profile->kecamatan ?? '-'),
            'kabupaten_kota' => (string) ($profile->kabupaten_kota ?? '-'),
            'provinsi' => (string) ($profile->provinsi ?? '-'),
        ];
    }

    private function findPenganggaran(string $variant, int $year): ?object
    {
        $pengClass = VariantConfig::getModelClass('penganggaran', $variant);
        if ($pengClass === null || ! $this->hasModelTable($pengClass)) {
            return null;
        }

        return $pengClass::query()
            ->where('tahun_anggaran', $year)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array{0: Collection<int, mixed>, 1: string}
     */
    private function fetchRkasItemsForPenganggaran(string $variant, int|string $penganggaranId, string $requestedMode, bool $fallbackToAwal): array
    {
        $fk = VariantConfig::penganggaranFk($variant);

        if ($requestedMode === 'perubahan') {
            $perubahanClass = VariantConfig::getModelClass('rkas_perubahan', $variant);
            if ($perubahanClass !== null && $this->hasModelTable($perubahanClass)) {
                $items = $perubahanClass::with(['kodeKegiatan', 'rekeningBelanja'])
                    ->where($fk, $penganggaranId)
                    ->orderBy('id')
                    ->get();
                if ($items->isNotEmpty() || ! $fallbackToAwal) {
                    return [$items, 'perubahan'];
                }
            } elseif (! $fallbackToAwal) {
                return [collect(), 'perubahan'];
            }
        }

        $rkasClass = VariantConfig::getModelClass('rkas', $variant);
        if ($rkasClass === null || ! $this->hasModelTable($rkasClass)) {
            return [collect(), 'awal'];
        }

        $items = $rkasClass::with(['kodeKegiatan', 'rekeningBelanja'])
            ->where($fk, $penganggaranId)
            ->orderBy('id')
            ->get();

        return [$items, 'awal'];
    }

    /**
     * @param  array<int, string>  $variants
     * @return Collection<int, array<string, mixed>>
     */
    private function collectFilteredRkasEntries(int $year, array $variants, string $rkasMode, string $tahap, string $bulan): Collection
    {
        $entries = collect();

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            if (! $peng) {
                continue;
            }
            [$items] = $this->fetchRkasItemsForPenganggaran($variant, $peng->id, $rkasMode, true);
            $entries = $entries->concat($this->normalizeRkasItems($items, $variant, $tahap, $bulan));
        }

        return $entries;
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function normalizeRkasItems(Collection $items, string $variant, string $tahap, string $bulan): Collection
    {
        $activeMonths = $this->resolveActiveMonths($tahap, $bulan);
        $variantLabel = VariantConfig::title($variant);

        return $items
            ->filter(function ($item) use ($activeMonths) {
                if ($activeMonths === null) {
                    return true;
                }

                return in_array(trim((string) ($item->bulan ?? '')), $activeMonths, true);
            })
            ->map(function ($item) use ($variant, $variantLabel) {
                $qty = (float) ($item->jumlah ?? 0);
                $price = (float) ($item->harga_satuan ?? 0);

                return [
                    'id' => (int) ($item->id ?? 0),
                    'variant' => $variant,
                    'variant_label' => $variantLabel,
                    'kode_kegiatan' => trim((string) ($item->kodeKegiatan->kode ?? '')),
                    'program' => trim((string) ($item->kodeKegiatan->program ?? '')),
                    'sub_program' => trim((string) ($item->kodeKegiatan->sub_program ?? '')),
                    'kegiatan_uraian' => trim((string) ($item->kodeKegiatan->uraian ?? '')),
                    'kode_rekening' => trim((string) ($item->rekeningBelanja->kode_rekening ?? '')),
                    'uraian' => trim((string) ($item->uraian ?? '')),
                    'bulan' => trim((string) ($item->bulan ?? '')),
                    'jumlah' => $qty,
                    'satuan' => trim((string) ($item->satuan ?? '-')),
                    'harga_satuan' => round($price, 2),
                    'total' => round($qty * $price, 2),
                ];
            })
            ->values();
    }

    /**
     * @return array{saldo_awal: float, total: float, by_month: array<int, float>}
     */
    private function fetchPenerimaanRows(string $variant, int|string $penganggaranId): array
    {
        $byMonth = array_fill(1, 12, 0.0);
        $saldoAwal = 0.0;
        $total = 0.0;

        $class = VariantConfig::getModelClass('penerimaan_dana', $variant);
        if ($class === null || ! $this->hasModelTable($class)) {
            return ['saldo_awal' => 0.0, 'total' => 0.0, 'by_month' => $byMonth];
        }

        $fk = VariantConfig::penganggaranFk($variant);
        $rows = $class::query()->where($fk, $penganggaranId)->get();

        foreach ($rows as $row) {
            $sa = (float) ($row->saldo_awal ?? 0);
            $jumlah = (float) ($row->jumlah_dana ?? 0);
            if ($sa > 0) {
                $saldoAwal += $sa;
            }
            if ($jumlah > 0) {
                $total += $jumlah;
                $m = $this->parseMonthFromDate($row->tanggal_terima ?? null) ?? 1;
                $byMonth[$m] += $jumlah;
            }
        }

        return [
            'saldo_awal' => round($saldoAwal, 2),
            'total' => round($total, 2),
            'by_month' => $byMonth,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchBkuExpenseRows(string $variant, int|string $penganggaranId): Collection
    {
        $class = VariantConfig::getModelClass('bku', $variant);
        if ($class === null || ! $this->hasModelTable($class)) {
            return collect();
        }

        $fk = VariantConfig::penganggaranFk($variant);
        $rows = $class::query()->where($fk, $penganggaranId)->get();

        return $rows
            ->filter(function ($row) {
                if ((bool) ($row->is_bunga_record ?? false)) {
                    return false;
                }
                $kotor = (float) ($row->total_transaksi_kotor ?? 0);
                $belanja = (float) ($row->dibelanjakan ?? 0);

                return ($kotor > 0 ? $kotor : $belanja) > 0;
            })
            ->map(function ($row) {
                $kotor = (float) ($row->total_transaksi_kotor ?? 0);
                $belanja = (float) ($row->dibelanjakan ?? 0);
                $nominal = round($kotor > 0 ? $kotor : $belanja, 2);
                $tanggalRaw = $row->tanggal_transaksi ?? null;

                return [
                    'id' => (int) ($row->id ?? 0),
                    'tanggal' => $tanggalRaw ? $this->formatShortDate($tanggalRaw) : '-',
                    'month' => $this->parseMonthFromDate($tanggalRaw) ?? 1,
                    'uraian' => trim((string) ($row->uraian ?: ($row->uraian_opsional ?? '-'))),
                    'toko' => trim((string) ($row->nama_toko ?: ($row->nama_penerima_pembayaran ?? '-'))),
                    'jenis_transaksi' => trim((string) ($row->jenis_transaksi ?? 'Tunai')),
                    'nominal' => $nominal,
                    'pajak_label' => trim((string) ($row->pajak ?? '')),
                    'total_pajak' => (float) ($row->total_pajak ?? 0),
                    'pajak_daerah_label' => trim((string) ($row->pajak_daerah ?? '')),
                    'total_pajak_daerah' => (float) ($row->total_pajak_daerah ?? 0),
                    'tanggal_lapor' => $row->tanggal_lapor ?? null,
                    'ntpn' => trim((string) ($row->ntpn ?? '')),
                ];
            })
            ->values();
    }

    /**
     * @return array<int, string>|null
     */
    private function resolveActiveMonths(string $tahap, string $bulan): ?array
    {
        if ($bulan !== 'Semua' && in_array($bulan, self::MONTHS, true)) {
            return [$bulan];
        }
        if ($tahap === '1') {
            return self::TAHAP_1_MONTHS;
        }
        if ($tahap === '2') {
            return self::TAHAP_2_MONTHS;
        }

        return null;
    }

    private function extractSnpCode(string $kodeKegiatan): string
    {
        $digits = preg_replace('/[^0-9]/', '', $kodeKegiatan) ?? '';
        $prefix = substr($digits, 0, 2);

        return isset(self::SNP_LABELS[$prefix]) ? $prefix : ($prefix !== '' ? $prefix : '00');
    }

    private function monthIndex(string $bulan): ?int
    {
        $pos = array_search(trim($bulan), self::MONTHS, true);

        return $pos === false ? null : ($pos + 1);
    }

    private function parseMonthFromDate(mixed $date): ?int
    {
        if (! $date) {
            return null;
        }
        try {
            return (int) Carbon::parse($date)->month;
        } catch (Throwable) {
            return null;
        }
    }

    private function formatShortDate(mixed $date): string
    {
        try {
            return Carbon::parse($date)->format('d/m/Y');
        } catch (Throwable) {
            return (string) $date;
        }
    }

    // ─── 12 Buku Rekapitulasi BKU (Penatausahaan/Rekapitulasi.tsx) ───

    /**
     * @return array<string, mixed>|null
     */
    private function invokeVariantController(string $controllerClass, string $method, string $variant, array $query): ?array
    {
        $prev = app()->bound('variant') ? app('variant') : null;
        app()->instance('variant', $variant);

        try {
            $controller = app()->make($controllerClass);
            $request = Request::create('/canvas-internal', 'GET', $query);

            foreach ($controller->getMiddleware() as $mw) {
                $closure = $mw['middleware'] ?? null;
                if ($closure instanceof Closure) {
                    $closure($request, fn ($r) => $r);
                }
            }

            $response = $controller->{$method}($request);
            if (! method_exists($response, 'getStatusCode') || $response->getStatusCode() !== 200) {
                return null;
            }
            $data = method_exists($response, 'getData') ? $response->getData(true) : null;
            if (! is_array($data) || (isset($data['success']) && $data['success'] === false)) {
                return null;
            }

            return $data;
        } catch (Throwable) {
            return null;
        } finally {
            if ($prev !== null) {
                app()->instance('variant', $prev);
            }
        }
    }

    private function resolveSingleVariant(int $year, string $requestedVariant): string
    {
        if ($requestedVariant !== 'all' && VariantConfig::isValid($requestedVariant)) {
            return $requestedVariant;
        }

        foreach (VariantConfig::VARIANTS as $v) {
            $peng = $this->findPenganggaran($v, $year);
            if ($peng) {
                $bkuClass = VariantConfig::getModelClass('bku', $v);
                if ($bkuClass !== null && $this->hasModelTable($bkuClass)) {
                    $fk = VariantConfig::penganggaranFk($v);
                    if ($bkuClass::query()->where($fk, $peng->id)->exists()) {
                        return $v;
                    }
                }
            }
        }

        foreach (VariantConfig::VARIANTS as $v) {
            if ($this->findPenganggaran($v, $year)) {
                return $v;
            }
        }

        return VariantConfig::REGULER;
    }

    private function resolveDefaultMonth(int $year, string $variant, string $requestedBulan): string
    {
        if ($requestedBulan !== 'Semua' && in_array($requestedBulan, self::MONTHS, true)) {
            return $requestedBulan;
        }

        $peng = $this->findPenganggaran($variant, $year);
        if ($peng) {
            $rows = $this->fetchBkuExpenseRows($variant, $peng->id);
            if ($rows->isNotEmpty()) {
                $maxMonth = (int) $rows->max('month');
                if ($maxMonth >= 1 && $maxMonth <= 12) {
                    return self::MONTHS[$maxMonth - 1];
                }
            }
        }

        return 'Januari';
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBkpBank(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $peng = $this->findPenganggaran($variant, $year);
        if (! $peng) {
            return ['empty' => true, 'message' => 'Belum ada data penganggaran untuk '.VariantConfig::title($variant)." tahun {$year}.", 'data' => []];
        }

        $raw = $this->invokeVariantController(BukuBankController::class, 'getBkpBankData', $variant, [
            'tahun' => $year,
            'bulan' => mb_strtolower($bulan),
        ]);

        if (! $raw) {
            return ['empty' => true, 'message' => "Belum ada data BKP Bank bulan {$bulan} tahun {$year}.", 'data' => []];
        }

        $d = $raw['data'] ?? [];
        $items = collect($raw['items'] ?? [])->map(fn ($it) => [
            'tanggal' => $this->formatShortDate($it['tanggal'] ?? null),
            'no_bukti' => (string) ($it['no_bukti'] ?? '-'),
            'kode_rekening' => (string) ($it['kode_rekening'] ?? '-'),
            'uraian' => (string) ($it['uraian'] ?? ($it['uraian_opsional'] ?? '-')),
            'penerimaan' => round((float) ($it['penerimaan'] ?? 0), 2),
            'pengeluaran' => round((float) ($it['pengeluaran'] ?? 0), 2),
        ])->values()->all();

        $totalIn = collect($items)->sum('penerimaan');
        $totalOut = collect($items)->sum('pengeluaran');

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'book_type' => 'bkp_bank',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'saldo_awal' => round((float) ($d['saldo_awal'] ?? 0), 2),
                    'total_penerimaan' => round((float) ($d['total_penerimaan_dana'] ?? $totalIn), 2),
                    'total_pengeluaran' => round((float) ($d['total_belanja_non_tunai'] ?? $totalOut), 2),
                    'saldo_akhir' => round((float) ($d['saldo_akhir'] ?? 0), 2),
                ],
                'items' => $items,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBkpPembantu(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $peng = $this->findPenganggaran($variant, $year);
        if (! $peng) {
            return ['empty' => true, 'message' => 'Belum ada data penganggaran untuk '.VariantConfig::title($variant)." tahun {$year}.", 'data' => []];
        }

        $raw = $this->invokeVariantController(BukuKasPembantuTunaiController::class, 'getBkpPembantuData', $variant, [
            'tahun' => $year,
            'bulan' => mb_strtolower($bulan),
        ]);

        if (! $raw) {
            return ['empty' => true, 'message' => "Belum ada data BKP Pembantu Tunai bulan {$bulan} tahun {$year}.", 'data' => []];
        }

        $d = $raw['data'] ?? [];
        $items = collect($raw['items'] ?? [])->map(fn ($it) => [
            'tanggal' => $this->formatShortDate($it['tanggal'] ?? null),
            'no_bukti' => (string) ($it['no_bukti'] ?? '-'),
            'kode_rekening' => (string) ($it['kode_rekening'] ?? '-'),
            'uraian' => (string) ($it['uraian'] ?? '-'),
            'penerimaan' => round((float) ($it['penerimaan'] ?? 0), 2),
            'pengeluaran' => round((float) ($it['pengeluaran'] ?? 0), 2),
        ])->values()->all();

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'book_type' => 'bkp_pembantu',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'saldo_awal' => round((float) ($d['saldoAwalTunai'] ?? 0), 2),
                    'total_penerimaan' => round((float) ($d['totalPenerimaan'] ?? 0), 2),
                    'total_pengeluaran' => round((float) ($d['totalPengeluaran'] ?? 0), 2),
                    'saldo_akhir' => round((float) ($d['currentSaldo'] ?? 0), 2),
                ],
                'items' => $items,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBkpUmum(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $peng = $this->findPenganggaran($variant, $year);
        if (! $peng) {
            return ['empty' => true, 'message' => 'Belum ada data penganggaran untuk '.VariantConfig::title($variant)." tahun {$year}.", 'data' => []];
        }

        $raw = $this->invokeVariantController(BukuKasUmumController::class, 'getRekapanBkuAjax', $variant, [
            'tahun' => $year,
            'bulan' => $bulan,
        ]);

        if ($raw && ! empty($raw['data'])) {
            $d = $raw['data'];
            $items = collect($raw['items'] ?? ($d['items'] ?? []))->map(fn ($it) => [
                'tanggal' => $this->formatShortDate($it['tanggal'] ?? ($it['tanggal_transaksi'] ?? null)),
                'no_bukti' => (string) ($it['no_bukti'] ?? ($it['nomor_nota'] ?? '-')),
                'kode_rekening' => (string) ($it['kode_rekening'] ?? '-'),
                'uraian' => (string) ($it['uraian'] ?? '-'),
                'penerimaan' => round((float) ($it['penerimaan'] ?? 0), 2),
                'pengeluaran' => round((float) ($it['pengeluaran'] ?? 0), 2),
                'saldo' => isset($it['saldo']) ? round((float) $it['saldo'], 2) : null,
            ])->values()->all();

            return [
                'empty' => false,
                'message' => null,
                'data' => [
                    'book_type' => 'bkp_umum',
                    'resolved_variant' => $variant,
                    'resolved_variant_title' => VariantConfig::title($variant),
                    'bulan' => $bulan,
                    'summary' => [
                        'saldo_awal' => round((float) ($d['saldo_awal'] ?? 0), 2),
                        'total_penerimaan' => round((float) ($d['total_penerimaan'] ?? 0), 2),
                        'total_pengeluaran' => round((float) ($d['total_pengeluaran'] ?? 0), 2),
                        'saldo_akhir' => round((float) ($d['saldo_akhir'] ?? 0), 2),
                    ],
                    'items' => $items,
                ],
            ];
        }

        // Fallback aman berbasis kolom inti bila DB belum memiliki kolom tanggal_lapor_pajak_daerah
        $mIdx = $this->monthIndex($bulan) ?? 1;
        $penerimaan = $this->fetchPenerimaanRows($variant, $peng->id);
        $bkuRows = $this->fetchBkuExpenseRows($variant, $peng->id);

        $saldoAwal = $penerimaan['saldo_awal'];
        for ($m = 1; $m < $mIdx; $m++) {
            $saldoAwal += $penerimaan['by_month'][$m];
        }
        $prevOut = $bkuRows->filter(fn ($r) => $r['month'] < $mIdx)->sum('nominal');
        $saldoAwal = round($saldoAwal - $prevOut, 2);

        $monthIn = round((float) ($penerimaan['by_month'][$mIdx] ?? 0.0), 2);
        $monthOutRows = $bkuRows->filter(fn ($r) => $r['month'] === $mIdx)->values();
        $items = [];
        $running = $saldoAwal;

        if ($monthIn > 0) {
            $running += $monthIn;
            $items[] = [
                'tanggal' => '01/'.str_pad((string) $mIdx, 2, '0', STR_PAD_LEFT)."/{$year}",
                'no_bukti' => 'TERIMA',
                'kode_rekening' => '4.3.1.01.',
                'uraian' => 'Penerimaan Dana '.VariantConfig::title($variant)." bulan {$bulan}",
                'penerimaan' => $monthIn,
                'pengeluaran' => 0.0,
                'saldo' => round($running, 2),
            ];
        }

        foreach ($monthOutRows as $r) {
            $running -= $r['nominal'];
            $items[] = [
                'tanggal' => $r['tanggal'],
                'no_bukti' => '-',
                'kode_rekening' => '-',
                'uraian' => $r['uraian'],
                'penerimaan' => 0.0,
                'pengeluaran' => $r['nominal'],
                'saldo' => round($running, 2),
            ];
        }

        $totalOut = round((float) $monthOutRows->sum('nominal'), 2);

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'book_type' => 'bkp_umum',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'saldo_awal' => $saldoAwal,
                    'total_penerimaan' => $monthIn,
                    'total_pengeluaran' => $totalOut,
                    'saldo_akhir' => round($saldoAwal + $monthIn - $totalOut, 2),
                ],
                'items' => $items,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBkpPajak(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $peng = $this->findPenganggaran($variant, $year);
        if (! $peng) {
            return ['empty' => true, 'message' => 'Belum ada data penganggaran untuk '.VariantConfig::title($variant)." tahun {$year}.", 'data' => []];
        }

        $raw = $this->invokeVariantController(BukuPajakController::class, 'getBkpPajakData', $variant, [
            'tahun' => $year,
            'bulan' => $bulan,
        ]);

        if ($raw && isset($raw['data'])) {
            $d = $raw['data'];
            $items = collect($raw['items'] ?? ($d['items'] ?? []))->map(fn ($it) => [
                'tanggal' => $this->formatShortDate($it['tanggal'] ?? null),
                'no_bukti' => (string) ($it['no_bukti'] ?? ($it['ntpn'] ?? '-')),
                'kode_rekening' => (string) ($it['jenis_pajak'] ?? ($it['pajak'] ?? 'Pajak')),
                'uraian' => (string) ($it['uraian'] ?? '-'),
                'penerimaan' => round((float) ($it['penerimaan'] ?? ($it['pungut'] ?? 0)), 2),
                'pengeluaran' => round((float) ($it['pengeluaran'] ?? ($it['setor'] ?? 0)), 2),
            ])->values()->all();

            return [
                'empty' => false,
                'message' => null,
                'data' => [
                    'book_type' => 'bkp_pajak',
                    'resolved_variant' => $variant,
                    'resolved_variant_title' => VariantConfig::title($variant),
                    'bulan' => $bulan,
                    'summary' => [
                        'saldo_awal' => round((float) ($d['saldo_awal'] ?? 0), 2),
                        'total_penerimaan' => round((float) ($d['total_penerimaan'] ?? ($d['total_pungut'] ?? 0)), 2),
                        'total_pengeluaran' => round((float) ($d['total_pengeluaran'] ?? ($d['total_setor'] ?? 0)), 2),
                        'saldo_akhir' => round((float) ($d['saldo_akhir'] ?? 0), 2),
                    ],
                    'items' => $items,
                ],
            ];
        }

        // Fallback aman berbasis kolom pajak pusat & daerah
        $mIdx = $this->monthIndex($bulan) ?? 1;
        $rows = $this->fetchBkuExpenseRows($variant, $peng->id)
            ->filter(fn ($r) => $r['month'] === $mIdx && ($r['total_pajak'] > 0 || $r['total_pajak_daerah'] > 0))
            ->values();

        $totalPungut = 0.0;
        $totalSetor = 0.0;
        $items = [];

        foreach ($rows as $r) {
            $pTotal = round($r['total_pajak'] + $r['total_pajak_daerah'], 2);
            $isSetor = $r['tanggal_lapor'] !== null || $r['ntpn'] !== '';
            $totalPungut += $pTotal;
            if ($isSetor) {
                $totalSetor += $pTotal;
            }
            $items[] = [
                'tanggal' => $r['tanggal'],
                'no_bukti' => $r['ntpn'] !== '' ? $r['ntpn'] : 'BELUM LAPOR',
                'kode_rekening' => trim(($r['pajak_label'] ?: '').' '.($r['pajak_daerah_label'] ?: '')) ?: 'Pajak',
                'uraian' => $r['uraian'],
                'penerimaan' => $pTotal,
                'pengeluaran' => $isSetor ? $pTotal : 0.0,
            ];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'book_type' => 'bkp_pajak',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'saldo_awal' => 0.0,
                    'total_penerimaan' => round($totalPungut, 2),
                    'total_pengeluaran' => round($totalSetor, 2),
                    'saldo_akhir' => round($totalPungut - $totalSetor, 2),
                ],
                'items' => $items,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBkpRob(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $raw = $this->invokeVariantController(BukuRobController::class, 'getBkpRobData', $variant, [
            'tahun' => $year,
            'bulan' => mb_strtolower($bulan),
        ]);

        if (! $raw) {
            return ['empty' => true, 'message' => "Belum ada data Rincian Objek Belanja (ROB) bulan {$bulan} tahun {$year}.", 'data' => []];
        }

        $d = $raw['data'] ?? [];
        $robData = is_array($raw['rob_data'] ?? null) ? $raw['rob_data'] : [];
        $groups = [];

        foreach ($robData as $kode => $group) {
            $txs = collect($group['transactions'] ?? ($group['items'] ?? []))->map(fn ($t) => [
                'tanggal' => $this->formatShortDate($t['tanggal'] ?? ($t['tanggal_transaksi'] ?? null)),
                'no_bukti' => (string) ($t['no_bukti'] ?? ($t['nomor_nota'] ?? '-')),
                'uraian' => (string) ($t['uraian'] ?? '-'),
                'realisasi' => round((float) ($t['realisasi'] ?? ($t['jumlah'] ?? ($t['pengeluaran'] ?? 0))), 2),
            ])->values()->all();

            $groups[] = [
                'kode_rekening' => (string) $kode,
                'nama_rekening' => (string) ($group['nama_rekening'] ?? ($group['rincian_objek'] ?? $kode)),
                'total' => round((float) ($group['total'] ?? ($group['total_realisasi'] ?? collect($txs)->sum('realisasi'))), 2),
                'items' => $txs,
            ];
        }

        return [
            'empty' => empty($groups) && ((float) ($d['total_realisasi'] ?? 0) <= 0),
            'message' => empty($groups) ? "Belum ada transaksi ROB bulan {$bulan} tahun {$year}." : null,
            'data' => [
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'saldo_awal' => round((float) ($d['saldo_awal'] ?? 0), 2),
                    'total_realisasi' => round((float) ($d['total_realisasi'] ?? 0), 2),
                    'sisa_anggaran' => round((float) ($d['sisa_anggaran'] ?? 0), 2),
                    'jumlah_rekening' => count($groups),
                ],
                'groups' => $groups,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBkpReg(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $raw = $this->invokeVariantController(RegistrasiPenutupanKasController::class, 'getBkpRegData', $variant, [
            'tahun' => $year,
            'bulan' => mb_strtolower($bulan),
        ]);

        if (! $raw || ! isset($raw['data'])) {
            return ['empty' => true, 'message' => "Belum ada data Register Penutupan Kas bulan {$bulan} tahun {$year}.", 'data' => []];
        }

        $d = $raw['data'];

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'mode' => 'bkp_reg',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'total_penerimaan' => round((float) ($d['totalPenerimaan'] ?? 0), 2),
                    'total_pengeluaran' => round((float) ($d['totalPengeluaran'] ?? 0), 2),
                    'saldo_buku' => round((float) ($d['saldoBuku'] ?? 0), 2),
                    'saldo_kas_tunai' => round((float) ($d['saldoKas'] ?? 0), 2),
                    'saldo_bank' => round((float) ($d['saldoBank'] ?? 0), 2),
                    'total_uang_kertas' => round((float) ($d['totalUangKertas'] ?? 0), 2),
                    'total_uang_logam' => round((float) ($d['totalUangLogam'] ?? 0), 2),
                    'perbedaan' => round((float) (($d['saldoKas'] ?? 0) - ($d['saldoBuku'] ?? 0)), 2),
                    'penjelasan' => null,
                ],
                'uang_kertas' => $d['uangKertas'] ?? [],
                'uang_logam' => $d['uangLogam'] ?? [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBaPenutupan(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $raw = $this->invokeVariantController(BeritaAcaraPenutupanController::class, 'getBeritaAcaraData', $variant, [
            'tahun' => $year,
            'bulan' => mb_strtolower($bulan),
        ]);

        if (! $raw || ! isset($raw['data'])) {
            return ['empty' => true, 'message' => "Belum ada data Berita Acara Pemeriksaan Kas bulan {$bulan} tahun {$year}.", 'data' => []];
        }

        $d = $raw['data'];

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'mode' => 'ba_penutupan',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'total_penerimaan' => 0.0,
                    'total_pengeluaran' => 0.0,
                    'saldo_buku' => round((float) ($d['saldoBuku'] ?? 0), 2),
                    'saldo_kas_tunai' => round((float) ($d['totalUangKertasLogam'] ?? 0), 2),
                    'saldo_bank' => round((float) ($d['saldoBank'] ?? 0), 2),
                    'total_kas' => round((float) ($d['totalKas'] ?? 0), 2),
                    'total_uang_kertas' => round((float) ($d['totalUangKertas'] ?? 0), 2),
                    'total_uang_logam' => round((float) ($d['totalUangLogam'] ?? 0), 2),
                    'perbedaan' => round((float) ($d['perbedaan'] ?? 0), 2),
                    'penjelasan' => (string) ($d['penjelasanPerbedaan'] ?? ''),
                ],
                'uang_kertas' => $d['uangKertas'] ?? [],
                'uang_logam' => $d['uangLogam'] ?? [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildLpkb(int $year, string $requestedVariant, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $bulan = $this->resolveDefaultMonth($year, $variant, $requestedBulan);
        $peng = $this->findPenganggaran($variant, $year);
        if (! $peng) {
            return ['empty' => true, 'message' => 'Belum ada data penganggaran untuk '.VariantConfig::title($variant)." tahun {$year}.", 'data' => []];
        }

        $raw = $this->invokeVariantController(LaporanPenutupanKasController::class, 'getData', $variant, [
            'tahun' => $year,
            'bulan' => $bulan,
        ]);

        if ($raw && isset($raw['data'])) {
            $d = $raw['data'];
            $penerimaan = (float) ($d['total_penerimaan'] ?? ($d['penerimaan'] ?? 0));
            $pengeluaran = (float) ($d['total_pengeluaran'] ?? ($d['pengeluaran'] ?? 0));
            $saldoBuku = (float) ($d['saldo_buku'] ?? ($penerimaan - $pengeluaran));
            $saldoTunai = (float) ($d['saldo_tunai'] ?? ($d['saldo_kas_tunai'] ?? 0));
            $saldoBank = (float) ($d['saldo_bank'] ?? 0);

            return [
                'empty' => false,
                'message' => null,
                'data' => [
                    'mode' => 'lpkb',
                    'resolved_variant' => $variant,
                    'resolved_variant_title' => VariantConfig::title($variant),
                    'bulan' => $bulan,
                    'summary' => [
                        'total_penerimaan' => round($penerimaan, 2),
                        'total_pengeluaran' => round($pengeluaran, 2),
                        'saldo_buku' => round($saldoBuku, 2),
                        'saldo_kas_tunai' => round($saldoTunai, 2),
                        'saldo_bank' => round($saldoBank, 2),
                        'total_kas' => round($saldoTunai + $saldoBank, 2),
                        'perbedaan' => round(($saldoTunai + $saldoBank) - $saldoBuku, 2),
                        'penjelasan' => null,
                    ],
                    'uang_kertas' => [],
                    'uang_logam' => [],
                ],
            ];
        }

        // Fallback aman berbasis kolom inti s.d. akhir bulan terpilih
        $mIdx = $this->monthIndex($bulan) ?? 1;
        $penerimaan = $this->fetchPenerimaanRows($variant, $peng->id);
        $totalIn = $penerimaan['saldo_awal'];
        for ($m = 1; $m <= $mIdx; $m++) {
            $totalIn += $penerimaan['by_month'][$m];
        }

        $bkuRows = $this->fetchBkuExpenseRows($variant, $peng->id)->filter(fn ($r) => $r['month'] <= $mIdx);
        $totalOut = (float) $bkuRows->sum('nominal');
        $saldoBuku = $totalIn - $totalOut;

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'mode' => 'lpkb',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'bulan' => $bulan,
                'summary' => [
                    'total_penerimaan' => round($totalIn, 2),
                    'total_pengeluaran' => round($totalOut, 2),
                    'saldo_buku' => round($saldoBuku, 2),
                    'saldo_kas_tunai' => 0.0,
                    'saldo_bank' => round($saldoBuku, 2),
                    'total_kas' => round($saldoBuku, 2),
                    'perbedaan' => 0.0,
                    'penjelasan' => 'Ringkasan indikatif (kolom lanjutan pajak daerah belum tersedia di DB).',
                ],
                'uang_kertas' => [],
                'uang_logam' => [],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRekapRealisasi(int $year, string $requestedVariant, string $periodeType, string $tahap, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $periode = $periodeType === 'tahap'
            ? ($tahap === '2' ? 'Tahap 2' : 'Tahap 1')
            : ($periodeType === 'bulanan' ? $this->resolveDefaultMonth($year, $variant, $requestedBulan) : 'Tahunan');

        $raw = $this->invokeVariantController(RekapitulasiRealisasiController::class, 'getRealisasiData', $variant, [
            'tahun' => $year,
            'periode' => $periode,
            'jenis_laporan' => $periodeType,
        ]);

        if (! $raw) {
            return ['empty' => true, 'message' => "Belum ada data Rekapitulasi Realisasi {$periode} tahun {$year}.", 'data' => []];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'mode' => 'matrix',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'periode' => $periode,
                'periode_type' => $periodeType,
                'ringkasan_keuangan' => $raw['ringkasan_keuangan'] ?? [],
                'komponen_bos' => $raw['komponen_bos'] ?? [],
                'rows' => array_values($raw['realisasi_data'] ?? []),
                'total_realisasi' => round((float) ($raw['total_realisasi'] ?? 0), 2),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRekapRealisasiRekening(int $year, string $requestedVariant, string $tahap): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $fase = $tahap === '1' ? 'Tahap 1' : ($tahap === '2' ? 'Tahap 2' : 'Tahunan');

        $raw = $this->invokeVariantController(RekapitulasiRealisasiController::class, 'getRekapRealisasiPerRekeningData', $variant, [
            'tahun' => $year,
            'fase' => $fase,
        ]);

        if (! $raw || ! isset($raw['data']['realisasi'])) {
            return ['empty' => true, 'message' => "Belum ada data Rekap Realisasi per Rekening (LK-2) {$fase} tahun {$year}.", 'data' => []];
        }

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'mode' => 'lk2',
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'fase' => $fase,
                'realisasi' => $raw['data']['realisasi'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBhpOrBhm(string $type, int $year, string $requestedVariant, string $periodeType, string $tahap, string $requestedBulan): array
    {
        $variant = $this->resolveSingleVariant($year, $requestedVariant);
        $periode = $periodeType === 'tahap'
            ? ($tahap === '2' ? 'Tahap 2' : 'Tahap 1')
            : ($periodeType === 'bulanan' ? $this->resolveDefaultMonth($year, $variant, $requestedBulan) : 'Tahunan');

        $controller = $type === 'bhm' ? BhmController::class : BhpController::class;
        $raw = $this->invokeVariantController($controller, 'getData', $variant, [
            'tahun' => $year,
            'periode' => $periode,
            'jenis_laporan' => $periodeType,
        ]);

        if (! $raw) {
            return ['empty' => true, 'message' => 'Belum ada data '.strtoupper($type)." {$periode} tahun {$year}.", 'data' => []];
        }

        $items = collect($raw['data'] ?? [])->map(fn ($it) => [
            'tanggal' => $this->formatShortDate($it['tanggal'] ?? null),
            'kode_kegiatan' => (string) ($it['kode_kegiatan'] ?? '-'),
            'kode_rekening' => (string) ($it['kode_rekening'] ?? '-'),
            'no_bukti' => (string) ($it['no_bukti'] ?? '-'),
            'uraian' => (string) ($it['uraian'] ?? '-'),
            'volume' => round((float) ($it['volume'] ?? 0), 2),
            'satuan' => (string) ($it['satuan'] ?? '-'),
            'harga_satuan' => round((float) ($it['harga_satuan'] ?? 0), 2),
            'jumlah' => round((float) ($it['jumlah'] ?? 0), 2),
        ])->values()->all();

        return [
            'empty' => empty($items),
            'message' => empty($items) ? 'Belum ada transaksi '.strtoupper($type)." pada periode {$periode} tahun {$year}." : null,
            'data' => [
                'type' => $type,
                'resolved_variant' => $variant,
                'resolved_variant_title' => VariantConfig::title($variant),
                'periode' => $periode,
                'periode_type' => $periodeType,
                'summary' => [
                    'item_count' => count($items),
                    'total_volume' => round((float) collect($items)->sum('volume'), 2),
                    'total_jumlah' => round((float) collect($items)->sum('jumlah'), 2),
                ],
                'items' => $items,
            ],
        ];
    }

    // ─── 5 Laporan Resmi & STS ─────────────────────────────────────

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildLaporanSp2b(int $year, array $variants): array
    {
        $rows = [];
        $totalPendapatan = 0.0;
        $totalBelanja = 0.0;
        $totalPegawai = 0.0;
        $totalBarjas = 0.0;
        $totalModal = 0.0;
        $saldoAkhirTerakhir = 0.0;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            $cls = VariantConfig::getModelClass('sp2b', $variant);
            if (! $peng || $cls === null || ! $this->hasModelTable($cls)) {
                continue;
            }
            $fk = VariantConfig::penganggaranFk($variant);
            foreach ($cls::query()->where($fk, $peng->id)->orderBy('tanggal_sp2b')->orderBy('id')->get() as $item) {
                $pend = (float) ($item->pendapatan ?? 0);
                $bel = (float) ($item->belanja ?? 0);
                $peg = (float) ($item->belanja_pegawai ?? 0);
                $bj = (float) ($item->belanja_barang_jasa ?? 0);
                $mod = (float) ($item->belanja_modal ?? 0);
                $sa = (float) ($item->saldo_akhir ?? 0);
                $totalPendapatan += $pend;
                $totalBelanja += $bel;
                $totalPegawai += $peg;
                $totalBarjas += $bj;
                $totalModal += $mod;
                $saldoAkhirTerakhir = $sa;

                $rows[] = [
                    'nomor_sp2b' => (string) ($item->nomor_sp2b ?? '-'),
                    'tanggal_sp2b' => $item->tanggal_sp2b ? $this->formatShortDate($item->tanggal_sp2b) : '-',
                    'periode_label' => ($item->jenis_periode ?? '') === 'bulan' ? 'Bulan '.ucfirst((string) ($item->bulan ?? '-')) : 'Tahap '.($item->tahap ?? '-'),
                    'variant_label' => VariantConfig::title($variant),
                    'saldo_awal' => round((float) ($item->saldo_awal ?? 0), 2),
                    'pendapatan' => round($pend, 2),
                    'belanja' => round($bel, 2),
                    'belanja_pegawai' => round($peg, 2),
                    'belanja_barang_jasa' => round($bj, 2),
                    'belanja_modal' => round($mod, 2),
                    'saldo_akhir' => round($sa, 2),
                ];
            }
        }

        return [
            'empty' => empty($rows),
            'message' => empty($rows) ? "Belum ada dokumen SP2B yang tersimpan untuk tahun {$year}." : null,
            'data' => [
                'summary' => [
                    'count' => count($rows),
                    'total_pendapatan' => round($totalPendapatan, 2),
                    'total_belanja' => round($totalBelanja, 2),
                    'belanja_pegawai' => round($totalPegawai, 2),
                    'belanja_barang_jasa' => round($totalBarjas, 2),
                    'belanja_modal' => round($totalModal, 2),
                    'saldo_akhir_terakhir' => round($saldoAkhirTerakhir, 2),
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildLaporanSptj(int $year, array $variants): array
    {
        $rows = [];
        $totalPenerimaan = 0.0;
        $totalBelanja = 0.0;
        $sisaTunai = 0.0;
        $sisaBank = 0.0;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            $cls = VariantConfig::getModelClass('sptj', $variant);
            if (! $peng || $cls === null || ! $this->hasModelTable($cls)) {
                continue;
            }
            $fk = VariantConfig::penganggaranFk($variant);
            foreach ($cls::query()->where($fk, $peng->id)->orderBy('tanggal_sptj')->orderBy('id')->get() as $item) {
                $t1 = (float) ($item->tahap_satu ?? 0);
                $t2 = (float) ($item->tahap_dua ?? 0);
                $peg = (float) ($item->jenis_belanja_pegawai ?? 0);
                $bj = (float) ($item->jenis_belanja_barang_jasa ?? 0);
                $mod = (float) ($item->jenis_belanja_modal ?? 0);
                $st = (float) ($item->sisa_kas_tunai ?? 0);
                $sb = (float) ($item->sisa_dana_di_bank ?? 0);

                $totalPenerimaan += ($t1 + $t2);
                $totalBelanja += ($peg + $bj + $mod);
                $sisaTunai = $st;
                $sisaBank = $sb;

                $rows[] = [
                    'nomor_sptj' => (string) ($item->nomor_sptj ?? '-'),
                    'tanggal_sptj' => $item->tanggal_sptj ? $this->formatShortDate($item->tanggal_sptj) : '-',
                    'tahap' => (string) ($item->tahap ?? '-'),
                    'variant_label' => VariantConfig::title($variant),
                    'tahap_satu' => round($t1, 2),
                    'tahap_dua' => round($t2, 2),
                    'jenis_belanja_pegawai' => round($peg, 2),
                    'jenis_belanja_barang_jasa' => round($bj, 2),
                    'jenis_belanja_modal' => round($mod, 2),
                    'sisa_kas_tunai' => round($st, 2),
                    'sisa_dana_di_bank' => round($sb, 2),
                ];
            }
        }

        return [
            'empty' => empty($rows),
            'message' => empty($rows) ? "Belum ada dokumen SPTJ yang tersimpan untuk tahun {$year}." : null,
            'data' => [
                'summary' => [
                    'count' => count($rows),
                    'total_penerimaan' => round($totalPenerimaan, 2),
                    'total_belanja' => round($totalBelanja, 2),
                    'sisa_tunai' => round($sisaTunai, 2),
                    'sisa_bank' => round($sisaBank, 2),
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildLaporanSpmth(int $year, array $variants): array
    {
        $rows = [];
        $totalLalu = 0.0;
        $totalIni = 0.0;
        $sisaTerakhir = 0.0;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            $cls = VariantConfig::getModelClass('spmth', $variant);
            if (! $peng || $cls === null || ! $this->hasModelTable($cls)) {
                continue;
            }
            $fk = VariantConfig::penganggaranFk($variant);
            foreach ($cls::query()->where($fk, $peng->id)->orderBy('tahap')->orderBy('id')->get() as $item) {
                $lalu = (float) ($item->realisasi_lalu ?? 0);
                $ini = (float) ($item->realisasi_ini ?? 0);
                $sisa = (float) ($item->sisa ?? 0);
                $totalLalu += $lalu;
                $totalIni += $ini;
                $sisaTerakhir = $sisa;

                $rows[] = [
                    'nomor_surat' => (string) ($item->nomor_surat ?? '-'),
                    'tanggal_spmth' => $item->tanggal_spmth ? $this->formatShortDate($item->tanggal_spmth) : '-',
                    'tahap' => (string) ($item->tahap ?? '-'),
                    'variant_label' => VariantConfig::title($variant),
                    'realisasi_lalu' => round($lalu, 2),
                    'realisasi_ini' => round($ini, 2),
                    'sisa' => round($sisa, 2),
                ];
            }
        }

        return [
            'empty' => empty($rows),
            'message' => empty($rows) ? "Belum ada dokumen SPMTH yang tersimpan untuk tahun {$year}." : null,
            'data' => [
                'summary' => [
                    'count' => count($rows),
                    'total_realisasi_lalu' => round($totalLalu, 2),
                    'total_realisasi_ini' => round($totalIni, 2),
                    'sisa_terakhir' => round($sisaTerakhir, 2),
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildLaporanLph(int $year, array $variants): array
    {
        $rows = [];
        $pendReal = 0.0;
        $opsReal = 0.0;
        $modReal = 0.0;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            $cls = VariantConfig::getModelClass('lph', $variant);
            if (! $peng || $cls === null || ! $this->hasModelTable($cls)) {
                continue;
            }
            $fk = VariantConfig::penganggaranFk($variant);
            foreach ($cls::query()->where($fk, $peng->id)->orderBy('semester')->orderBy('id')->get() as $item) {
                $pr = (float) ($item->penerimaan_realisasi ?? 0);
                $or = (float) ($item->belanja_operasi_realisasi ?? 0);
                $mpr = (float) ($item->belanja_modal_peralatan_realisasi ?? 0);
                $mar = (float) ($item->belanja_modal_aset_realisasi ?? 0);

                $pendReal += $pr;
                $opsReal += $or;
                $modReal += ($mpr + $mar);

                $rows[] = [
                    'nomor_lph' => (string) ($item->nomor_lph ?? '-'),
                    'tanggal_lph' => $item->tanggal_lph ? $this->formatShortDate($item->tanggal_lph) : '-',
                    'semester' => (string) ($item->semester ?? '-'),
                    'variant_label' => VariantConfig::title($variant),
                    'penerimaan_anggaran' => round((float) ($item->penerimaan_anggaran ?? 0), 2),
                    'penerimaan_realisasi' => round($pr, 2),
                    'belanja_operasi_anggaran' => round((float) ($item->belanja_operasi_anggaran ?? 0), 2),
                    'belanja_operasi_realisasi' => round($or, 2),
                    'belanja_modal_peralatan_realisasi' => round($mpr, 2),
                    'belanja_modal_aset_realisasi' => round($mar, 2),
                ];
            }
        }

        return [
            'empty' => empty($rows),
            'message' => empty($rows) ? "Belum ada dokumen LPH (Laporan Penggunaan Hibah) untuk tahun {$year}." : null,
            'data' => [
                'summary' => [
                    'count' => count($rows),
                    'penerimaan_realisasi' => round($pendReal, 2),
                    'belanja_operasi_realisasi' => round($opsReal, 2),
                    'belanja_modal_realisasi' => round($modReal, 2),
                ],
                'rows' => $rows,
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildStatusSts(int $year, array $variants): array
    {
        $rows = [];
        $totalSts = 0.0;
        $totalBayar = 0.0;
        $paidCount = 0;
        $bkpCount = 0;

        foreach ($variants as $variant) {
            $peng = $this->findPenganggaran($variant, $year);
            $cls = VariantConfig::getModelClass('sts', $variant);
            if (! $peng || $cls === null || ! $this->hasModelTable($cls)) {
                continue;
            }
            $fk = VariantConfig::penganggaranFk($variant);
            foreach ($cls::query()->where($fk, $peng->id)->orderByDesc('id')->get() as $item) {
                $jmlSts = (float) ($item->jumlah_sts ?? 0);
                $jmlBayar = (float) ($item->jumlah_bayar ?? 0);
                $isBkp = (bool) ($item->is_bkp ?? false);
                $isPaid = $jmlBayar >= $jmlSts && $jmlSts > 0;

                $totalSts += $jmlSts;
                $totalBayar += $jmlBayar;
                if ($isPaid) {
                    $paidCount++;
                }
                if ($isBkp) {
                    $bkpCount++;
                }

                $rows[] = [
                    'nomor_sts' => (string) ($item->nomor_sts ?? '-'),
                    'variant_label' => VariantConfig::title($variant),
                    'jumlah_sts' => round($jmlSts, 2),
                    'jumlah_bayar' => round($jmlBayar, 2),
                    'tanggal_bayar' => $item->tanggal_bayar ? $this->formatShortDate($item->tanggal_bayar) : '-',
                    'is_bkp' => $isBkp,
                    'status' => $isPaid ? 'lunas' : ($jmlBayar > 0 ? 'sebagian' : 'belum'),
                ];
            }
        }

        return [
            'empty' => empty($rows),
            'message' => empty($rows) ? "Belum ada catatan STS / Giro untuk tahun {$year}." : null,
            'data' => [
                'summary' => [
                    'count' => count($rows),
                    'total_sts' => round($totalSts, 2),
                    'total_bayar' => round($totalBayar, 2),
                    'sisa_belum_bayar' => round(max(0.0, $totalSts - $totalBayar), 2),
                    'sudah_bayar_count' => $paidCount,
                    'masuk_bkp_count' => $bkpCount,
                ],
                'rows' => $rows,
            ],
        ];
    }

    // ─── Kelengkapan SPJ & Data PTK ────────────────────────────────

    /**
     * @param  array<int, string>  $variants
     * @return array<string, mixed>
     */
    private function buildKelengkapanSpj(int $year, array $variants): array
    {
        $defs = [
            ['key' => 'kwitansi', 'label' => 'Kwitansi', 'desc' => 'Bukti pembayaran resmi belanja'],
            ['key' => 'tanda_terima', 'label' => 'Tanda Terima', 'desc' => 'Daftar terima honor & barang'],
            ['key' => 'bast', 'label' => 'BAST', 'desc' => 'Berita Acara Serah Terima'],
            ['key' => 'surat_pesanan', 'label' => 'Surat Pesanan', 'desc' => 'Pesanan barang/jasa ke rekanan'],
            ['key' => 'shp', 'label' => 'SHP', 'desc' => 'Surat Hasil Pemeriksaan'],
            ['key' => 'bap', 'label' => 'BAP', 'desc' => 'Berita Acara Pemeriksaan'],
            ['key' => 'spk', 'label' => 'SPK', 'desc' => 'Surat Perintah Kerja'],
            ['key' => 'dokumen', 'label' => 'Arsip Dokumen', 'desc' => 'Lampiran dokumen pendukung BKU'],
        ];

        $categories = [];
        $totalDocs = 0;
        $jenisAktif = 0;
        $totalBkuBelanja = 0;

        foreach ($variants as $v) {
            $peng = $this->findPenganggaran($v, $year);
            if ($peng) {
                $totalBkuBelanja += $this->fetchBkuExpenseRows($v, $peng->id)->count();
            }
        }

        foreach ($defs as $def) {
            $count = 0;
            foreach ($variants as $v) {
                $peng = $this->findPenganggaran($v, $year);
                $cls = null;
                try {
                    $cls = VariantConfig::getModelClass($def['key'], $v);
                } catch (Throwable) {
                    continue;
                }
                if (! $peng || $cls === null || ! $this->hasModelTable($cls)) {
                    continue;
                }
                $table = (new $cls)->getTable();
                $fk = VariantConfig::penganggaranFk($v);
                try {
                    if (Schema::hasColumn($table, $fk)) {
                        $count += (int) $cls::query()->where($fk, $peng->id)->count();
                    } else {
                        $count += (int) $cls::query()->whereYear('created_at', $year)->count();
                    }
                } catch (Throwable) {
                    // Lewati jika tabel tidak memiliki kolom tersebut
                }
            }
            if ($count > 0) {
                $jenisAktif++;
            }
            $totalDocs += $count;
            $categories[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'count' => $count,
                'keterangan' => $def['desc'],
            ];
        }

        // Dokumen global lintas varian
        $globals = [
            ['key' => 'sppd', 'class' => Sppd::class, 'label' => 'SPPD', 'desc' => 'Surat Perintah Perjalanan Dinas'],
            ['key' => 'perjis', 'class' => KwitansiPerjis::class, 'label' => 'Kwitansi Perjis', 'desc' => 'Bukti biaya perjalanan dinas'],
            ['key' => 'rekening_koran', 'class' => RekeningKoran::class, 'label' => 'Rekening Koran', 'desc' => 'Arsip mutasi rekening bank'],
            ['key' => 'sk_dokumen', 'class' => SkDokumen::class, 'label' => 'SK & Surat', 'desc' => 'Surat Keputusan & korespondensi'],
        ];

        foreach ($globals as $g) {
            $count = 0;
            if ($this->hasModelTable($g['class'])) {
                try {
                    $table = (new $g['class'])->getTable();
                    if (Schema::hasColumn($table, 'tahun')) {
                        $count = (int) $g['class']::query()->where('tahun', $year)->count();
                    } elseif (Schema::hasColumn($table, 'tahun_anggaran')) {
                        $count = (int) $g['class']::query()->where('tahun_anggaran', $year)->count();
                    } else {
                        $count = (int) $g['class']::query()->count();
                    }
                } catch (Throwable) {
                    $count = 0;
                }
            }
            if ($count > 0) {
                $jenisAktif++;
            }
            $totalDocs += $count;
            $categories[] = [
                'key' => $g['key'],
                'label' => $g['label'],
                'count' => $count,
                'keterangan' => $g['desc'],
            ];
        }

        return [
            'empty' => $totalDocs === 0 && $totalBkuBelanja === 0,
            'message' => ($totalDocs === 0 && $totalBkuBelanja === 0) ? "Belum ada dokumen SPJ tercatat untuk tahun {$year}." : null,
            'data' => [
                'summary' => [
                    'total_dokumen' => $totalDocs,
                    'jenis_aktif' => $jenisAktif,
                    'total_jenis' => count($categories),
                    'total_bku_belanja' => $totalBkuBelanja,
                ],
                'categories' => $categories,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRingkasanPtk(int $year): array
    {
        if (! $this->hasModelTable(RefPtk::class)) {
            return ['empty' => true, 'message' => 'Data PTK belum tersedia.', 'data' => []];
        }

        $usedYear = $year;
        $rows = RefPtk::query()->where('tahun', $year)->where('is_active', true)->orderBy('jenis_ptk_arkas')->orderBy('nama')->get();
        if ($rows->isEmpty()) {
            $latestYear = (int) (RefPtk::query()->where('is_active', true)->max('tahun') ?? 0);
            if ($latestYear > 0) {
                $usedYear = $latestYear;
                $rows = RefPtk::query()->where('tahun', $latestYear)->where('is_active', true)->orderBy('jenis_ptk_arkas')->orderBy('nama')->get();
            }
        }

        if ($rows->isEmpty()) {
            return ['empty' => true, 'message' => 'Belum ada data PTK (Guru & Tendik) aktif yang tersimpan.', 'data' => []];
        }

        $guru = $rows->where('jenis_ptk_arkas', RefPtk::JENIS_GURU)->count();
        $tendik = $rows->where('jenis_ptk_arkas', RefPtk::JENIS_TENDIK)->count();
        $asn = $rows->where('jenis_ptk_arkas', RefPtk::JENIS_ASN)->count();
        $bersertifikasi = $rows->where('pernah_sertifikasi', true)->count();

        return [
            'empty' => false,
            'message' => null,
            'data' => [
                'tahun_used' => $usedYear,
                'summary' => [
                    'total' => $rows->count(),
                    'guru' => $guru,
                    'tendik' => $tendik,
                    'asn' => $asn,
                    'bersertifikasi' => $bersertifikasi,
                ],
                'rows' => $rows->take(100)->map(fn ($p) => [
                    'nama' => (string) $p->nama,
                    'nuptk' => (string) ($p->nuptk ?: '-'),
                    'jenis_label' => (string) $p->jenis_label,
                    'jenis_kelamin' => (string) ($p->jenis_kelamin ?: '-'),
                    'masa_kerja' => trim(((int) ($p->masa_kerja_tahun ?? 0)).' thn '.((int) ($p->masa_kerja_bulan ?? 0)).' bln'),
                    'pernah_sertifikasi' => (bool) $p->pernah_sertifikasi,
                    'sumber' => (string) ($p->sumber ?: 'manual'),
                ])->values()->all(),
            ],
        ];
    }

    /**
     * @param  array<int, string>  $variants
     */
    private function emptyRkasMessage(int $year, array $variants, string $rkasMode): string
    {
        $modeLabel = $rkasMode === 'perubahan' ? 'RKAS Perubahan' : 'RKAS Awal';
        $variantLabel = count($variants) > 1 ? 'gabungan 5 varian' : VariantConfig::title($variants[0] ?? VariantConfig::REGULER);

        return "Belum ada data {$modeLabel} untuk {$variantLabel} tahun {$year}.";
    }

    private function hasModelTable(string $modelClass): bool
    {
        try {
            $table = (new $modelClass)->getTable();
            if (! array_key_exists($table, $this->tableExistsCache)) {
                $this->tableExistsCache[$table] = Schema::hasTable($table);
            }

            return $this->tableExistsCache[$table];
        } catch (Throwable) {
            return false;
        }
    }
}
