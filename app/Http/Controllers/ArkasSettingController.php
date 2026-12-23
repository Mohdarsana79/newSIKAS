<?php

namespace App\Http\Controllers;

use App\Services\ArkasAgentScriptGenerator;
use App\Services\ArkasChunkUploadService;
use App\Services\ArkasEngineService;
use App\Services\ArkasStateStore;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ArkasSettingController extends Controller
{
    /**
     * Mengambil path, mode aktif, status sumber database ARKAS, metadata upload & status Agent Sync.
     */
    public function getPath(
        ArkasEngineService $arkasEngine,
        ArkasStateStore $stateStore,
        ArkasChunkUploadService $chunkService
    ): JsonResponse {
        $resolved = $arkasEngine->resolveDatabaseSource();
        $uploadedPath = $arkasEngine->getUploadedDbPath();
        $meta = $this->uploadedFileMetadata($uploadedPath);
        $lastUpload = $stateStore->getLastUpload();
        $helperBinaryPath = (string) config('arkas.helper_binary_path', storage_path('app/arkas_helper/SIKAS-ARKAS-Helper.exe'));
        $helperMeta = $this->helperBinaryMetadata($helperBinaryPath);

        return response()->json([
            'path' => (string) config('arkas.db_path', ''),
            'active_mode' => $resolved['active_mode'],
            'active_path' => $resolved['path'],
            'source' => $resolved['source'],
            'exists' => $resolved['exists'],
            'uploaded_exists' => $meta['exists'],
            'uploaded_at' => $lastUpload['uploaded_at'] ?? $meta['uploaded_at'],
            'uploaded_size' => $meta['uploaded_size'],
            'last_upload' => $meta['exists'] ? $lastUpload : null,
            'agent' => $stateStore->getAgentSummary(),
            'helper' => $helperMeta,
            'max_upload_mb' => $chunkService->getMaxUploadMb(),
            'chunk_size_mb' => $chunkService->getChunkSizeMb(),
        ]);
    }

    /**
     * Mengubah mode aktif sumber database ARKAS secara eksplisit ('local' atau 'online').
     */
    public function setMode(
        Request $request,
        ArkasEngineService $arkasEngine,
        ArkasStateStore $stateStore
    ): JsonResponse {
        $validated = $request->validate([
            'mode' => ['required', 'in:local,online'],
        ]);

        $mode = $stateStore->setActiveMode((string) $validated['mode']);
        $resolved = $arkasEngine->resolveDatabaseSource();

        return response()->json([
            'status' => 'success',
            'message' => $mode === ArkasStateStore::MODE_ONLINE
                ? 'Mode Online / VPS berhasil diaktifkan.'
                : 'Mode PC Lokal berhasil diaktifkan.',
            'active_mode' => $mode,
            'source' => $resolved['source'],
            'exists' => $resolved['exists'],
            'active_path' => $resolved['path'],
        ]);
    }

    /**
     * Menyimpan path arkas lokal ke .env, mengaktifkan Mode PC Lokal (default), dan menyinkronkan config cache bila aktif.
     */
    public function savePath(
        Request $request,
        ArkasEngineService $arkasEngine,
        ArkasStateStore $stateStore
    ): JsonResponse {
        $request->validate([
            'path' => 'nullable|string',
            'activate_local' => 'nullable|boolean',
        ]);

        $path = $arkasEngine->normalizePath($request->input('path', ''));
        $activateLocal = $request->boolean('activate_local', true);

        try {
            $this->updateDotEnv('ARKAS_DB_PATH', $path);
            Config::set('arkas.db_path', $path);

            if (app()->configurationIsCached()) {
                Artisan::call('config:clear');
            }

            if ($activateLocal) {
                $stateStore->setActiveMode(ArkasStateStore::MODE_LOCAL);
            }

            $resolved = $arkasEngine->resolveDatabaseSource();

            return response()->json([
                'status' => 'success',
                'message' => $activateLocal
                    ? 'Mode PC Lokal diaktifkan & path Arkas berhasil diperbarui.'
                    : 'Path Arkas berhasil diperbarui.',
                'path' => $path,
                'active_mode' => $resolved['active_mode'],
                'source' => $resolved['source'],
                'exists' => $resolved['exists'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui file konfigurasi: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Inisialisasi sesi unggah chunked arkas.db dari browser.
     */
    public function uploadInit(Request $request, ArkasChunkUploadService $chunkService): JsonResponse
    {
        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'total_size' => ['required', 'integer', 'min:1'],
            'chunk_size' => ['required', 'integer', 'min:65536'],
            'total_chunks' => ['required', 'integer', 'min:1'],
            'sha256' => ['nullable', 'string', 'size:64'],
        ]);

        $result = $chunkService->initUpload($validated);

        return response()->json($result, (int) ($result['http_status'] ?? 200));
    }

    /**
     * Menerima satu potongan (chunk) arkas.db dari browser.
     */
    public function uploadChunk(Request $request, ArkasChunkUploadService $chunkService): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:64'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file'],
        ]);

        $result = $chunkService->storeChunk(
            (string) $validated['upload_id'],
            (int) $validated['chunk_index'],
            $request->file('chunk')
        );

        return response()->json($result, (int) ($result['http_status'] ?? 200));
    }

    /**
     * Menggabungkan seluruh potongan dan memverifikasi arkas.db dari browser.
     */
    public function uploadFinalize(Request $request, ArkasChunkUploadService $chunkService): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:64'],
        ]);

        $userName = $request->user()?->name ?: ($request->user()?->username ?: 'Browser');
        $result = $chunkService->finalizeUpload((string) $validated['upload_id'], [
            'via' => 'browser',
            'device_name' => 'Browser Web',
            'uploaded_by' => $userName,
        ]);

        return response()->json($result, (int) ($result['http_status'] ?? 200));
    }

    /**
     * Legacy single-request upload arkas.db (dipertahankan untuk backward-compatibility).
     */
    public function uploadDb(
        Request $request,
        ArkasEngineService $arkasEngine,
        ArkasStateStore $stateStore
    ): JsonResponse {
        $maxKb = max(1, (int) config('arkas.max_upload_mb', 500)) * 1024;

        $request->validate([
            'arkas_db' => ['required', 'file', 'max:'.$maxKb],
        ], [
            'arkas_db.required' => 'Pilih file arkas.db terlebih dahulu.',
            'arkas_db.max' => 'Ukuran file melebihi batas maksimal ('.config('arkas.max_upload_mb', 500).' MB).',
        ]);

        $uploadedFile = $request->file('arkas_db');
        $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
        if (! in_array($ext, ['db', 'sqlite', 'sqlite3'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Format file tidak valid. Harap unggah file database ARKAS (.db).',
            ], 422);
        }

        $tempDir = storage_path('app/temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $tempFileName = 'arkas_upload_'.Str::random(12).'.db';
        $tempPath = $tempDir.DIRECTORY_SEPARATOR.$tempFileName;

        try {
            $uploadedFile->move($tempDir, $tempFileName);

            $verification = $arkasEngine->verifyDatabaseFile($tempPath);
            if (! $verification['valid']) {
                @unlink($tempPath);

                return response()->json([
                    'status' => 'error',
                    'message' => $verification['message'] ?? 'File arkas.db tidak valid atau gagal didekripsi.',
                ], 422);
            }

            $destinationPath = $arkasEngine->getUploadedDbPath();
            $destinationDir = dirname($destinationPath);
            if (! is_dir($destinationDir)) {
                @mkdir($destinationDir, 0755, true);
            }

            if (is_file($destinationPath)) {
                @unlink($destinationPath);
            }

            if (! @rename($tempPath, $destinationPath)) {
                if (! @copy($tempPath, $destinationPath)) {
                    @unlink($tempPath);

                    return response()->json([
                        'status' => 'error',
                        'message' => 'Gagal menyimpan file arkas.db ke direktori penyimpanan server.',
                    ], 500);
                }
                @unlink($tempPath);
            }

            $sha256 = strtolower((string) hash_file('sha256', $destinationPath));
            $userName = $request->user()?->name ?: ($request->user()?->username ?: 'Browser');
            $stateStore->recordUpload([
                'uploaded_at' => Carbon::now()->toIso8601String(),
                'size_bytes' => (int) filesize($destinationPath),
                'sha256' => $sha256,
                'via' => 'browser',
                'device_name' => 'Browser Web',
                'uploaded_by' => $userName,
                'years' => $verification['years'] ?? [],
            ]);

            $meta = $this->uploadedFileMetadata($destinationPath);

            return response()->json([
                'status' => 'success',
                'message' => 'Database arkas.db berhasil diunggah dan diverifikasi.',
                'years' => $verification['years'] ?? [],
                'active_mode' => $stateStore->getActiveMode(),
                'uploaded_exists' => $meta['exists'],
                'uploaded_at' => $meta['uploaded_at'],
                'uploaded_size' => $meta['uploaded_size'],
            ]);
        } catch (\Throwable $e) {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses file arkas.db: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Menghapus file arkas.db hasil unggahan di server.
     */
    public function removeUploadedDb(ArkasEngineService $arkasEngine, ArkasStateStore $stateStore): JsonResponse
    {
        $uploadedPath = $arkasEngine->getUploadedDbPath();

        if ($uploadedPath !== '' && is_file($uploadedPath)) {
            if (! @unlink($uploadedPath)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Gagal menghapus file arkas.db di server.',
                ], 500);
            }
        }

        $stateStore->clearLastUpload();

        return response()->json([
            'status' => 'success',
            'message' => 'File unggahan arkas.db di server berhasil dihapus.',
            'uploaded_exists' => false,
        ]);
    }

    /**
     * Mengatur atau memperbarui PIN Sinkronisasi (4-6 digit angka) untuk Agent Tool.
     */
    public function saveAgentPin(Request $request, ArkasStateStore $stateStore): JsonResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'regex:/^\d{4,6}$/'],
        ], [
            'pin.required' => 'PIN Sinkronisasi wajib diisi.',
            'pin.regex' => 'PIN Sinkronisasi harus terdiri dari 4 sampai 6 digit angka.',
        ]);

        $stateStore->setAgentPin((string) $validated['pin']);

        return response()->json([
            'status' => 'success',
            'message' => 'PIN Sinkronisasi Agent berhasil disimpan.',
            'agent' => $stateStore->getAgentSummary(),
        ]);
    }

    /**
     * Menghasilkan Sync Token baru (menonaktifkan file .bat lama) dan mengunduh SIKAS-Arkas-Sync.bat.
     */
    public function downloadAgentScript(
        Request $request,
        ArkasStateStore $stateStore,
        ArkasChunkUploadService $chunkService,
        ArkasAgentScriptGenerator $generator
    ): Response|JsonResponse {
        if (! $stateStore->hasAgentPin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Atur PIN Sinkronisasi (4-6 digit) terlebih dahulu sebelum mengunduh Agent Tool.',
            ], 422);
        }

        $plainToken = $stateStore->rotateAgentToken();
        $serverBaseUrl = $request->getSchemeAndHttpHost();
        $script = $generator->generateBatScript($serverBaseUrl, $plainToken, $chunkService->getChunkSizeMb());

        return response($script, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="SIKAS-Arkas-Sync.bat"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Mencabut Sync Token Agent seketika sehingga file .bat lama tidak lagi dapat mengakses server.
     */
    public function revokeAgentToken(ArkasStateStore $stateStore): JsonResponse
    {
        $stateStore->revokeAgentToken();

        return response()->json([
            'status' => 'success',
            'message' => 'Akses Agent Sync berhasil dicabut. File SIKAS-Arkas-Sync.bat sebelumnya tidak lagi berlaku.',
            'agent' => $stateStore->getAgentSummary(),
        ]);
    }

    /**
     * Mengunduh file portable SIKAS-ARKAS-Helper.exe jika tersedia di server.
     */
    public function downloadHelperExe(): BinaryFileResponse|JsonResponse
    {
        $binaryPath = (string) config('arkas.helper_binary_path', storage_path('app/arkas_helper/SIKAS-ARKAS-Helper.exe'));

        if ($binaryPath === '' || ! is_file($binaryPath)) {
            return response()->json([
                'status' => 'error',
                'message' => 'File SIKAS-ARKAS-Helper.exe belum tersedia di server. Silakan bangun atau unggah binary helper terlebih dahulu.',
            ], 404);
        }

        return response()->download($binaryPath, 'SIKAS-ARKAS-Helper.exe', [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Membuat konten JSON konfigurasi sikas-helper.json tanpa menyertakan PIN.
     */
    private function buildHelperConfigJson(Request $request, string $plainToken): string
    {
        $payload = [
            'server_url' => rtrim($request->getSchemeAndHttpHost(), '/'),
            'sync_token' => $plainToken,
            'generated_at' => Carbon::now()->toIso8601String(),
        ];

        return (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Menghasilkan token Helper independen (tidak mematikan .bat Agent Sync) dan mengunduh sikas-helper.json tanpa PIN.
     */
    public function downloadHelperConfig(Request $request, ArkasStateStore $stateStore): Response|JsonResponse
    {
        if (! $stateStore->hasAgentPin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Atur PIN Sinkronisasi (4-6 digit) terlebih dahulu sebelum mengunduh konfigurasi Helper.',
            ], 422);
        }

        $plainToken = $stateStore->rotateHelperToken();
        $json = $this->buildHelperConfigJson($request, $plainToken);

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="sikas-helper.json"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Menghasilkan paket siap pakai ZIP berisi SIKAS-ARKAS-Helper.exe, sikas-helper.json (tanpa PIN),
     * dan panduan singkat dalam 1 kali klik unduh.
     */
    public function downloadHelperBundle(Request $request, ArkasStateStore $stateStore): BinaryFileResponse|JsonResponse
    {
        if (! $stateStore->hasAgentPin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Atur PIN Sinkronisasi (4-6 digit) terlebih dahulu sebelum mengunduh paket Helper.',
            ], 422);
        }

        $binaryPath = (string) config('arkas.helper_binary_path', storage_path('app/arkas_helper/SIKAS-ARKAS-Helper.exe'));
        if ($binaryPath === '' || ! is_file($binaryPath)) {
            return response()->json([
                'status' => 'error',
                'message' => 'File SIKAS-ARKAS-Helper.exe belum tersedia di server. Silakan bangun atau unggah binary helper terlebih dahulu.',
            ], 404);
        }

        if (! class_exists(\ZipArchive::class)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ekstensi PHP ZipArchive tidak aktif di server ini.',
            ], 500);
        }

        $plainToken = $stateStore->rotateHelperToken();
        $configJson = $this->buildHelperConfigJson($request, $plainToken);
        $panduan = implode("\r\n", [
            '=== PANDUAN SINGKAT SIKAS -> ARKAS 4 HELPER (v2.2.0 - RKAS & BKU) ===',
            '',
            'Dua cara mudah menghubungkan Helper ke SIKAS:',
            'A. Menggunakan Paket .zip ini:',
            '   1. Ekstrak seluruh isi ZIP ini ke 1 folder yang sama di komputer Windows Anda.',
            '      Pastikan SIKAS-ARKAS-Helper.exe dan sikas-helper.json tetap berdampingan.',
            '   2. Jalankan SIKAS-ARKAS-Helper.exe (URL & Token terisi otomatis), masukkan PIN.',
            'B. Menggunakan 1 File .exe saja (tanpa file .json):',
            '   1. Di web SIKAS (tab 3. Auto-Fill RKAS & BKU), klik "Buat Kode Pairing (6 Digit)".',
            '   2. Buka SIKAS-ARKAS-Helper.exe, isi URL Server, Kode Pairing (berlaku 5 menit, 1x pakai), & PIN.',
            '   3. Token disimpan terenkripsi di Windows DPAPI — besok cukup masukkan PIN saja.',
            '',
            'Fitur Utama:',
            '- Tab RKAS: Awal, Perubahan, Pergeseran (4 varian BOSP).',
            '- Tab BKU: Belanja 3 Langkah (perorangan/toko, nomor telepon, multi-item & multi-kegiatan).',
            '- Lapor Pajak: Auto-fill Tanggal Lapor & NTPN (lintas bulan & multi-NTPN pada BKU tertutup).',
            '- Tampilan Tabel 8 kolom rapi dengan navigasi keyboard & filter cepat.',
            '',
            'Catatan Keamanan:',
            '- Helper TIDAK menyentuh file arkas.db dan TIDAK pernah menekan tombol Simpan/Hapus otomatis.',
            '- PIN Sinkronisasi tidak pernah disimpan di file konfigurasi maupun log komputer.',
            '- Tekan tombol ESC kapan saja untuk menghentikan pengisian otomatis.',
            '',
        ]);

        $tempDir = storage_path('app/temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }
        $zipPath = $tempDir.'/sikas_helper_bundle_'.uniqid('', true).'.zip';

        $zip = new \ZipArchive;
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuat arsip ZIP paket Helper di server.',
            ], 500);
        }

        $zip->addFile($binaryPath, 'SIKAS-ARKAS-Helper/SIKAS-ARKAS-Helper.exe');
        $zip->addFromString('SIKAS-ARKAS-Helper/sikas-helper.json', $configJson);
        $zip->addFromString('SIKAS-ARKAS-Helper/BACA-PANDUAN.txt', $panduan);
        $zip->close();

        return response()->download($zipPath, 'SIKAS-ARKAS-Helper-Paket.zip', [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Membuat Token Helper baru, menyimpan hash SHA-256 (untuk verifikasi) dan salinan terenkripsi
     * (agar pengguna berwenang dapat menyalinnya kembali), tanpa mematikan token .bat Agent Sync.
     */
    public function generateHelperToken(ArkasStateStore $stateStore): JsonResponse
    {
        if (! $stateStore->hasAgentPin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Atur PIN Sinkronisasi (4-6 digit) terlebih dahulu sebelum membuat Token Helper.',
            ], 422);
        }

        $plainToken = $stateStore->rotateHelperToken();

        return response()->json([
            'status' => 'ok',
            'message' => 'Token Helper baru berhasil dibuat, disimpan (hash SHA-256 & terenkripsi), dan siap disalin.',
            'token' => $plainToken,
            'agent' => $stateStore->getAgentSummary(),
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Mengambil kembali Token Helper yang tersimpan terenkripsi untuk ditampilkan atau disalin oleh pengguna berwenang.
     */
    public function revealHelperToken(ArkasStateStore $stateStore): JsonResponse
    {
        if (! $stateStore->hasHelperToken()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Belum ada Token Helper aktif.',
            ], 404);
        }

        $plainToken = $stateStore->getDecryptedHelperToken();
        if ($plainToken === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token Helper lama hanya tersimpan sebagai hash. Klik "Buat Token Baru" agar token bisa disalin ulang.',
            ], 422);
        }

        return response()->json([
            'status' => 'ok',
            'token' => $plainToken,
            'agent' => $stateStore->getAgentSummary(),
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Membuat kode pairing 6 digit sekali pakai (TTL 5 menit) agar .exe standalone bisa terhubung tanpa sikas-helper.json.
     */
    public function generateHelperPairingCode(ArkasStateStore $stateStore): JsonResponse
    {
        if (! $stateStore->hasAgentPin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Atur PIN Sinkronisasi (4-6 digit) terlebih dahulu sebelum membuat Kode Pairing.',
            ], 422);
        }

        $pairing = $stateStore->issueHelperPairingCode(300);

        return response()->json([
            'status' => 'ok',
            'pairing_code' => $pairing['code'],
            'formatted_code' => $pairing['formatted_code'],
            'expires_at' => $pairing['expires_at'],
            'ttl_seconds' => $pairing['ttl_seconds'],
            'agent' => $stateStore->getAgentSummary(),
        ]);
    }

    /**
     * Mencabut token Auto-Fill Helper secara independen tanpa mematikan file .bat Agent Sync.
     */
    public function revokeHelperToken(ArkasStateStore $stateStore): JsonResponse
    {
        $stateStore->revokeHelperToken();

        return response()->json([
            'status' => 'success',
            'message' => 'Token ARKAS Auto-Fill Helper berhasil dicabut. File sikas-helper.json sebelumnya tidak lagi berlaku.',
            'agent' => $stateStore->getAgentSummary(),
        ]);
    }

    /**
     * Helper untuk memperbarui nilai di file .env secara aman.
     */
    protected function updateDotEnv(string $key, string $value): void
    {
        $envPath = app()->environmentFilePath();

        if (! File::exists($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES);
        if (! is_array($lines)) {
            return;
        }

        $keyExists = false;

        if (strpos($value, ' ') !== false) {
            $value = '"'.$value.'"';
        }

        foreach ($lines as $i => $line) {
            if (strpos($line, "{$key}=") === 0) {
                $lines[$i] = "{$key}={$value}";
                $keyExists = true;
                break;
            }
        }

        if (! $keyExists) {
            $lines[] = "{$key}={$value}";
        }

        File::put($envPath, implode("\n", $lines)."\n");
    }

    /**
     * Collect formatted metadata for an uploaded arkas.db file.
     *
     * @return array{exists: bool, uploaded_at: string|null, uploaded_size: string|null}
     */
    protected function uploadedFileMetadata(string $path): array
    {
        if ($path === '' || ! is_file($path)) {
            return [
                'exists' => false,
                'uploaded_at' => null,
                'uploaded_size' => null,
            ];
        }

        return [
            'exists' => true,
            'uploaded_at' => Carbon::createFromTimestamp((int) filemtime($path))->format('d M Y, H:i'),
            'uploaded_size' => $this->formatBytes((int) filesize($path)),
        ];
    }

    /**
     * Collect formatted metadata for the portable SIKAS-ARKAS-Helper.exe binary.
     *
     * @return array{binary_exists: bool, binary_size: string|null, binary_updated_at: string|null}
     */
    protected function helperBinaryMetadata(string $path): array
    {
        if ($path === '' || ! is_file($path)) {
            return [
                'binary_exists' => false,
                'binary_size' => null,
                'binary_updated_at' => null,
            ];
        }

        return [
            'binary_exists' => true,
            'binary_size' => $this->formatBytes((int) filesize($path)),
            'binary_updated_at' => Carbon::createFromTimestamp((int) filemtime($path))->format('d M Y, H:i'),
        ];
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / (1024 ** $power), 2).' '.$units[$power];
    }
}
