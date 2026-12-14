<?php

namespace App\Http\Controllers;

use App\Config\VariantConfig;
use App\Models\PenerbitanCek;
use App\Services\RekapPajakSettingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class RekapitulasiController extends Controller
{
    public function index(Request $request)
    {
        $var = $this->resolveVariant();

        $tahun = $request->input('tahun');
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $var);
        if (! $tahun) {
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

        $activePenganggaran = $penganggaranClass::query()
            ->where('tahun_anggaran', $tahun)
            ->first();

        $penerbitanCekSummary = [
            'is_enabled' => (bool) ($activePenganggaran?->is_penerbitan_cek ?? false),
            'count' => $activePenganggaran
                ? PenerbitanCek::forPenganggaran($var, (int) $activePenganggaran->id)->count()
                : 0,
        ];

        return $this->renderVariant('Penatausahaan/Rekapitulasi', [
            'tahun' => (string) $tahun,
            'bulan' => strtolower((string) $bulan),
            'pajakSettings' => app(RekapPajakSettingService::class)->get(),
            'penerbitanCekSummary' => $penerbitanCekSummary,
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

    public function getPenerbitanCek(int|string $tahun): JsonResponse
    {
        $var = $this->resolveVariant();
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $var);
        $penganggaran = $penganggaranClass::query()
            ->where('tahun_anggaran', $tahun)
            ->first();

        $items = $penganggaran
            ? PenerbitanCek::forPenganggaran($var, (int) $penganggaran->id)
                ->orderBy('tanggal', 'asc')
                ->orderBy('id', 'asc')
                ->get()
                ->map(fn (PenerbitanCek $item): array => $this->formatPenerbitanCekItem($item))
                ->values()
                ->all()
            : [];

        return response()->json([
            'success' => true,
            'data' => [
                'is_penerbitan_cek' => (bool) ($penganggaran?->is_penerbitan_cek ?? false),
                'count' => count($items),
                'items' => $items,
            ],
        ]);
    }

    public function savePenerbitanCek(Request $request, int|string $tahun): JsonResponse
    {
        $var = $this->resolveVariant();
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $var);
        $penganggaran = $penganggaranClass::query()
            ->where('tahun_anggaran', $tahun)
            ->first();

        if (! $penganggaran) {
            return response()->json([
                'success' => false,
                'message' => 'Data penganggaran untuk tahun tersebut tidak ditemukan.',
            ], 404);
        }

        $baseValidated = $request->validate([
            'is_penerbitan_cek' => 'required|boolean',
        ]);

        $isEnabled = (bool) $baseValidated['is_penerbitan_cek'];

        if (! $isEnabled) {
            DB::transaction(function () use ($penganggaran): void {
                $penganggaran->is_penerbitan_cek = false;
                $penganggaran->save();
            });

            $existingItems = PenerbitanCek::forPenganggaran($var, (int) $penganggaran->id)
                ->orderBy('tanggal', 'asc')
                ->orderBy('id', 'asc')
                ->get()
                ->map(fn (PenerbitanCek $item): array => $this->formatPenerbitanCekItem($item))
                ->values()
                ->all();

            return response()->json([
                'success' => true,
                'message' => 'Pencatatan penerbitan cek dinonaktifkan.',
                'data' => [
                    'is_penerbitan_cek' => false,
                    'count' => count($existingItems),
                    'items' => $existingItems,
                ],
            ]);
        }

        $validator = Validator::make($request->all(), [
            'is_penerbitan_cek' => 'required|boolean',
            'items' => 'required|array|min:1',
            'items.*.tanggal' => 'required|date',
            'items.*.keterangan' => 'required|string|max:255',
            'items.*.mutasi_debit' => 'nullable|numeric|min:0',
            'items.*.mutasi_kredit' => 'nullable|numeric|min:0',
        ], [
            'items.required' => 'Minimal harus ada 1 card Penerbitan Cek.',
            'items.min' => 'Minimal harus ada 1 card Penerbitan Cek.',
            'items.*.tanggal.required' => 'Tanggal penerbitan cek wajib diisi.',
            'items.*.tanggal.date' => 'Format tanggal penerbitan cek tidak valid.',
            'items.*.keterangan.required' => 'Keterangan penerbitan cek wajib diisi.',
            'items.*.mutasi_debit.min' => 'Mutasi Debit tidak boleh kurang dari 0.',
            'items.*.mutasi_kredit.min' => 'Mutasi Kredit tidak boleh kurang dari 0.',
        ]);

        $tahunInt = (int) $tahun;
        $validator->after(function ($validator) use ($request, $tahunInt): void {
            $items = $request->input('items', []);
            if (! is_array($items)) {
                return;
            }

            foreach ($items as $index => $item) {
                $tanggal = $item['tanggal'] ?? null;
                if ($tanggal) {
                    try {
                        if (Carbon::parse($tanggal)->year !== $tahunInt) {
                            $validator->errors()->add(
                                "items.{$index}.tanggal",
                                "Tanggal penerbitan cek harus berada pada tahun anggaran {$tahunInt}."
                            );
                        }
                    } catch (\Throwable) {
                        $validator->errors()->add(
                            "items.{$index}.tanggal",
                            'Format tanggal penerbitan cek tidak valid.'
                        );
                    }
                }

                $debit = (float) ($item['mutasi_debit'] ?? 0);
                $kredit = (float) ($item['mutasi_kredit'] ?? 0);
                if ($debit <= 0 && $kredit <= 0) {
                    $validator->errors()->add(
                        "items.{$index}.mutasi_debit",
                        'Minimal salah satu dari Mutasi Debit atau Mutasi Kredit harus lebih dari 0.'
                    );
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $savedModels = DB::transaction(function () use ($penganggaran, $var, $validated) {
            $penganggaran->is_penerbitan_cek = true;
            $penganggaran->save();

            PenerbitanCek::forPenganggaran($var, (int) $penganggaran->id)->delete();

            $created = [];
            foreach ($validated['items'] as $row) {
                $created[] = PenerbitanCek::create([
                    'variant' => $var,
                    'penganggaran_id' => (int) $penganggaran->id,
                    'tanggal' => Carbon::parse($row['tanggal'])->format('Y-m-d'),
                    'keterangan' => trim((string) $row['keterangan']),
                    'mutasi_debit' => max(0.0, (float) ($row['mutasi_debit'] ?? 0)),
                    'mutasi_kredit' => max(0.0, (float) ($row['mutasi_kredit'] ?? 0)),
                ]);
            }

            return $created;
        });

        $savedItems = collect($savedModels)
            ->sortBy([
                ['tanggal', 'asc'],
                ['id', 'asc'],
            ])
            ->map(fn (PenerbitanCek $item): array => $this->formatPenerbitanCekItem($item))
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'Data penerbitan cek berhasil disimpan.',
            'data' => [
                'is_penerbitan_cek' => true,
                'count' => count($savedItems),
                'items' => $savedItems,
            ],
        ]);
    }

    /**
     * @return array{id: int, tanggal: string, keterangan: string, mutasi_debit: float, mutasi_kredit: float}
     */
    private function formatPenerbitanCekItem(PenerbitanCek $item): array
    {
        return [
            'id' => (int) $item->id,
            'tanggal' => $item->tanggal instanceof Carbon ? $item->tanggal->format('Y-m-d') : (string) $item->tanggal,
            'keterangan' => (string) $item->keterangan,
            'mutasi_debit' => (float) $item->mutasi_debit,
            'mutasi_kredit' => (float) $item->mutasi_kredit,
        ];
    }

    private function resolveVariant(): string
    {
        $var = $this->variant ?? (request()->route() ? (request()->route()->parameter('variant') ?? request()->get('_variant', 'reguler')) : 'reguler');
        if (app()->bound('variant')) {
            $var = app('variant');
        }

        return (string) $var;
    }

    protected function renderVariant($component, $props = [])
    {
        $var = $this->resolveVariant();

        return Inertia::render(VariantConfig::pagePrefix($var).$component, array_merge($props, [
            'variant' => $var,
            'routePrefix' => VariantConfig::routePrefix($var),
        ]));
    }
}
