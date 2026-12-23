<?php

namespace App\Http\Controllers;

use App\Models\PbdPlan;
use App\Models\PbdReport;
use App\Services\Ai\AiProviderResolver;
use App\Services\Pbd\DapodikProfilExcelParser;
use App\Services\Pbd\PbdReportAiGeneratorService;
use App\Services\Pbd\PbdReportDataPairingService;
use App\Services\Pbd\PbdReportDocxBuilder;
use App\Services\Pbd\PbdReportPdfRenderer;
use App\Services\Pbd\PbdReportTemplateBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PbdReportController extends Controller
{
    public function __construct(
        protected DapodikProfilExcelParser $dapodikParser,
        protected PbdReportDataPairingService $pairingService,
        protected PbdReportTemplateBuilder $templateBuilder,
        protected PbdReportAiGeneratorService $aiGenerator,
        protected PbdReportDocxBuilder $docxBuilder,
        protected PbdReportPdfRenderer $pdfRenderer,
        protected AiProviderResolver $aiProviderResolver,
    ) {}

    public function uploadDapodik(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:15360',
        ]);

        $uploadedFile = $request->file('file');
        try {
            $parsed = $this->dapodikParser->parse($uploadedFile->getRealPath());
        } catch (\Throwable $e) {
            if ($this->wantsJsonOnly($request)) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withErrors(['dapodik_file' => $e->getMessage()]);
        }

        if ($plan->dapodik_file_path && Storage::disk('local')->exists($plan->dapodik_file_path)) {
            Storage::disk('local')->delete($plan->dapodik_file_path);
        }

        $storedPath = Storage::disk('local')->putFile('pbd-dapodik', $uploadedFile);

        $plan->update([
            'dapodik_file_path' => $storedPath,
            'dapodik_file_original_name' => $uploadedFile->getClientOriginalName(),
            'dapodik_downloaded_at' => $parsed['downloaded_at'] ?? null,
            'dapodik_profile_json' => $parsed,
            'dapodik_uploaded_at' => now(),
            'updated_by' => $request->user()?->id,
        ]);

        $freshPlan = $plan->fresh(['indicators', 'recommendations', 'rkjpItems.arkasItems', 'arkasItems', 'report']);
        $summary = $this->pairingService->buildUiSummary($freshPlan);

        $msg = 'Profil Sekolah Dapodik berhasil dibedah dan dipairing ke siklus PBD.';
        if ($this->wantsJsonOnly($request)) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'pairing_summary' => $summary,
                'dapodik_file_original_name' => $freshPlan->dapodik_file_original_name,
                'dapodik_downloaded_at' => $freshPlan->dapodik_downloaded_at,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function destroyDapodik(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        if ($plan->dapodik_file_path && Storage::disk('local')->exists($plan->dapodik_file_path)) {
            Storage::disk('local')->delete($plan->dapodik_file_path);
        }

        $plan->update([
            'dapodik_file_path' => null,
            'dapodik_file_original_name' => null,
            'dapodik_downloaded_at' => null,
            'dapodik_profile_json' => null,
            'dapodik_uploaded_at' => null,
            'updated_by' => $request->user()?->id,
        ]);

        $freshPlan = $plan->fresh(['indicators', 'recommendations', 'rkjpItems.arkasItems', 'arkasItems', 'report']);
        $summary = $this->pairingService->buildUiSummary($freshPlan);

        $msg = 'File Profil Dapodik dihapus. Sistem kembali memakai fallback Profil Sekolah SIKAS.';
        if ($this->wantsJsonOnly($request)) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'pairing_summary' => $summary,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function generateTemplate(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'section_key' => ['nullable', 'string', Rule::in(PbdReport::SECTION_KEYS)],
        ]);

        $paired = $this->pairingService->pair($plan);
        if (! $paired['readiness']['can_generate']) {
            return $this->missingPrerequisitesResponse($request, $paired['readiness']['missing_requirements']);
        }

        $report = $this->getOrCreateReport($plan);
        $sections = is_array($report->sections_json) ? $report->sections_json : [];
        $aiSections = is_array($report->ai_generated_sections) ? $report->ai_generated_sections : [];
        $sectionKey = $validated['section_key'] ?? null;

        if ($sectionKey) {
            $sections[$sectionKey] = $this->templateBuilder->buildSection($sectionKey, $plan, $paired);
            $aiSections = array_values(array_diff($aiSections, [$sectionKey]));
            $mode = $aiSections === [] ? PbdReport::MODE_TEMPLATE : PbdReport::MODE_HYBRID;
            $msg = 'Seksi laporan berhasil disusun ulang menggunakan Template Sistem.';
        } else {
            $sections = $this->templateBuilder->buildAll($plan, $paired);
            $aiSections = [];
            $mode = PbdReport::MODE_TEMPLATE;
            $msg = 'Laporan PBD, RKJM, dan RKTS berhasil disusun menggunakan Template Sistem.';
        }

        $report->fill([
            'generation_mode' => $mode,
            'sections_json' => $sections,
            'ai_generated_sections' => $aiSections,
            'generated_at' => now(),
            'updated_by' => $request->user()?->id,
        ])->save();

        if ($this->wantsJsonOnly($request)) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'report' => $report->fresh(),
            ]);
        }

        return back()->with('success', $msg);
    }

    public function generateAiSection(Request $request, PbdPlan $plan): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen PBD berstatus Final dan terkunci. Ubah status ke Draft untuk melakukan perubahan.',
            ], 422);
        }

        $user = $request->user();
        if (! $user || ! $this->aiProviderResolver->isConfiguredFor($user)) {
            return response()->json([
                'success' => false,
                'error_type' => 'NO_API_KEY',
                'message' => 'Provider AI belum diatur pada Profil Akun Anda maupun akun Bendahara.',
            ], 403);
        }

        $validated = $request->validate([
            'section_key' => ['required', 'string', Rule::in(PbdReport::SECTION_KEYS)],
        ]);

        $paired = $this->pairingService->pair($plan);
        if (! $paired['readiness']['can_generate']) {
            return response()->json([
                'success' => false,
                'message' => 'Prasyarat belum lengkap: '.implode(', ', $paired['readiness']['missing_requirements']).'.',
                'missing_requirements' => $paired['readiness']['missing_requirements'],
            ], 422);
        }

        $sectionKey = $validated['section_key'];
        $report = $this->getOrCreateReport($plan);
        $plan->setRelation('report', $report);

        $result = $this->aiGenerator->generateSection($user, $plan, $sectionKey, $paired);
        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Gagal menghasilkan seksi laporan dengan AI.',
            ], 500);
        }

        $sections = is_array($report->sections_json) ? $report->sections_json : $this->templateBuilder->buildAll($plan, $paired);
        $sections[$sectionKey] = $result['data'];

        $aiSections = is_array($report->ai_generated_sections) ? $report->ai_generated_sections : [];
        if (! in_array($sectionKey, $aiSections, true)) {
            $aiSections[] = $sectionKey;
        }
        $mode = count(array_intersect(PbdReport::SECTION_KEYS, $aiSections)) === count(PbdReport::SECTION_KEYS)
            ? PbdReport::MODE_AI
            : PbdReport::MODE_HYBRID;

        $report->fill([
            'generation_mode' => $mode,
            'sections_json' => $sections,
            'ai_generated_sections' => array_values($aiSections),
            'generated_at' => now(),
            'updated_by' => $user->id,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => "Seksi '{$sectionKey}' berhasil digenerate dengan AI.",
            'section_key' => $sectionKey,
            'report' => $report->fresh(),
        ]);
    }

    public function updateReport(Request $request, PbdPlan $plan): JsonResponse|RedirectResponse
    {
        if ($plan->isFinal()) {
            return $this->lockedPlanResponse($request);
        }

        $validated = $request->validate([
            'cover_mode' => ['nullable', 'string', Rule::in([PbdReport::COVER_MODE_INTERACTIVE, PbdReport::COVER_MODE_CLASSIC])],
            'tahun_rkjm_mulai' => 'nullable|integer|min:2020|max:2099',
            'tahun_rkjm_selesai' => 'nullable|integer|min:2020|max:2099',
            'tahun_ajaran_label' => 'nullable|string|max:80',
            'nama_dinas_kabupaten' => 'nullable|string|max:255',
            'pengawas_nama' => 'nullable|string|max:255',
            'pengawas_nip' => 'nullable|string|max:60',
            'kadis_nama' => 'nullable|string|max:255',
            'kadis_nip' => 'nullable|string|max:60',
            'lampiran_config_json' => 'nullable|array',
            'cover_config_json' => 'nullable|array',
            'sections_json' => 'nullable|array',
        ]);

        $report = $this->getOrCreateReport($plan);
        $updatePayload = ['updated_by' => $request->user()?->id];

        foreach ([
            'cover_mode',
            'tahun_rkjm_mulai', 'tahun_rkjm_selesai', 'tahun_ajaran_label',
            'nama_dinas_kabupaten', 'pengawas_nama', 'pengawas_nip',
            'kadis_nama', 'kadis_nip',
        ] as $field) {
            if (array_key_exists($field, $validated)) {
                $updatePayload[$field] = $validated[$field];
            }
        }

        if (array_key_exists('cover_config_json', $validated) && is_array($validated['cover_config_json'])) {
            $existingCoverCfg = is_array($report->cover_config_json) ? $report->cover_config_json : [];
            $incomingCoverCfg = $validated['cover_config_json'];
            // Preserve server-managed photo_path unless explicitly cleared
            if (! array_key_exists('photo_path', $incomingCoverCfg) && array_key_exists('photo_path', $existingCoverCfg)) {
                $incomingCoverCfg['photo_path'] = $existingCoverCfg['photo_path'];
            }
            $updatePayload['cover_config_json'] = array_merge($existingCoverCfg, $incomingCoverCfg);
        }

        if (array_key_exists('lampiran_config_json', $validated) && is_array($validated['lampiran_config_json'])) {
            $updatePayload['lampiran_config_json'] = $report->resolvedLampiranConfig($validated['lampiran_config_json']);
        }

        if (array_key_exists('sections_json', $validated) && is_array($validated['sections_json'])) {
            $existing = is_array($report->sections_json) ? $report->sections_json : [];
            foreach (PbdReport::SECTION_KEYS as $key) {
                if (array_key_exists($key, $validated['sections_json']) && is_array($validated['sections_json'][$key])) {
                    $existing[$key] = $validated['sections_json'][$key];
                }
            }
            $updatePayload['sections_json'] = $existing;
        }

        $report->fill($updatePayload)->save();

        $msg = 'Perubahan laporan PBD, RKJM & RKTS berhasil disimpan.';
        if ($this->wantsJsonOnly($request)) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'report' => $report->fresh(),
            ]);
        }

        return back()->with('success', $msg);
    }

    public function uploadCoverImage(Request $request, PbdPlan $plan, string $docType): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen PBD berstatus Final dan terkunci. Ubah status ke Draft untuk melakukan perubahan.',
            ], 422);
        }

        $docType = strtolower(trim($docType));
        if (! in_array($docType, PbdReport::VALID_DOC_TYPES, true)) {
            abort(404);
        }

        $request->validate([
            'image' => 'required|file|mimes:png,jpg,jpeg|max:12288',
        ]);

        $report = $this->getOrCreateReport($plan);
        $images = is_array($report->cover_images_json) ? $report->cover_images_json : [];
        $oldPath = is_string($images[$docType] ?? null) ? $images[$docType] : null;
        $ext = strtolower($request->file('image')->getClientOriginalExtension() ?: 'png');
        $targetFilename = "plan_{$plan->id}_{$docType}.{$ext}";
        $storedPath = Storage::disk('local')->putFileAs('pbd-covers', $request->file('image'), $targetFilename);

        if ($oldPath && $oldPath !== $storedPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $images[$docType] = $storedPath;
        $report->fill([
            'cover_images_json' => $images,
            'updated_by' => $request->user()?->id,
        ])->save();

        return response()->json([
            'success' => true,
            'doc_type' => $docType,
            'message' => 'Cover '.strtoupper($docType).' berhasil dirender dan disimpan.',
            'report' => $report->fresh(),
        ]);
    }

    public function uploadCoverPhoto(Request $request, PbdPlan $plan): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen PBD berstatus Final dan terkunci. Ubah status ke Draft untuk melakukan perubahan.',
            ], 422);
        }

        $request->validate([
            'photo' => 'required|image|mimes:png,jpg,jpeg,webp|max:8192',
        ]);

        $report = $this->getOrCreateReport($plan);
        $coverCfg = is_array($report->cover_config_json) ? $report->cover_config_json : [];
        $oldPath = is_string($coverCfg['photo_path'] ?? null) ? $coverCfg['photo_path'] : null;

        $file = $request->file('photo');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $storedPath = Storage::disk('local')->putFileAs('pbd-covers', $file, "photo_plan_{$plan->id}.{$ext}");

        if ($oldPath && $oldPath !== $storedPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $coverCfg['photo_path'] = $storedPath;
        $coverCfg['show_foto_sekolah'] = true;

        $report->fill([
            'cover_config_json' => $coverCfg,
            'updated_by' => $request->user()?->id,
        ])->save();

        $bytes = Storage::disk('local')->get($storedPath);
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response()->json([
            'success' => true,
            'message' => 'Foto sekolah untuk cover berhasil diunggah.',
            'photo_data_uri' => "data:{$mime};base64,".base64_encode($bytes),
            'report' => $report->fresh(),
        ]);
    }

    public function deleteCoverPhoto(Request $request, PbdPlan $plan): JsonResponse
    {
        if ($plan->isFinal()) {
            return response()->json([
                'success' => false,
                'message' => 'Dokumen PBD berstatus Final dan terkunci. Ubah status ke Draft untuk melakukan perubahan.',
            ], 422);
        }

        $report = $this->getOrCreateReport($plan);
        $coverCfg = is_array($report->cover_config_json) ? $report->cover_config_json : [];
        $oldPath = is_string($coverCfg['photo_path'] ?? null) ? $coverCfg['photo_path'] : null;
        if ($oldPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        $coverCfg['photo_path'] = null;
        $report->fill([
            'cover_config_json' => $coverCfg,
            'updated_by' => $request->user()?->id,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Foto cover kustom berhasil dihapus.',
            'report' => $report->fresh(),
        ]);
    }

    public function export(Request $request, PbdPlan $plan, string $docType, string $format)
    {
        $docType = strtolower(trim($docType));
        $format = strtolower(trim($format));

        if (! in_array($docType, PbdReport::VALID_DOC_TYPES, true) || ! in_array($format, ['docx', 'pdf'], true)) {
            abort(404);
        }

        $paired = $this->pairingService->pair($plan);
        if (! $paired['readiness']['can_generate']) {
            return response()->json([
                'success' => false,
                'message' => 'Prasyarat belum lengkap: '.implode(', ', $paired['readiness']['missing_requirements']).'.',
            ], 422);
        }

        $report = $plan->report;
        if (! $report) {
            $report = new PbdReport([
                'pbd_plan_id' => $plan->id,
                'generation_mode' => PbdReport::MODE_TEMPLATE,
                'tahun_rkjm_mulai' => $plan->tahun_perencanaan,
                'tahun_rkjm_selesai' => $plan->tahun_perencanaan + 3,
                'tahun_ajaran_label' => ($plan->tahun_perencanaan - 1).'/'.$plan->tahun_perencanaan.' – '.$plan->tahun_perencanaan.'/'.($plan->tahun_perencanaan + 1),
                'lampiran_config_json' => PbdReport::DEFAULT_LAMPIRAN_CONFIG,
                'sections_json' => $this->templateBuilder->buildAll($plan, $paired),
            ]);
        } elseif (empty($report->sections_json)) {
            $report = clone $report;
            $report->sections_json = $this->templateBuilder->buildAll($plan, $paired);
        }

        // Optional lampiran override query param for PBD export (e.g. ?lampiran=1,2,3,4)
        $lampiranOverride = null;
        if ($request->filled('lampiran')) {
            $selected = array_map('trim', explode(',', (string) $request->query('lampiran')));
            $lampiranOverride = [];
            for ($i = 1; $i <= 6; $i++) {
                $lampiranOverride["lampiran_{$i}"] = in_array((string) $i, $selected, true)
                    || in_array("lampiran_{$i}", $selected, true);
            }
        }

        if ($format === 'pdf') {
            return $this->pdfRenderer->render($plan, $report, $paired, $docType, $lampiranOverride);
        }

        $docxPath = $this->docxBuilder->build($plan, $report, $paired, $docType, $lampiranOverride);
        $downloadName = sprintf('Laporan_%s_%d.docx', strtoupper($docType), $plan->tahun_perencanaan);

        return response()->download($docxPath, $downloadName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    private function getOrCreateReport(PbdPlan $plan): PbdReport
    {
        return PbdReport::firstOrCreate(
            ['pbd_plan_id' => $plan->id],
            [
                'generation_mode' => PbdReport::MODE_TEMPLATE,
                'tahun_rkjm_mulai' => $plan->tahun_perencanaan,
                'tahun_rkjm_selesai' => $plan->tahun_perencanaan + 3,
                'tahun_ajaran_label' => ($plan->tahun_perencanaan - 1).'/'.$plan->tahun_perencanaan.' – '.$plan->tahun_perencanaan.'/'.($plan->tahun_perencanaan + 1),
                'lampiran_config_json' => PbdReport::DEFAULT_LAMPIRAN_CONFIG,
                'ai_generated_sections' => [],
            ]
        );
    }

    private function missingPrerequisitesResponse(Request $request, array $missing): JsonResponse|RedirectResponse
    {
        $msg = 'Lengkapi prasyarat terlebih dahulu sebelum menyusun laporan: '.implode(', ', $missing).'.';
        if ($this->wantsJsonOnly($request)) {
            return response()->json([
                'success' => false,
                'message' => $msg,
                'missing_requirements' => $missing,
            ], 422);
        }

        return back()->with('error', $msg);
    }

    private function lockedPlanResponse(Request $request): JsonResponse|RedirectResponse
    {
        $msg = 'Dokumen PBD berstatus Final dan terkunci. Ubah status ke Draft untuk melakukan perubahan.';
        if ($this->wantsJsonOnly($request)) {
            return response()->json(['success' => false, 'message' => $msg], 422);
        }

        return back()->with('error', $msg);
    }

    private function wantsJsonOnly(Request $request): bool
    {
        return ! $request->header('X-Inertia') && $request->expectsJson();
    }
}
