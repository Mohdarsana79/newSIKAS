<?php

namespace App\Http\Controllers;

use App\Exports\PbdWorkbookExport;
use App\Models\KodeKegiatan;
use App\Models\PbdArkasItem;
use App\Models\PbdPlan;
use App\Models\PbdRaporIndicator;
use App\Models\PbdRaporRecommendation;
use App\Models\PbdRkjpItem;
use App\Models\Penganggaran;
use App\Models\RefBarang;
use App\Models\RefSatuan;
use App\Models\SekolahProfile;
use App\Services\Ai\AiProviderResolver;
use App\Services\Pbd\PbdAiPlannerService;
use App\Services\Pbd\PbdReportDataPairingService;
use App\Services\Pbd\RaporPendidikanExcelParser;
use App\Support\OfficialIdLabel;
use App\Support\PdfPaperHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class PbdArkasController extends Controller
{
    public function __construct(
        protected RaporPendidikanExcelParser $excelParser,
        protected PbdAiPlannerService $aiPlanner,
        protected ?AiProviderResolver $aiProviderResolver = null,
    ) {
        $this->aiProviderResolver = $aiProviderResolver ?? app(AiProviderResolver::class);
    }

    public function index(Request $request): Response
    {
        $plans = PbdPlan::query()
            ->withCount(['indicators', 'recommendations', 'rkjpItems', 'arkasItems'])
            ->withSum('arkasItems', 'total')
            ->orderByDesc('tahun_perencanaan')
            ->orderByDesc('tahun_rapor')
            ->get();

        $requestedPlanId = $request->query('plan_id');
        $activePlan = null;

        if ($requestedPlanId) {
            $activePlan = PbdPlan::query()->find($requestedPlanId);
        }
        if (! $activePlan && $plans->isNotEmpty()) {
            $activePlan = PbdPlan::query()->find($plans->first()->id);
        }

        if ($activePlan) {
            $activePlan->load([
                'indicators',
                'recommendations',
                'rkjpItems' => fn ($q) => $q->withCount('arkasItems'),
                'arkasItems',
                'report',
            ]);
        }

        $sekolah = SekolahProfile::first();
        $latestPenganggaran = Penganggaran::query()->orderByDesc('tahun_anggaran')->first();
        $targetYear = $activePlan?->tahun_perencanaan ?? ($latestPenganggaran?->tahun_anggaran ? (int) $latestPenganggaran->tahun_anggaran + 1 : (int) date('Y') + 1);

        $kodeKegiatanOptions = KodeKegiatan::query()
            ->where('tahun', $targetYear)
            ->orderBy('kode')
            ->get(['kode', 'uraian']);

        if ($kodeKegiatanOptions->isEmpty()) {
            $latestKodeYear = KodeKegiatan::query()->max('tahun');
            if ($latestKodeYear) {
                $kodeKegiatanOptions = KodeKegiatan::query()
                    ->where('tahun', $latestKodeYear)
                    ->orderBy('kode')
                    ->get(['kode', 'uraian']);
            }
        }

        return Inertia::render('PbdArkas/Index', [
            'plans' => $plans,
            'activePlan' => $activePlan,
            'reportPairingSummary' => $activePlan ? app(PbdReportDataPairingService::class)->buildUiSummary($activePlan) : null,
            'sekolah' => $sekolah,
            'satuanOptions' => RefSatuan::activeOptions(),
            'kodeKegiatanOptions' => $kodeKegiatanOptions,
            'latestPagu' => (float) ($latestPenganggaran?->pagu_anggaran ?? 0),
            'hasApiKey' => $this->aiProviderResolver->isConfiguredFor($request->user()),
            'aiSummary' => $this->aiProviderResolver->activeSummaryFor($request->user()),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => 'nullable|file|mimes:xlsx,xls|max:15360',
            'tahun_rapor' => 'nullable|integer|min:2020|max:2099',
            'tahun_perencanaan' => 'nullable|integer|min:2020|max:2099',
            'sumber_dana_acuan' => 'nullable|string|max:100',
            'target_pagu_anggaran' => 'nullable|numeric|min:0',
            'import_existing_worksheets' => 'nullable|boolean',
        ]);

        $uploadedFile = $request->file('file');
        $parsed = null;
        $storedPath = null;

        if ($uploadedFile) {
            try {
                $parsed = $this->excelParser->parse($uploadedFile->getRealPath());
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'file' => 'Gagal membaca Excel Rapor Pendidikan: '.$e->getMessage(),
                ]);
            }
        }

        $tahunRapor = (int) ($validated['tahun_rapor'] ?? ($parsed['meta']['tahun_rapor'] ?? (int) date('Y')));
        $tahunPerencanaan = (int) ($validated['tahun_perencanaan'] ?? ($tahunRapor + 1));

        $exists = PbdPlan::query()
            ->where('tahun_rapor', $tahunRapor)
            ->where('tahun_perencanaan', $tahunPerencanaan)
            ->exists();

        if ($exists) {
            return back()->withErrors([
                'tahun_perencanaan' => "Siklus PBD untuk Rapor {$tahunRapor} → Perencanaan {$tahunPerencanaan} sudah ada. Pilih sesi tersebut atau unggah ulang file Rapor di dalamnya.",
            ]);
        }

        $sekolah = SekolahProfile::first();
        $latestPenganggaran = Penganggaran::query()->orderByDesc('tahun_anggaran')->first();

        if ($uploadedFile) {
            $storedPath = Storage::disk('local')->putFile('pbd-rapor', $uploadedFile);
        }

        try {
            $plan = DB::transaction(function () use ($request, $validated, $parsed, $uploadedFile, $storedPath, $tahunRapor, $tahunPerencanaan, $sekolah, $latestPenganggaran): PbdPlan {
                $plan = PbdPlan::create([
                    'tahun_rapor' => $tahunRapor,
                    'tahun_perencanaan' => $tahunPerencanaan,
                    'nama_satuan' => $parsed['meta']['nama_satuan'] ?? $sekolah?->nama_sekolah,
                    'npsn' => $sekolah?->npsn,
                    'tanggal_update_rapor' => $parsed['meta']['tanggal_update_rapor'] ?? null,
                    'file_rapor_path' => $storedPath,
                    'file_rapor_original_name' => $uploadedFile?->getClientOriginalName(),
                    'sumber_dana_acuan' => $validated['sumber_dana_acuan'] ?? 'BOSP Reguler',
                    'target_pagu_anggaran' => (float) ($validated['target_pagu_anggaran'] ?? $latestPenganggaran?->pagu_anggaran ?? 0),
                    'status' => PbdPlan::STATUS_DRAFT,
                    'tempat_pengesahan' => $sekolah?->kecamatan ?: $sekolah?->kabupaten_kota,
                    'mengetahui_jabatan' => 'Ketua Komite Sekolah',
                    'mengetahui_nama' => $latestPenganggaran?->komite,
                    'mengesahkan_nama' => $latestPenganggaran?->kepala_sekolah ?: $sekolah?->nama_kepala_sekolah,
                    'mengesahkan_nip' => $latestPenganggaran?->nip_kepala_sekolah ?: $sekolah?->nip_kepala_sekolah,
                    'mengesahkan_jenis_nip' => OfficialIdLabel::normalize($latestPenganggaran?->jenis_nip_kepala_sekolah ?? $sekolah?->jenis_nip_kepala_sekolah ?? null),
                    'created_by' => $request->user()?->id,
                    'updated_by' => $request->user()?->id,
                ]);

                if ($parsed !== null) {
                    $this->persistParsedRaporData(
                        $plan,
                        $parsed,
                        (bool) ($validated['import_existing_worksheets'] ?? false)
                    );
                }

                return $plan;
            });
        } catch (\Throwable $e) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        return redirect()
            ->route('pbd-arkas.index', ['plan_id' => $plan->id])
            ->with('success', $parsed
                ? "Rapor Pendidikan Tahun {$tahunRapor} berhasil diimpor untuk Perencanaan {$tahunPerencanaan}."
                : "Sesi PBD Tahun Perencanaan {$tahunPerencanaan} berhasil dibuat.");
    }

    public function uploadRapor(Request $request, PbdPlan $plan): RedirectResponse
    {
        if ($plan->isFinal()) {
            return back()->with('error', 'Dokumen PBD sudah berstatus Final. Ubah kembali ke Draft untuk mengganti file Rapor Pendidikan.');
        }

        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:15360',
            'import_existing_worksheets' => 'nullable|boolean',
        ]);

        $uploadedFile = $request->file('file');

        try {
            $parsed = $this->excelParser->parse($uploadedFile->getRealPath());
        } catch (\Throwable $e) {
            return back()->withErrors([
                'file' => 'Gagal membaca Excel Rapor Pendidikan: '.$e->getMessage(),
            ]);
        }

        $oldPath = $plan->file_rapor_path;
        $storedPath = Storage::disk('local')->putFile('pbd-rapor', $uploadedFile);

        try {
            DB::transaction(function () use ($request, $plan, $parsed, $uploadedFile, $storedPath, $validated): void {
                $plan->indicators()->delete();
                $plan->recommendations()->delete();

                $newTahunRapor = (int) ($parsed['meta']['tahun_rapor'] ?? $plan->tahun_rapor);
                $duplicateTahun = PbdPlan::query()
                    ->where('id', '!=', $plan->id)
                    ->where('tahun_rapor', $newTahunRapor)
                    ->where('tahun_perencanaan', $plan->tahun_perencanaan)
                    ->exists();

                $plan->update([
                    'tahun_rapor' => $duplicateTahun ? $plan->tahun_rapor : $newTahunRapor,
                    'nama_satuan' => $parsed['meta']['nama_satuan'] ?? $plan->nama_satuan,
                    'tanggal_update_rapor' => $parsed['meta']['tanggal_update_rapor'] ?? $plan->tanggal_update_rapor,
                    'file_rapor_path' => $storedPath,
                    'file_rapor_original_name' => $uploadedFile->getClientOriginalName(),
                    'ai_analysis_json' => null,
                    'ai_analyzed_at' => null,
                    'updated_by' => $request->user()?->id,
                ]);

                $this->persistParsedRaporData(
                    $plan,
                    $parsed,
                    (bool) ($validated['import_existing_worksheets'] ?? false)
                );
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);
            throw $e;
        }

        if ($oldPath && $oldPath !== $storedPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return back()->with('success', 'Data Rapor Pendidikan & Rekomendasi Kemendikdasmen berhasil diperbarui.');
    }

    public function updatePlan(Request $request, PbdPlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'tahun_perencanaan' => 'nullable|integer|min:2020|max:2099',
            'sumber_dana_acuan' => 'nullable|string|max:100',
            'target_pagu_anggaran' => 'nullable|numeric|min:0',
            'status' => ['nullable', Rule::in([PbdPlan::STATUS_DRAFT, PbdPlan::STATUS_FINAL])],
            'tanggal_pengesahan' => 'nullable|date',
            'tempat_pengesahan' => 'nullable|string|max:150',
            'mengetahui_jabatan' => 'nullable|string|max:150',
            'mengetahui_nama' => 'nullable|string|max:150',
            'mengesahkan_nama' => 'nullable|string|max:150',
            'mengesahkan_nip' => 'nullable|string|max:50',
            'mengesahkan_jenis_nip' => 'nullable|string|max:20',
        ]);

        // Saat status final, hanya izinkan pengembalian status menjadi draft
        if ($plan->isFinal() && ($validated['status'] ?? $plan->status) === PbdPlan::STATUS_FINAL) {
            return back()->with('error', 'Dokumen PBD berstatus Final. Ubah ke Draft terlebih dahulu sebelum mengubah rincian atau pengesahan.');
        }

        if (isset($validated['tahun_perencanaan']) && (int) $validated['tahun_perencanaan'] !== $plan->tahun_perencanaan) {
            $exists = PbdPlan::query()
                ->where('id', '!=', $plan->id)
                ->where('tahun_rapor', $plan->tahun_rapor)
                ->where('tahun_perencanaan', (int) $validated['tahun_perencanaan'])
                ->exists();

            if ($exists) {
                return back()->withErrors([
                    'tahun_perencanaan' => 'Kombinasi Tahun Rapor dan Tahun Perencanaan tersebut sudah ada.',
                ]);
            }
        }

        $plan->update(array_merge($validated, [
            'updated_by' => $request->user()?->id,
        ]));

        return back()->with('success', 'Pengaturan dan pengesahan PBD ARKAS berhasil disimpan.');
    }

    public function destroyPlan(PbdPlan $plan): RedirectResponse
    {
        $filePath = $plan->file_rapor_path;
        $plan->delete();

        if ($filePath) {
            Storage::disk('local')->delete($filePath);
        }

        return redirect()
            ->route('pbd-arkas.index')
            ->with('success', 'Sesi PBD ARKAS berhasil dihapus.');
    }

    public function storeRkjpItem(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'recommendation_id' => 'nullable|integer|exists:pbd_rapor_recommendations,id',
            'kode_indikator' => 'nullable|string|max:40',
            'capaian_level' => ['nullable', Rule::in(PbdRaporIndicator::CAPAIAN_LEVELS)],
            'identifikasi' => 'required|string|max:1000',
            'akar_masalah' => 'required|string|max:1000',
            'kegiatan_benahi' => 'required|string|max:2000',
            'penjelasan_implementasi' => 'required|string|max:3000',
            'butuh_biaya' => 'required|boolean',
            'sumber_input' => ['nullable', Rule::in(['manual', 'rekomendasi', 'ai', 'import_excel'])],
        ]);

        if (! empty($validated['recommendation_id'])) {
            $recBelongs = PbdRaporRecommendation::query()
                ->where('id', $validated['recommendation_id'])
                ->where('pbd_plan_id', $plan->id)
                ->exists();
            if (! $recBelongs) {
                $validated['recommendation_id'] = null;
            }
        }

        $nextUrutan = ((int) $plan->rkjpItems()->max('urutan')) + 1;

        $item = $plan->rkjpItems()->create(array_merge($validated, [
            'sumber_input' => $validated['sumber_input'] ?? 'manual',
            'urutan' => $nextUrutan,
        ]));

        return $this->mutationResponse($request, 'Kegiatan RKJP berhasil ditambahkan.', ['item' => $item]);
    }

    public function batchStoreRkjpItems(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.recommendation_id' => 'nullable|integer',
            'items.*.kode_indikator' => 'nullable|string|max:40',
            'items.*.capaian_level' => ['nullable', Rule::in(PbdRaporIndicator::CAPAIAN_LEVELS)],
            'items.*.identifikasi' => 'required|string|max:1000',
            'items.*.akar_masalah' => 'required|string|max:1000',
            'items.*.kegiatan_benahi' => 'required|string|max:2000',
            'items.*.penjelasan_implementasi' => 'required|string|max:3000',
            'items.*.butuh_biaya' => 'required|boolean',
            'items.*.sumber_input' => ['nullable', Rule::in(['manual', 'rekomendasi', 'ai', 'import_excel'])],
        ]);

        $validRecIds = $plan->recommendations()->pluck('id')->all();
        $nextUrutan = ((int) $plan->rkjpItems()->max('urutan')) + 1;
        $created = [];

        DB::transaction(function () use ($plan, $validated, $validRecIds, &$nextUrutan, &$created): void {
            foreach ($validated['items'] as $row) {
                $recId = isset($row['recommendation_id']) && in_array((int) $row['recommendation_id'], $validRecIds, true)
                    ? (int) $row['recommendation_id']
                    : null;

                $created[] = $plan->rkjpItems()->create([
                    'recommendation_id' => $recId,
                    'kode_indikator' => $row['kode_indikator'] ?? null,
                    'capaian_level' => $row['capaian_level'] ?? null,
                    'identifikasi' => $row['identifikasi'],
                    'akar_masalah' => $row['akar_masalah'],
                    'kegiatan_benahi' => $row['kegiatan_benahi'],
                    'penjelasan_implementasi' => $row['penjelasan_implementasi'],
                    'butuh_biaya' => (bool) $row['butuh_biaya'],
                    'sumber_input' => $row['sumber_input'] ?? 'rekomendasi',
                    'urutan' => $nextUrutan++,
                ]);
            }
        });

        return $this->mutationResponse($request, count($created).' kegiatan RKJP berhasil disimpan.', ['items' => $created]);
    }

    public function updateRkjpItem(Request $request, PbdPlan $plan, PbdRkjpItem $item): JsonResponse|RedirectResponse
    {
        if ($item->pbd_plan_id !== $plan->id) {
            abort(404);
        }
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'kode_indikator' => 'nullable|string|max:40',
            'capaian_level' => ['nullable', Rule::in(PbdRaporIndicator::CAPAIAN_LEVELS)],
            'identifikasi' => 'required|string|max:1000',
            'akar_masalah' => 'required|string|max:1000',
            'kegiatan_benahi' => 'required|string|max:2000',
            'penjelasan_implementasi' => 'required|string|max:3000',
            'butuh_biaya' => 'required|boolean',
        ]);

        $item->update($validated);

        return $this->mutationResponse($request, 'Kegiatan RKJP berhasil diperbarui.', ['item' => $item->fresh()]);
    }

    public function destroyRkjpItem(Request $request, PbdPlan $plan, PbdRkjpItem $item): JsonResponse|RedirectResponse
    {
        if ($item->pbd_plan_id !== $plan->id) {
            abort(404);
        }
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $item->delete();

        return $this->mutationResponse($request, 'Kegiatan RKJP berhasil dihapus.');
    }

    public function storeArkasItem(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'rkjp_item_id' => 'nullable|integer|exists:pbd_rkjp_items,id',
            'kegiatan_benahi' => 'required|string|max:2000',
            'penjelasan_implementasi' => 'required|string|max:3000',
            'kegiatan_arkas' => 'required|string|max:2000',
            'kode_kegiatan_ref' => 'nullable|string|max:50',
            'uraian_kegiatan_arkas' => 'required|string|max:2000',
            'kode_rekening_ref' => 'nullable|string|max:60',
            'id_barang_ssh' => 'nullable|string|max:120',
            'uraian_sikas' => 'nullable|string|max:2000',
            'bulan_dianggarkan' => 'required|string|max:120',
            'jumlah' => 'required|numeric|gt:0',
            'satuan' => 'required|string|max:80',
            'harga_satuan' => 'required|numeric|min:0',
            'sumber_input' => ['nullable', Rule::in(['manual', 'ai', 'import_excel'])],
        ]);

        if (! empty($validated['rkjp_item_id'])) {
            $rkjpBelongs = PbdRkjpItem::query()
                ->where('id', $validated['rkjp_item_id'])
                ->where('pbd_plan_id', $plan->id)
                ->exists();
            if (! $rkjpBelongs) {
                $validated['rkjp_item_id'] = null;
            }
        }

        $nextUrutan = ((int) $plan->arkasItems()->max('urutan')) + 1;

        $item = $plan->arkasItems()->create(array_merge($validated, [
            'sumber_input' => $validated['sumber_input'] ?? 'manual',
            'urutan' => $nextUrutan,
        ]));

        return $this->mutationResponse($request, 'Rincian Lembar Kerja ARKAS berhasil ditambahkan.', ['item' => $item]);
    }

    public function batchStoreArkasItems(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1|max:80',
            'items.*.rkjp_item_id' => 'nullable|integer',
            'items.*.kegiatan_benahi' => 'required|string|max:2000',
            'items.*.penjelasan_implementasi' => 'required|string|max:3000',
            'items.*.kegiatan_arkas' => 'required|string|max:2000',
            'items.*.kode_kegiatan_ref' => 'nullable|string|max:50',
            'items.*.uraian_kegiatan_arkas' => 'required|string|max:2000',
            'items.*.kode_rekening_ref' => 'nullable|string|max:60',
            'items.*.id_barang_ssh' => 'nullable|string|max:120',
            'items.*.uraian_sikas' => 'nullable|string|max:2000',
            'items.*.bulan_dianggarkan' => 'required|string|max:120',
            'items.*.jumlah' => 'required|numeric|gt:0',
            'items.*.satuan' => 'required|string|max:80',
            'items.*.harga_satuan' => 'required|numeric|min:0',
            'items.*.sumber_input' => ['nullable', Rule::in(['manual', 'ai', 'import_excel'])],
        ]);

        $validRkjpIds = $plan->rkjpItems()->pluck('id')->all();
        $nextUrutan = ((int) $plan->arkasItems()->max('urutan')) + 1;
        $created = [];

        DB::transaction(function () use ($plan, $validated, $validRkjpIds, &$nextUrutan, &$created): void {
            foreach ($validated['items'] as $row) {
                $rkjpId = isset($row['rkjp_item_id']) && in_array((int) $row['rkjp_item_id'], $validRkjpIds, true)
                    ? (int) $row['rkjp_item_id']
                    : null;

                $created[] = $plan->arkasItems()->create([
                    'rkjp_item_id' => $rkjpId,
                    'kegiatan_benahi' => $row['kegiatan_benahi'],
                    'penjelasan_implementasi' => $row['penjelasan_implementasi'],
                    'kegiatan_arkas' => $row['kegiatan_arkas'],
                    'kode_kegiatan_ref' => $row['kode_kegiatan_ref'] ?? null,
                    'uraian_kegiatan_arkas' => $row['uraian_kegiatan_arkas'],
                    'kode_rekening_ref' => $row['kode_rekening_ref'] ?? null,
                    'id_barang_ssh' => $row['id_barang_ssh'] ?? null,
                    'uraian_sikas' => $row['uraian_sikas'] ?? null,
                    'bulan_dianggarkan' => $row['bulan_dianggarkan'],
                    'jumlah' => (float) $row['jumlah'],
                    'satuan' => $row['satuan'],
                    'harga_satuan' => (float) $row['harga_satuan'],
                    'sumber_input' => $row['sumber_input'] ?? 'ai',
                    'urutan' => $nextUrutan++,
                ]);
            }
        });

        return $this->mutationResponse($request, count($created).' baris Lembar Kerja ARKAS berhasil disimpan.', ['items' => $created]);
    }

    public function updateArkasItem(Request $request, PbdPlan $plan, PbdArkasItem $item): JsonResponse|RedirectResponse
    {
        if ($item->pbd_plan_id !== $plan->id) {
            abort(404);
        }
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'rkjp_item_id' => 'nullable|integer|exists:pbd_rkjp_items,id',
            'kegiatan_benahi' => 'required|string|max:2000',
            'penjelasan_implementasi' => 'required|string|max:3000',
            'kegiatan_arkas' => 'required|string|max:2000',
            'kode_kegiatan_ref' => 'nullable|string|max:50',
            'uraian_kegiatan_arkas' => 'required|string|max:2000',
            'kode_rekening_ref' => 'nullable|string|max:60',
            'id_barang_ssh' => 'nullable|string|max:120',
            'uraian_sikas' => 'nullable|string|max:2000',
            'bulan_dianggarkan' => 'required|string|max:120',
            'jumlah' => 'required|numeric|gt:0',
            'satuan' => 'required|string|max:80',
            'harga_satuan' => 'required|numeric|min:0',
        ]);

        if (! empty($validated['rkjp_item_id'])) {
            $rkjpBelongs = PbdRkjpItem::query()
                ->where('id', $validated['rkjp_item_id'])
                ->where('pbd_plan_id', $plan->id)
                ->exists();
            if (! $rkjpBelongs) {
                $validated['rkjp_item_id'] = null;
            }
        }

        $item->update($validated);

        return $this->mutationResponse($request, 'Rincian Lembar Kerja ARKAS berhasil diperbarui.', ['item' => $item->fresh()]);
    }

    public function destroyArkasItem(Request $request, PbdPlan $plan, PbdArkasItem $item): JsonResponse|RedirectResponse
    {
        if ($item->pbd_plan_id !== $plan->id) {
            abort(404);
        }
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $item->delete();

        return $this->mutationResponse($request, 'Baris Lembar Kerja ARKAS berhasil dihapus.');
    }

    public function aiAnalyzeRapor(Request $request, PbdPlan $plan): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json(['success' => false, 'message' => 'Dokumen berstatus Final tidak dapat dianalisis ulang.'], 422);
        }

        if ($blocked = $this->guardAiConfigured($request)) {
            return $blocked;
        }

        $result = $this->aiPlanner->analyzeRapor($request->user(), $plan);
        if (! ($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        $plan->update([
            'ai_analysis_json' => $result['data'],
            'ai_analyzed_at' => now(),
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json([
            'success' => true,
            'data' => $result['data'],
            'ai_analyzed_at' => $plan->ai_analyzed_at?->toIso8601String(),
        ]);
    }

    public function aiSuggestRkjp(Request $request, PbdPlan $plan): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json(['success' => false, 'message' => 'Dokumen berstatus Final tidak dapat menerima draf baru.'], 422);
        }

        if ($blocked = $this->guardAiConfigured($request)) {
            return $blocked;
        }

        $validated = $request->validate([
            'focus' => ['nullable', Rule::in(['kurang', 'kurang_sedang', 'semua'])],
            'max_items' => 'nullable|integer|min:3|max:20',
            'catatan_sekolah' => 'nullable|string|max:1000',
        ]);

        $result = $this->aiPlanner->suggestRkjpDraft($request->user(), $plan, $validated);
        if (! ($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function aiSuggestArkas(Request $request, PbdPlan $plan): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json(['success' => false, 'message' => 'Dokumen berstatus Final tidak dapat menerima draf baru.'], 422);
        }

        if ($blocked = $this->guardAiConfigured($request)) {
            return $blocked;
        }

        $validated = $request->validate([
            'rkjp_item_ids' => 'nullable|array',
            'rkjp_item_ids.*' => 'integer',
            'catatan_anggaran' => 'nullable|string|max:1000',
        ]);

        $result = $this->aiPlanner->suggestArkasDraft(
            $request->user(),
            $plan,
            array_map('intval', $validated['rkjp_item_ids'] ?? []),
            ['catatan_anggaran' => $validated['catatan_anggaran'] ?? '']
        );

        if (! ($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function searchSsh(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->query('q', ''));
        $requestedYear = (int) $request->query('year', (int) date('Y'));
        $limit = max(5, min(50, (int) $request->query('limit', 25)));

        $resolvedYear = RefBarang::query()
            ->where('tahun', $requestedYear)
            ->where('is_expired', false)
            ->exists()
            ? $requestedYear
            : (int) (RefBarang::query()->where('is_expired', false)->max('tahun') ?? $requestedYear);

        $query = RefBarang::query()
            ->where('tahun', $resolvedYear)
            ->where('is_expired', false);

        if ($keyword !== '') {
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
            $query->where(function ($q) use ($keyword, $likeOp): void {
                $q->where('nama_barang', $likeOp, "%{$keyword}%")
                    ->orWhere('kode_rekening', $likeOp, "%{$keyword}%")
                    ->orWhere('rekening', $likeOp, "%{$keyword}%");
            });
        }

        $items = $query
            ->orderBy('nama_barang')
            ->take($limit)
            ->get(['id_barang', 'nama_barang', 'kode_rekening', 'rekening', 'satuan', 'batas_atas'])
            ->map(static fn (RefBarang $b): array => [
                'id_barang' => $b->id_barang,
                'nama_barang' => $b->nama_barang,
                'kode_rekening' => $b->kode_rekening,
                'rekening' => $b->rekening,
                'satuan' => $b->satuan,
                'batas_atas' => (float) $b->batas_atas,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'year' => $resolvedYear,
            'items' => $items,
        ]);
    }

    public function exportRkjpPdf(PbdPlan $plan)
    {
        $sekolah = SekolahProfile::first();
        $items = $plan->rkjpItems()->orderBy('urutan')->orderBy('id')->get();

        $pdf = Pdf::loadView('pbd.rkjp_pdf', [
            'plan' => $plan,
            'items' => $items,
            'sekolah' => $sekolah,
        ]);

        $pdf->setPaper(PdfPaperHelper::resolvePaper('F4', 'F4'), 'landscape');

        return $pdf->stream("RKJP_PBD_{$plan->tahun_perencanaan}.pdf");
    }

    public function exportArkasPdf(Request $request, PbdPlan $plan)
    {
        $sekolah = SekolahProfile::first();
        $items = $plan->arkasItems()->orderBy('urutan')->orderBy('id')->get();
        $grandTotal = (float) $items->sum('total');
        $uraianMode = $request->query('uraian_mode') === 'sikas' ? 'sikas' : 'arkas';

        $pdf = Pdf::loadView('pbd.arkas_pdf', [
            'plan' => $plan,
            'items' => $items,
            'grandTotal' => $grandTotal,
            'sekolah' => $sekolah,
            'uraianMode' => $uraianMode,
        ]);

        $pdf->setPaper(PdfPaperHelper::resolvePaper('F4', 'F4'), 'landscape');

        $suffix = $uraianMode === 'sikas' ? 'SIKAS' : 'ARKAS';

        return $pdf->stream("Lembar_Kerja_{$suffix}_PBD_{$plan->tahun_perencanaan}.pdf");
    }

    public function exportExcel(Request $request, PbdPlan $plan)
    {
        $sekolah = SekolahProfile::first();
        $uraianMode = $request->query('uraian_mode') === 'sikas' ? 'sikas' : 'arkas';

        return Excel::download(
            new PbdWorkbookExport($plan, $sekolah, $uraianMode),
            "PBD_ARKAS_{$plan->tahun_perencanaan}.xlsx"
        );
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function persistParsedRaporData(PbdPlan $plan, array $parsed, bool $importExisting): void
    {
        $now = now();
        $indicatorRows = array_map(static fn (array $row): array => array_merge($row, [
            'pbd_plan_id' => $plan->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]), $parsed['indicators'] ?? []);

        foreach (array_chunk($indicatorRows, 100) as $chunk) {
            PbdRaporIndicator::insert($chunk);
        }

        foreach ($parsed['recommendations'] ?? [] as $recRow) {
            $plan->recommendations()->create($recRow);
        }

        if ($importExisting) {
            $nextRkjpUrutan = ((int) $plan->rkjpItems()->max('urutan')) + 1;
            foreach ($parsed['existing_rkjp'] ?? [] as $rkjpRow) {
                $rkjpRow['urutan'] = $nextRkjpUrutan++;
                $plan->rkjpItems()->create($rkjpRow);
            }

            $nextArkasUrutan = ((int) $plan->arkasItems()->max('urutan')) + 1;
            foreach ($parsed['existing_arkas'] ?? [] as $arkasRow) {
                $arkasRow['urutan'] = $nextArkasUrutan++;
                $plan->arkasItems()->create($arkasRow);
            }
        }
    }

    private function guardAiConfigured(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if ($user && $this->aiProviderResolver->isConfiguredFor($user)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'error_type' => 'NO_API_KEY',
            'message' => 'Provider AI belum diatur pada Profil Akun Anda maupun akun Bendahara.',
        ], 403);
    }

    private function lockedPlanResponse(Request $request): JsonResponse|RedirectResponse
    {
        $msg = 'Dokumen PBD berstatus Final dan terkunci. Ubah status ke Draft untuk melakukan perubahan.';

        if (! $request->header('X-Inertia') && $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $msg], 422);
        }

        return back()->with('error', $msg);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function mutationResponse(Request $request, string $message, array $extra = []): JsonResponse|RedirectResponse
    {
        if (! $request->header('X-Inertia') && $request->expectsJson()) {
            return response()->json(array_merge([
                'success' => true,
                'message' => $message,
            ], $extra));
        }

        return back()->with('success', $message);
    }
}
