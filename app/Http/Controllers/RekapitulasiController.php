<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Services\RekapPajakSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RekapitulasiController extends Controller
{
    public function index(Request $request)
    {
        $var = $this->variant ?? (request()->route() ? (request()->route()->parameter('variant') ?? request()->get('_variant', 'reguler')) : 'reguler');
        if (app()->bound('variant')) {
            $var = app('variant');
        }

        $tahun = $request->input('tahun');
        if (! $tahun) {
            $penganggaranClass = VariantConfig::getModelClass('penganggaran', $var);
            $latestTahun = $penganggaranClass::query()
                ->orderByDesc('tahun_anggaran')
                ->value('tahun_anggaran');
            $tahun = (string) ($latestTahun ?: date('Y'));
        }

        $bulan = $request->input('bulan');
        if (! $bulan) {
            $bulanList = [
                'januari', 'februari', 'maret', 'april', 'mei', 'juni',
                'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
            ];
            $bulan = $bulanList[((int) date('n')) - 1] ?? 'januari';
        }

        return $this->renderVariant('Penatausahaan/Rekapitulasi', [
            'tahun' => (string) $tahun,
            'bulan' => strtolower((string) $bulan),
            'pajakSettings' => app(RekapPajakSettingService::class)->get(),
        ]);
    }

    public function getPajakSettings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => app(RekapPajakSettingService::class)->get(),
        ]);
    }

    public function savePajakSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nonaktifkan_pajak_bkp_tunai' => 'required|boolean',
            'nonaktifkan_pajak_bkp_bank' => 'required|boolean',
            'sesuaikan_setor_pajak_tanggal_belanja' => 'required|boolean',
        ]);

        $saved = app(RekapPajakSettingService::class)->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan pajak berhasil disimpan.',
            'data' => $saved,
        ]);
    }

    protected function renderVariant($component, $props = [])
    {
        $var = $this->variant ?? (request()->route() ? (request()->route()->parameter('variant') ?? request()->get('_variant', 'reguler')) : 'reguler');
        if (app()->bound('variant')) {
            $var = app('variant');
        }

        return Inertia::render(VariantConfig::pagePrefix($var).$component, array_merge($props, [
            'variant' => $var,
            'routePrefix' => VariantConfig::routePrefix($var),
        ]));
    }
}
