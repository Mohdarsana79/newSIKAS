<?php

namespace App\Http\Controllers;

use App\Models\Penganggaran;
use App\Models\SekolahProfile;
use App\Services\ExternalStorageService;
use App\Services\ImageOptimizationService;
use App\Support\PdfHtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SekolahProfileController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // Get the single profile
        $sekolah = SekolahProfile::first();
        $licensedNpsn = (string) config('license.npsn_code', '');

        return Inertia::render('DataMaster/SekolahProfile/Index', [
            'sekolah' => $sekolah,
            'licensedNpsn' => $licensedNpsn,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // Validate
        $request->validate([
            'nama_sekolah' => 'required|string|max:255',
            'npsn' => $this->npsnValidationRules(),
            'status_sekolah' => 'required|string',
            'jenjang_sekolah' => 'required|string',
            'kelurahan_desa' => 'required|string',
            'kecamatan' => 'required|string',
            'kabupaten_kota' => 'required|string',
            'provinsi' => 'required|string',
            'alamat' => 'required|string',
        ], [
            'npsn.in' => 'NPSN harus sesuai dengan lisensi resmi aplikasi yang terdaftar.',
        ]);

        // Create
        $sekolah = SekolahProfile::create($request->all());

        // Fill missing foreign keys for penganggarans
        Penganggaran::whereNull('sekolah_id')->update(['sekolah_id' => $sekolah->id]);

        return redirect()->back()->with('success', 'Data Sekolah berhasil disimpan.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $sekolah = SekolahProfile::findOrFail($id);

        $request->validate([
            'nama_sekolah' => 'required|string|max:255',
            'npsn' => $this->npsnValidationRules($id),
            'status_sekolah' => 'required|string',
            'jenjang_sekolah' => 'required|string',
            'kelurahan_desa' => 'required|string',
            'kecamatan' => 'required|string',
            'kabupaten_kota' => 'required|string',
            'provinsi' => 'required|string',
            'alamat' => 'required|string',
        ], [
            'npsn.in' => 'NPSN harus sesuai dengan lisensi resmi aplikasi yang terdaftar.',
        ]);

        $sekolah->update($request->all());

        // Also fix any penganggarans that might have null sekola_id
        Penganggaran::whereNull('sekolah_id')->update(['sekolah_id' => $sekolah->id]);

        return redirect()->back()->with('success', 'Data Sekolah berhasil diperbarui.');
    }

    /**
     * Build NPSN validation rules respecting LICENSE_ENABLED mode.
     *
     * @return array<int, mixed>
     */
    protected function npsnValidationRules(?string $ignoreId = null): array
    {
        $rules = ['required', 'string', 'max:20'];
        if ($ignoreId !== null) {
            $rules[] = 'unique:sekolahs,npsn,'.$ignoreId;
        }
        if (config('license.enabled', true)) {
            $rules[] = Rule::in([(string) config('license.npsn_code', '')]);
        }

        return $rules;
    }

    /**
     * Serve uploaded/generated Kop Surat and school logo images directly from public disk
     * so previews remain functional even if public/storage symlink is missing or broken on Windows/Laragon.
     */
    public function serveKopMedia(string $filename)
    {
        $cleanName = basename($filename);
        if ($cleanName === '' || $cleanName !== $filename || ! preg_match('/^[A-Za-z0-9._-]+$/', $cleanName)) {
            abort(404);
        }

        $relativePath = 'kop_surat/'.$cleanName;
        $fullPath = app(ExternalStorageService::class)->resolveReadPath(
            ExternalStorageService::VISIBILITY_PUBLIC,
            $relativePath,
        );

        if ($fullPath === null || ! is_file($fullPath) || ! is_readable($fullPath)) {
            abort(404);
        }

        $mime = @mime_content_type($fullPath) ?: 'application/octet-stream';
        if (! str_starts_with($mime, 'image/')) {
            abort(404);
        }

        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($mime === 'image/svg+xml') {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return response()->file($fullPath, $headers);
    }

    /**
     * Upload Kop Surat (Gambar)
     */
    public function uploadKop(Request $request, string $id)
    {
        $validated = $request->validate([
            'kop_surat' => 'required|image|mimes:jpeg,png,jpg,webp,gif|max:4096',
            'kop_border_upload' => ['nullable', Rule::in(SekolahProfile::VALID_KOP_BORDERS)],
        ], [
            'kop_surat.required' => 'Pilih file gambar kop sekolah terlebih dahulu.',
            'kop_surat.image' => 'Berkas harus berupa gambar (PNG, JPG, JPEG, WEBP).',
            'kop_surat.max' => 'Ukuran gambar kop maksimal 4 MB.',
            'kop_border_upload.in' => 'Pilihan garis pembatas kop tidak valid.',
        ]);

        $sekolah = SekolahProfile::findOrFail($id);

        if ($request->hasFile('kop_surat')) {
            // Simpan file baru terlebih dahulu agar file lama tidak hilang bila penyimpanan eksternal sedang tidak siap
            $optimized = app(ImageOptimizationService::class)->storeWithPreset(
                $request->file('kop_surat'),
                'kop_surat',
                'public',
                ImageOptimizationService::PRESET_KOP_AND_LOGO,
            );
            $path = $optimized['path'];

            $oldUpload = $sekolah->kop_surat_upload;
            if ($oldUpload && $oldUpload !== $path && $oldUpload !== $sekolah->kop_surat_builder) {
                $this->deleteStoredKopFile($oldUpload);
            }

            $updatePayload = [
                'kop_surat_upload' => $path,
                'kop_surat' => $path,
                'kop_jenis' => 'upload',
            ];

            if (! empty($validated['kop_border_upload'])) {
                $updatePayload['kop_border_upload'] = $validated['kop_border_upload'];
            }

            $sekolah->update($updatePayload);
        }

        return redirect()->back()->with('success', 'Gambar Kop Sekolah berhasil diunggah dan diaktifkan.');
    }

    /**
     * Update border style specifically for uploaded Kop Surat image without requiring re-upload.
     */
    public function updateKopBorderUpload(Request $request, string $id)
    {
        $validated = $request->validate([
            'kop_border_upload' => ['required', Rule::in(SekolahProfile::VALID_KOP_BORDERS)],
        ], [
            'kop_border_upload.required' => 'Pilih gaya garis pembatas kop terlebih dahulu.',
            'kop_border_upload.in' => 'Pilihan garis pembatas kop tidak valid.',
        ]);

        $sekolah = SekolahProfile::findOrFail($id);
        $sekolah->update([
            'kop_border_upload' => $validated['kop_border_upload'],
        ]);

        $message = 'Pengaturan garis pembatas gambar kop surat berhasil disimpan.';
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'kop_border_upload' => $sekolah->kop_border_upload,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Save Kop Surat from Builder (Tiptap + Logos + Generated Image)
     */
    public function saveBuilderKop(Request $request, string $id)
    {
        $request->validate([
            'generated_kop' => 'required|file|mimes:png,jpg,jpeg|max:10240',
            'logo_daerah' => 'nullable|file|mimes:png,jpg,jpeg,svg|max:4096',
            'logo_sekolah' => 'nullable|file|mimes:png,jpg,jpeg,svg|max:4096',
            'kop_mode' => 'required|in:1_logo,2_logo',
            'kop_border' => 'required|in:double,single,none',
            'kop_teks_html' => 'required|string',
        ]);

        foreach (['logo_daerah', 'logo_sekolah'] as $svgField) {
            if (! $request->hasFile($svgField)) {
                continue;
            }

            $file = $request->file($svgField);
            $ext = strtolower((string) $file->getClientOriginalExtension());
            $mime = strtolower((string) ($file->getMimeType() ?? ''));

            if ($ext === 'svg' || str_contains($mime, 'svg')) {
                $realPath = $file?->isValid() ? $file->getRealPath() : false;
                $svgContent = is_string($realPath) && $realPath !== '' ? @file_get_contents($realPath) : false;
                if (! is_string($svgContent) || ! PdfHtmlSanitizer::isSafeSvgContent($svgContent)) {
                    throw ValidationException::withMessages([
                        $svgField => 'File SVG mengandung elemen atau skrip berbahaya yang tidak diizinkan. Gunakan PNG/JPG atau SVG yang bersih.',
                    ]);
                }
            }
        }

        $sanitizedKopHtml = PdfHtmlSanitizer::sanitizeKopHtml((string) $request->kop_teks_html);
        if ($sanitizedKopHtml === '') {
            return redirect()->back()->withErrors([
                'kop_teks_html' => 'Teks kop surat tidak boleh kosong.',
            ]);
        }

        $sekolah = SekolahProfile::findOrFail($id);

        $updateData = [
            'kop_mode' => $request->kop_mode,
            'kop_border' => $request->kop_border,
            'kop_teks_html' => $sanitizedKopHtml,
            'kop_jenis' => 'builder',
        ];

        $imageOptimizer = app(ImageOptimizationService::class);
        $externalStorage = app(ExternalStorageService::class);

        // 1. Handle Logo Daerah
        if ($request->hasFile('logo_daerah')) {
            $newLogoDaerah = $imageOptimizer->storeWithPreset(
                $request->file('logo_daerah'),
                'kop_surat',
                'public',
                ImageOptimizationService::PRESET_KOP_AND_LOGO,
            )['path'];
            if ($sekolah->logo_daerah && $sekolah->logo_daerah !== $newLogoDaerah) {
                $externalStorage->delete(ExternalStorageService::VISIBILITY_PUBLIC, $sekolah->logo_daerah);
            }
            $updateData['logo_daerah'] = $newLogoDaerah;
        } elseif ($request->boolean('remove_logo_daerah')) {
            if ($sekolah->logo_daerah) {
                $externalStorage->delete(ExternalStorageService::VISIBILITY_PUBLIC, $sekolah->logo_daerah);
            }
            $updateData['logo_daerah'] = null;
        }

        // 2. Handle Logo Sekolah
        if ($request->hasFile('logo_sekolah')) {
            $newLogoSekolah = $imageOptimizer->storeWithPreset(
                $request->file('logo_sekolah'),
                'kop_surat',
                'public',
                ImageOptimizationService::PRESET_KOP_AND_LOGO,
            )['path'];
            if ($sekolah->logo_sekolah && $sekolah->logo_sekolah !== $newLogoSekolah) {
                $externalStorage->delete(ExternalStorageService::VISIBILITY_PUBLIC, $sekolah->logo_sekolah);
            }
            $updateData['logo_sekolah'] = $newLogoSekolah;
        } elseif ($request->boolean('remove_logo_sekolah')) {
            if ($sekolah->logo_sekolah) {
                $externalStorage->delete(ExternalStorageService::VISIBILITY_PUBLIC, $sekolah->logo_sekolah);
            }
            $updateData['logo_sekolah'] = null;
        }

        // 3. Handle Generated Kop (High-Res Merged PNG) — jangan hapus kop_surat_upload!
        if ($request->hasFile('generated_kop')) {
            $builderPath = $imageOptimizer->storeWithPreset(
                $request->file('generated_kop'),
                'kop_surat',
                'public',
                ImageOptimizationService::PRESET_KOP_AND_LOGO,
            )['path'];
            $oldBuilder = $sekolah->kop_surat_builder;
            if ($oldBuilder && $oldBuilder !== $builderPath && $oldBuilder !== $sekolah->kop_surat_upload) {
                $this->deleteStoredKopFile($oldBuilder);
            }
            $updateData['kop_surat_builder'] = $builderPath;
            $updateData['kop_surat'] = $builderPath;
        }

        // 4. Handle Kop Dokumen settings if provided
        if ($request->has('kop_dokumen')) {
            $kopDokumen = $request->input('kop_dokumen');
            if (is_string($kopDokumen)) {
                $kopDokumen = json_decode($kopDokumen, true);
            }
            if (is_array($kopDokumen)) {
                $updateData['kop_dokumen'] = $kopDokumen;
            }
        }

        $sekolah->update($updateData);

        return redirect()->back()->with('success', 'Kop Surat Builder berhasil disimpan dan diaktifkan.');
    }

    /**
     * Switch active Kop Surat mode between 'upload' (Gambar Kop) and 'builder' (Kop Surat Builder).
     */
    public function updateKopJenis(Request $request, string $id)
    {
        $validated = $request->validate([
            'kop_jenis' => 'required|in:upload,builder',
        ]);

        $sekolah = SekolahProfile::findOrFail($id);
        $targetJenis = $validated['kop_jenis'];

        if ($targetJenis === 'upload') {
            $uploadPath = $sekolah->kop_surat_upload;
            if (empty($uploadPath)) {
                $msg = 'Belum ada gambar kop sekolah yang diunggah. Silakan unggah gambar kop terlebih dahulu.';
                if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }

                return redirect()->back()->with('error', $msg);
            }

            $sekolah->update([
                'kop_jenis' => 'upload',
                'kop_surat' => $uploadPath,
            ]);
        } else {
            $hasBuilder = ! empty($sekolah->kop_surat_builder) || ! empty($sekolah->kop_teks_html);
            if (! $hasBuilder) {
                $msg = 'Belum ada desain Kop Surat Builder yang tersimpan. Silakan simpan desain pada tab Kop Surat Builder terlebih dahulu.';
                if ($request->wantsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['success' => false, 'message' => $msg], 422);
                }

                return redirect()->back()->with('error', $msg);
            }

            $sekolah->update([
                'kop_jenis' => 'builder',
                'kop_surat' => $sekolah->kop_surat_builder ?: $sekolah->kop_surat,
            ]);
        }

        $label = $targetJenis === 'upload' ? 'Gambar Kop Sekolah (Upload)' : 'Kop Surat Builder';
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => "Mode kop surat berhasil diubah ke {$label}.",
                'kop_jenis' => $sekolah->kop_jenis,
                'kop_surat' => $sekolah->kop_surat,
            ]);
        }

        return redirect()->back()->with('success', "Mode kop surat berhasil diubah ke {$label}.");
    }

    /**
     * Update Kop Surat Document Selection Options
     */
    public function updateKopDokumen(Request $request, string $id)
    {
        $request->validate([
            'kop_dokumen' => 'nullable',
        ]);

        $sekolah = SekolahProfile::findOrFail($id);
        $kopDokumen = $request->input('kop_dokumen');
        if (is_string($kopDokumen)) {
            $kopDokumen = json_decode($kopDokumen, true);
        }

        $sekolah->update([
            'kop_dokumen' => is_array($kopDokumen) ? $kopDokumen : [],
        ]);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => 'Pengaturan penggunaan kop surat pada dokumen berhasil disimpan.',
                'kop_dokumen' => $sekolah->kop_dokumen,
            ]);
        }

        return redirect()->back()->with('success', 'Pengaturan penggunaan kop surat pada dokumen berhasil disimpan.');
    }

    /**
     * Delete Kop Surat (supports scope: 'upload' | 'builder' | 'all')
     */
    public function destroyKop(Request $request, string $id)
    {
        $sekolah = SekolahProfile::findOrFail($id);
        $scope = strtolower(trim((string) $request->input('scope', 'all')));

        if ($scope === 'upload') {
            if ($sekolah->kop_surat_upload && $sekolah->kop_surat_upload !== $sekolah->kop_surat_builder) {
                $this->deleteStoredKopFile($sekolah->kop_surat_upload);
            }
            $fallbackHasBuilder = ! empty($sekolah->kop_surat_builder) || ! empty($sekolah->kop_teks_html);
            $sekolah->update([
                'kop_surat_upload' => null,
                'kop_surat' => $fallbackHasBuilder ? $sekolah->kop_surat_builder : null,
                'kop_jenis' => $fallbackHasBuilder ? 'builder' : 'upload',
            ]);

            return redirect()->back()->with('success', 'Gambar Kop Sekolah berhasil dihapus.');
        }

        if ($scope === 'builder') {
            if ($sekolah->kop_surat_builder && $sekolah->kop_surat_builder !== $sekolah->kop_surat_upload) {
                $this->deleteStoredKopFile($sekolah->kop_surat_builder);
            }
            $fallbackHasUpload = ! empty($sekolah->kop_surat_upload);
            $sekolah->update([
                'kop_surat_builder' => null,
                'kop_teks_html' => null,
                'kop_surat' => $fallbackHasUpload ? $sekolah->kop_surat_upload : null,
                'kop_jenis' => $fallbackHasUpload ? 'upload' : 'builder',
            ]);

            return redirect()->back()->with('success', 'Desain Kop Surat Builder berhasil dihapus.');
        }

        // Default: hapus kop aktif (atau keduanya jika tidak ada kop lain)
        $activeJenis = $sekolah->resolveActiveKopJenis();
        if ($activeJenis === 'upload' && ! empty($sekolah->kop_surat_upload)) {
            if ($sekolah->kop_surat_upload !== $sekolah->kop_surat_builder) {
                $this->deleteStoredKopFile($sekolah->kop_surat_upload);
            }
            $fallbackHasBuilder = ! empty($sekolah->kop_surat_builder) || ! empty($sekolah->kop_teks_html);
            $sekolah->update([
                'kop_surat_upload' => null,
                'kop_surat' => $fallbackHasBuilder ? $sekolah->kop_surat_builder : null,
                'kop_jenis' => $fallbackHasBuilder ? 'builder' : 'upload',
            ]);
        } else {
            if ($sekolah->kop_surat_builder && $sekolah->kop_surat_builder !== $sekolah->kop_surat_upload) {
                $this->deleteStoredKopFile($sekolah->kop_surat_builder);
            }
            if ($sekolah->kop_surat && $sekolah->kop_surat !== $sekolah->kop_surat_upload) {
                $this->deleteStoredKopFile($sekolah->kop_surat);
            }
            $fallbackHasUpload = ! empty($sekolah->kop_surat_upload);
            $sekolah->update([
                'kop_surat_builder' => null,
                'kop_teks_html' => null,
                'kop_surat' => $fallbackHasUpload ? $sekolah->kop_surat_upload : null,
                'kop_jenis' => $fallbackHasUpload ? 'upload' : 'builder',
            ]);
        }

        return redirect()->back()->with('success', 'Kop Surat berhasil dihapus.');
    }

    private function deleteStoredKopFile(?string $path): void
    {
        if (! is_string($path) || trim($path) === '') {
            return;
        }
        $externalStorage = app(ExternalStorageService::class);
        $externalStorage->delete(ExternalStorageService::VISIBILITY_PUBLIC, $path);
        $externalStorage->delete(ExternalStorageService::VISIBILITY_PRIVATE, $path);
    }
}
