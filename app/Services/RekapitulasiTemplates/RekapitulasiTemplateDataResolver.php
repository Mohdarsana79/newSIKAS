<?php

namespace App\Services\RekapitulasiTemplates;

use App\Config\VariantConfig;
use App\Exceptions\KwitansiTemplateException;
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
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;

class RekapitulasiTemplateDataResolver
{
    /** @var array<int, string> */
    public const ALL_MONTHS = [
        'januari', 'februari', 'maret', 'april', 'mei', 'juni',
        'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
    ];

    /**
     * Pecah parameter bulan (termasuk 'Tahap 1', 'Tahap 2', 'Tahunan') menjadi daftar bulan tunggal
     * untuk 7 dokumen buku bulanan.
     *
     * @return array<int, string>
     */
    public function expandMonthsForMonthlyDoc(string $type, string $bulanInput): array
    {
        if (! $this->isMonthlyBookType($type)) {
            return [$bulanInput !== '' ? $bulanInput : 'januari'];
        }

        $normalized = strtolower(trim($bulanInput));

        return match ($normalized) {
            'tahap 1', 'tahap_1' => ['januari', 'februari', 'maret', 'april', 'mei', 'juni'],
            'tahap 2', 'tahap_2' => ['juli', 'agustus', 'september', 'oktober', 'november', 'desember'],
            'tahunan' => self::ALL_MONTHS,
            default => [$normalized !== '' ? $normalized : 'januari'],
        };
    }

    public function isMonthlyBookType(string $type): bool
    {
        return in_array($type, [
            SpjTemplate::TYPE_BKP_BANK,
            SpjTemplate::TYPE_BKP_PEMBANTU,
            SpjTemplate::TYPE_BKP_UMUM,
            SpjTemplate::TYPE_BKP_PAJAK,
            SpjTemplate::TYPE_ROB,
            SpjTemplate::TYPE_REG,
            SpjTemplate::TYPE_BA,
            SpjTemplate::TYPE_LPKB,
        ], true);
    }

    /**
     * Ambil data resmi dari controller terkait sebagai Single Source of Truth
     * (menghormati varian aktif, Mode SIKAS/ARKAS, dan Setting Pajak).
     *
     * @param  array<string, mixed>  $params
     * @return array{raw: array<string, mixed>, penganggaran: ?object, sekolah: ?object, meta: array<string, mixed>}
     *
     * @throws KwitansiTemplateException
     */
    public function resolve(string $type, string $variant, array $params): array
    {
        $resolvedVariant = VariantConfig::isValid($variant) ? $variant : VariantConfig::REGULER;
        $previousVariant = app()->bound('variant') ? app('variant') : null;
        app()->instance('variant', $resolvedVariant);

        try {
            $penganggaranClass = VariantConfig::getModelClass('penganggaran', $resolvedVariant);
            $tahun = isset($params['tahun']) && $params['tahun'] !== ''
                ? (int) $params['tahun']
                : (int) ($penganggaranClass::query()->orderByDesc('tahun_anggaran')->value('tahun_anggaran') ?? date('Y'));

            $penganggaran = $penganggaranClass::query()
                ->with('sekolah')
                ->where('tahun_anggaran', $tahun)
                ->first();

            if (! $penganggaran) {
                throw new KwitansiTemplateException("Data penganggaran tahun {$tahun} tidak ditemukan.");
            }

            $sekolah = $penganggaran->sekolah ?? SekolahProfile::query()->first();
            $bkuMode = strtolower((string) ($params['bku_mode'] ?? 'sikas')) === 'arkas' ? 'arkas' : 'sikas';
            $bulan = (string) ($params['bulan'] ?? 'januari');
            $periode = (string) ($params['periode'] ?? $bulan);
            $jenisLaporan = strtolower((string) ($params['jenis_laporan'] ?? 'bulanan'));
            $fase = (string) ($params['fase'] ?? 'Tahunan');

            $subRequest = Request::create('/rekapitulasi/internal-resolve', 'GET', [
                'tahun' => $tahun,
                'bulan' => $bulan,
                'periode' => $periode,
                'jenis_laporan' => $jenisLaporan,
                'fase' => $fase,
                'bku_mode' => $bkuMode,
            ]);

            $response = match ($type) {
                SpjTemplate::TYPE_BKP_BANK => $this->invokeController(
                    app()->make(BukuBankController::class),
                    $subRequest,
                    static fn (BukuBankController $c, Request $r) => $c->getBkpBankData($r)
                ),
                SpjTemplate::TYPE_BKP_PEMBANTU => $this->invokeController(
                    app()->make(BukuKasPembantuTunaiController::class),
                    $subRequest,
                    static fn (BukuKasPembantuTunaiController $c, Request $r) => $c->getBkpPembantuData($r)
                ),
                SpjTemplate::TYPE_BKP_UMUM => $this->invokeController(
                    app()->make(BukuKasUmumController::class),
                    $subRequest,
                    static fn (BukuKasUmumController $c, Request $r) => $c->getBkpUmumData($tahun, $bulan, $bkuMode === 'arkas')
                ),
                SpjTemplate::TYPE_BKP_PAJAK => $this->invokeController(
                    app()->make(BukuPajakController::class),
                    $subRequest,
                    static fn (BukuPajakController $c, Request $r) => $c->getBkpPajakData($r)
                ),
                SpjTemplate::TYPE_ROB => $this->invokeController(
                    app()->make(BukuRobController::class),
                    $subRequest,
                    static fn (BukuRobController $c, Request $r) => $c->getBkpRobData($r)
                ),
                SpjTemplate::TYPE_REG => $this->invokeController(
                    app()->make(RegistrasiPenutupanKasController::class),
                    $subRequest,
                    static fn (RegistrasiPenutupanKasController $c, Request $r) => $c->getBkpRegData($r)
                ),
                SpjTemplate::TYPE_BA => $this->invokeController(
                    app()->make(BeritaAcaraPenutupanController::class),
                    $subRequest,
                    static fn (BeritaAcaraPenutupanController $c, Request $r) => $c->getBeritaAcaraData($r)
                ),
                SpjTemplate::TYPE_LPKB => $this->invokeController(
                    app()->make(LaporanPenutupanKasController::class),
                    $subRequest,
                    static fn (LaporanPenutupanKasController $c, Request $r) => $c->getData($r)
                ),
                SpjTemplate::TYPE_REALISASI => $this->invokeController(
                    app()->make(RekapitulasiRealisasiController::class),
                    $subRequest,
                    static fn (RekapitulasiRealisasiController $c, Request $r) => $c->getRealisasiData($r)
                ),
                SpjTemplate::TYPE_REK_REALISASI => $this->invokeController(
                    app()->make(RekapitulasiRealisasiController::class),
                    $subRequest,
                    static fn (RekapitulasiRealisasiController $c, Request $r) => $c->getRekapRealisasiPerRekeningData($r)
                ),
                SpjTemplate::TYPE_BHP => $this->invokeController(
                    app()->make(BhpController::class),
                    $subRequest,
                    static fn (BhpController $c, Request $r) => $c->getData($r)
                ),
                SpjTemplate::TYPE_BHM => $this->invokeController(
                    app()->make(BhmController::class),
                    $subRequest,
                    static fn (BhmController $c, Request $r) => $c->getData($r)
                ),
                default => throw new KwitansiTemplateException('Jenis dokumen Rekapitulasi tidak dikenali.'),
            };

            $decoded = $response instanceof JsonResponse ? $response->getData(true) : [];
            if (! is_array($decoded) || ! ($decoded['success'] ?? false)) {
                $errMsg = is_array($decoded) && isset($decoded['message'])
                    ? (string) $decoded['message']
                    : 'Gagal memuat data '.SpjTemplate::labelForType($type).'.';
                throw new KwitansiTemplateException($errMsg);
            }

            return [
                'raw' => $decoded,
                'penganggaran' => $penganggaran,
                'sekolah' => $sekolah,
                'meta' => [
                    'variant' => $resolvedVariant,
                    'tahun' => $tahun,
                    'bulan' => $bulan,
                    'periode' => $periode,
                    'jenis_laporan' => $jenisLaporan,
                    'fase' => $fase,
                    'bku_mode' => $bkuMode,
                    'tanggal_cetak' => isset($params['tanggal_cetak']) ? trim((string) $params['tanggal_cetak']) : '',
                ],
            ];
        } finally {
            if ($previousVariant !== null) {
                app()->instance('variant', $previousVariant);
            }
        }
    }

    /**
     * Jalankan controller middleware (yang menginisialisasi properti model per varian)
     * sebelum memanggil method aksi data controller.
     *
     * @template TController of object
     *
     * @param  TController  $controller
     * @param  callable(TController, Request): mixed  $action
     */
    private function invokeController(object $controller, Request $request, callable $action): mixed
    {
        $middlewares = [];
        if (method_exists($controller, 'getMiddleware')) {
            foreach ($controller->getMiddleware() as $entry) {
                if (isset($entry['middleware']) && $entry['middleware'] instanceof \Closure) {
                    $middlewares[] = $entry['middleware'];
                }
            }
        }

        if ($middlewares === []) {
            return $action($controller, $request);
        }

        return app(Pipeline::class)
            ->send($request)
            ->through($middlewares)
            ->then(static fn (Request $req) => $action($controller, $req));
    }
}
