<?php

namespace App\Http\Controllers;

use App\Models\BackupRun;
use App\Models\BackupSetting;
use App\Services\AutoBackupService;
use App\Services\BackupChunkUploadService;
use App\Services\ExternalStorageService;
use App\Services\GoogleDriveSyncService;
use App\Services\LocalFolderBrowserService;
use App\Services\RsvArchiveCodec;
use App\Services\StorageHealthService;
use App\Services\WindowsTaskSchedulerService;
use App\Support\LicensedNpsnRegistry;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;
use ZipArchive;

class DatabaseController extends Controller
{
    public const HEAVY_MEDIA_PUBLIC_EXCLUDES = [
        'bap_dokumentasi',
    ];

    public const HEAVY_MEDIA_PRIVATE_EXCLUDES = [
        'rekening_koran_arsip',
        'spj_attachments',
        'sk_surat/archives',
    ];

    public const PRECOMPRESSED_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif',
        'docx', 'xlsx', 'pptx',
        'zip', 'gz', 'bz2', '7z', 'rar',
        'mp4', 'mov', 'avi', 'mp3',
    ];

    public function index()
    {
        $backupFiles = $this->getBackupFiles();

        // Hitung total data dalam database
        $totalRecords = 0;
        $dbSize = 0;
        $dbName = config('database.connections.pgsql.database');

        try {
            // Hitung total record
            $tables = DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public'");
            foreach ($tables as $table) {
                try {
                    $totalRecords += DB::table($table->table_name)->count();
                } catch (Exception $e) {
                    // Ignore errors for tables that might be tricky to count
                }
            }

            // Hitung ukuran database
            $dbSizeResult = DB::selectOne("SELECT pg_database_size('$dbName') as size");
            $dbSize = $dbSizeResult->size;
        } catch (Exception $e) {
            Log::error('Error counting database records:', ['error' => $e->getMessage()]);
        }

        // Hitung ukuran total backup
        $totalBackupSize = 0;
        foreach ($backupFiles as $file) {
            $totalBackupSize += filesize($file['path']); // Logic untuk path perlu dicek ulang jika pakai Storage
        }

        // Hitung persentase kapasitas (asumsikan 5GB)
        $maxStorage = 5368709120; // 5GB in bytes
        $storagePercentage = round(($totalBackupSize / $maxStorage) * 100, 2);

        $autoBackupSetting = BackupSetting::current()->toSafeFrontendArray();
        $backupRuns = [];
        try {
            if (Schema::hasTable('backup_runs')) {
                $tz = (string) config('app.timezone', 'UTC');
                $backupRuns = BackupRun::query()
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
                    ->map(fn (BackupRun $run) => [
                        'id' => $run->id,
                        'trigger' => $run->trigger,
                        'backup_mode' => $run->backup_mode ?: BackupSetting::MODE_DATABASE_ONLY,
                        'status' => $run->status,
                        'file_name' => $run->file_name,
                        'file_size_formatted' => $run->file_size_bytes !== null
                            ? $this->formatBytes((int) $run->file_size_bytes)
                            : '-',
                        'pruned_count' => (int) $run->pruned_count,
                        'gdrive_pruned_count' => (int) ($run->gdrive_pruned_count ?? 0),
                        'media_synced_count' => (int) ($run->media_synced_count ?? 0),
                        'sync_mode' => $run->sync_mode,
                        'sync_status' => $run->sync_status,
                        'sync_target' => $run->sync_target,
                        'message' => $run->message,
                        'created_at_formatted' => $run->created_at?->timezone($tz)->format('d M Y, H:i') ?? '-',
                        'created_at_human' => $run->created_at?->copy()->locale('id')->diffForHumans() ?? '',
                    ])
                    ->values()
                    ->all();
            }
        } catch (Exception $e) {
            Log::warning('Gagal memuat riwayat auto-backup.', ['error' => $e->getMessage()]);
        }

        $canWriteBackup = Auth::user()?->canAccessModule('backup', 'write') ?? false;
        $schedulerCommands = null;
        $windowsSchedulerStatus = null;
        $defaultBackupDir = null;

        if ($canWriteBackup) {
            $winScheduler = app(WindowsTaskSchedulerService::class);
            $basePath = base_path();
            $isWindows = PHP_OS_FAMILY === 'Windows';

            if ($isWindows) {
                $windowsBasePath = str_replace('/', '\\', $basePath);
                $windowsPhp = str_replace('/', '\\', $winScheduler->resolvePhpCliBinary());
                $windowsCmdInner = '\\"'.str_replace('"', '', $windowsPhp).'\\" \\"'.str_replace('"', '', $windowsBasePath).'\\artisan\\" schedule:run';

                $schedulerCommands = [
                    'os' => 'windows',
                    'windows' => "schtasks /Create /SC MINUTE /MO 1 /TN \"newSIKAS-AutoBackup\" /TR \"{$windowsCmdInner}\" /F",
                    'linux' => null,
                ];
            } else {
                $linuxBasePath = str_replace('\\', '/', $basePath);
                $linuxQuotedPath = "'".str_replace("'", "'\\''", $linuxBasePath)."'";

                $schedulerCommands = [
                    'os' => 'linux',
                    'windows' => null,
                    'linux' => "* * * * * cd {$linuxQuotedPath} && php artisan schedule:run >> /dev/null 2>&1",
                ];
            }

            $windowsSchedulerStatus = $winScheduler->getStatus();
            $defaultBackupDir = str_replace('/', DIRECTORY_SEPARATOR, storage_path('app/backups'));
        }

        return Inertia::render('Backup/Index', [
            'backupFiles' => $backupFiles,
            'stats' => [
                'totalRecords' => $totalRecords,
                'dbSize' => $this->formatBytes($dbSize),
                'totalBackupSize' => $this->formatBytes($totalBackupSize),
                'storagePercentage' => $storagePercentage,
                'lastBackupDate' => count($backupFiles) > 0 ? $backupFiles[0]['created_at'] : '-',
            ],
            'storageEstimates' => null,
            'currentNpsn' => (string) config('license.npsn_code', ''),
            'autoBackupSetting' => $autoBackupSetting,
            'backupRuns' => $backupRuns,
            'schedulerCommands' => $schedulerCommands,
            'windowsSchedulerStatus' => $windowsSchedulerStatus,
            'defaultBackupDir' => $defaultBackupDir,
            'canWriteBackup' => $canWriteBackup,
            'appTimezone' => (string) config('app.timezone', 'UTC'),
        ]);
    }

    /**
     * Validasi password user sebelum reset database
     */
    public function validatePassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string',
        ]);

        try {
            $user = Auth::user();

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak terautentikasi',
                ], 401);
            }

            if (! Hash::check($request->password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password yang Anda masukkan salah',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Password valid',
            ]);
        } catch (Exception $e) {
            Log::error('Password validation error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat validasi password',
            ], 500);
        }
    }

    /**
     * Reset database - menghapus semua data KECUALI tabel users
     */
    public function reset(Request $request)
    {
        try {
            Log::info('Starting database reset process (preserve users) - User: '.Auth::id());

            // Mulai transaksi database
            DB::beginTransaction();

            // Dapatkan semua tabel dalam database
            $tables = DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");

            // Disable foreign key checks untuk PostgreSQL
            DB::statement('SET session_replication_role = replica;');

            // Daftar tabel yang akan di-skip (tidak direset)
            $excludedTables = ['users', 'migrations', 'personal_access_tokens', 'password_reset_tokens', 'failed_jobs', 'sessions', 'backup_settings', 'backup_runs'];

            // Hapus data dari semua tabel kecuali yang dikecualikan
            foreach ($tables as $table) {
                $tableName = $table->table_name;

                // Skip tabel yang dikecualikan
                if (in_array($tableName, $excludedTables)) {
                    Log::info("Skipped table: {$tableName}");

                    continue;
                }

                try {
                    // Truncate table dengan restart identity untuk reset auto increment
                    DB::statement("TRUNCATE TABLE \"{$tableName}\" RESTART IDENTITY CASCADE");
                    Log::info("Truncated table: {$tableName}");
                } catch (Exception $e) {
                    Log::warning("Failed to truncate table {$tableName}: ".$e->getMessage());
                    // Jika truncate gagal, coba delete
                    try {
                        DB::table($tableName)->delete();
                        Log::info("Deleted all records from table: {$tableName}");
                    } catch (Exception $e2) {
                        Log::error("Failed to delete from table {$tableName}: ".$e2->getMessage());

                        // Lewati tabel yang bermasalah, lanjut ke tabel berikutnya
                        continue;
                    }
                }
            }

            // Re-enable foreign key checks
            DB::statement('SET session_replication_role = DEFAULT;');

            // Commit transaksi SEBELUM reset sequences (agar sequences bisa dihandle terpisah)
            DB::commit();

            // Reset sequence untuk tabel yang penting (kecuali users) - TANPA TRANSACTION
            $this->resetSequences();

            Log::info('Database reset completed successfully (users preserved)');

            // Return response sukses - TIDAK logout user
            return response()->json([
                'success' => true,
                'message' => 'Database berhasil direset. Semua data telah dihapus kecuali data user.',
                'redirect_url' => url('/dashboard'),
            ], 200);
        } catch (Exception $e) {
            // Rollback transaksi jika ada error
            DB::rollback();

            Log::error('Database reset failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Reset database gagal: '.$e->getMessage(),
            ], 500);
        }
    }

    private function resetSequences()
    {
        // Dapatkan semua sequence yang ada
        $existingSequences = DB::select("
        SELECT sequence_name 
        FROM information_schema.sequences 
        WHERE sequence_schema = 'public'
    ");

        $existingSequenceNames = array_map(function ($seq) {
            return $seq->sequence_name;
        }, $existingSequences);

        // Reset SEMUA sequences yang ditemukan
        foreach ($existingSequenceNames as $sequence) {
            try {
                // Dapatkan nama tabel dari sequence
                $tableName = str_replace('_id_seq', '', $sequence);

                // Skip jika tabel user/excluded
                if (in_array($tableName, ['users', 'migrations', 'backup_settings', 'backup_runs'])) {
                    continue;
                }

                // Reset sequence berdasarkan MAX(id) dari tabel
                $maxId = DB::table($tableName)->max('id') ?? 0;
                $newStart = $maxId + 1;

                DB::statement("SELECT setval('$sequence', $newStart, false);");
            } catch (Exception $e) {
                Log::warning("Failed to reset sequence {$sequence}: ".$e->getMessage());

                continue;
            }
        }
    }

    /**
     * Melakukan backup database PostgreSQL (Database Saja — ringan & cepat)
     */
    public function backup(Request $request)
    {
        $request->validate([
            'backup_name' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9_-]+$/', 'not_regex:/^auto_backup/i'],
        ], [
            'backup_name.not_regex' => 'Nama backup manual tidak boleh diawali "auto_backup" agar terlindungi dari retensi otomatis.',
        ]);

        $result = $this->createBackupArchive($request->backup_name, BackupSetting::MODE_DATABASE_ONLY);

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Membuat berkas arsip backup (.rsv) murni database secara terprogram (dipakai oleh menu Backup & Auto-Backup)
     *
     * @return array{success: bool, file_name?: string, full_path?: string, backup_mode?: string, message: string}
     */
    public function createBackupArchive(?string $customPrefix = null, string $mode = BackupSetting::MODE_DATABASE_ONLY): array
    {
        @ini_set('max_execution_time', '600');
        @ini_set('memory_limit', '1024M');

        $tempDir = storage_path('app/temp/backup_'.uniqid());
        $sqlTempFile = $tempDir.DIRECTORY_SEPARATOR.'database.sql';
        $zipTempFile = $tempDir.DIRECTORY_SEPARATOR.'archive.zip';

        try {
            $dbConfig = Config::get('database.connections.pgsql');

            // Membuat nama file backup
            $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
            $cleanPrefix = $customPrefix ? preg_replace('/[^a-zA-Z0-9_-]/', '_', $customPrefix) : null;
            $backupBaseName = $cleanPrefix ? $cleanPrefix.'_'.$timestamp : 'backup_'.$timestamp;
            $fileName = $backupBaseName.'.rsv';

            // Path untuk menyimpan backup
            $backupPath = storage_path('app/backups');
            if (! file_exists($backupPath)) {
                mkdir($backupPath, 0755, true);
            }

            if (! file_exists($tempDir)) {
                mkdir($tempDir, 0755, true);
            }

            $fullPath = $backupPath.DIRECTORY_SEPARATOR.$fileName;

            // Gunakan executable pg_dump
            $pgDumpPath = $this->getPostgresBinaryPath('pg_dump');
            if (! file_exists($pgDumpPath)) {
                return [
                    'success' => false,
                    'message' => "Executable pg_dump tidak ditemukan di server: {$pgDumpPath}. Pastikan path PostgreSQL terkonfigurasi dengan benar.",
                ];
            }

            // Dump database ke file temporary database.sql
            $command = sprintf(
                '"%s" -h %s -p %s -U %s -d %s -f %s --no-owner --no-privileges --clean --if-exists',
                $pgDumpPath,
                escapeshellarg($dbConfig['host']),
                escapeshellarg($dbConfig['port']),
                escapeshellarg($dbConfig['username']),
                escapeshellarg($dbConfig['database']),
                escapeshellarg($sqlTempFile)
            );

            // Set environment variable untuk password
            putenv('PGPASSWORD='.$dbConfig['password']);

            // Jalankan perintah backup
            $output = [];
            $returnVar = 0;
            exec($command.' 2>&1', $output, $returnVar);

            // Hapus environment variable setelah digunakan
            putenv('PGPASSWORD');

            // Periksa hasil dump
            $sqlExists = file_exists($sqlTempFile);
            $sqlSize = $sqlExists ? filesize($sqlTempFile) : 0;

            if ($returnVar !== 0 || ! $sqlExists || $sqlSize == 0) {
                // If failed, try without --clean --if-exists (in case pg_dump version issues)
                if ($returnVar !== 0) {
                    Log::warning('Backup with --clean failed, retrying without cleanse options. Error: '.implode("\n", $output));
                    $commandRetry = sprintf(
                        '"%s" -h %s -p %s -U %s -d %s -f %s --no-owner --no-privileges',
                        $pgDumpPath,
                        escapeshellarg($dbConfig['host']),
                        escapeshellarg($dbConfig['port']),
                        escapeshellarg($dbConfig['username']),
                        escapeshellarg($dbConfig['database']),
                        escapeshellarg($sqlTempFile)
                    );
                    putenv('PGPASSWORD='.$dbConfig['password']);
                    $output = [];
                    $returnVar = 0;
                    exec($commandRetry.' 2>&1', $output, $returnVar);
                    putenv('PGPASSWORD');
                }
            }

            // Re-check after retry
            $sqlExists = file_exists($sqlTempFile);
            $sqlSize = $sqlExists ? filesize($sqlTempFile) : 0;

            if ($returnVar !== 0 || ! $sqlExists || $sqlSize == 0) {
                $errorMsg = $returnVar !== 0 ? implode("\n", $output) : (! $sqlExists ? 'File dump database tidak terbuat' : 'File dump database kosong');
                Log::error('Backup Failed during pg_dump:', ['error' => $errorMsg]);

                return [
                    'success' => false,
                    'message' => 'Backup database gagal: '.$errorMsg,
                ];
            }

            // Inisialisasi ZipArchive ke berkas temporer lalu kemas menjadi kontainer biner SIKASRSV (.rsv)
            // agar tidak diawali signature ZIP (PK) saat dikirim via WhatsApp/browser.
            $zip = new ZipArchive;
            if ($zip->open($zipTempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return [
                    'success' => false,
                    'message' => 'Gagal membuat file arsip sementara untuk backup: '.$fileName,
                ];
            }

            $normalizedMode = BackupSetting::MODE_DATABASE_ONLY;

            // 1. Masukkan database.sql
            $zip->addFile($sqlTempFile, 'database.sql');

            // 2. Masukkan manifest.json (format database-only)
            $manifest = [
                'version' => '2.0',
                'format' => 'database-only',
                'backup_mode' => $normalizedMode,
                'excluded_media_dirs' => [],
                'app' => config('app.name', 'SIKAS'),
                'app_npsn' => (string) config('license.npsn_code', ''),
                'created_at' => Carbon::now()->toIso8601String(),
                'has_database' => true,
                'has_storage' => false,
                'storage_files_count' => 0,
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            if ($zip->close() !== true) {
                Log::error('Backup Failed during ZipArchive::close:', ['file' => $fileName]);

                return [
                    'success' => false,
                    'message' => 'Gagal menyelesaikan penulisan berkas arsip backup: '.$fileName.'. Periksa ruang disk server.',
                ];
            }

            RsvArchiveCodec::encodeFromZipFile($zipTempFile, $fullPath);

            Log::info("Backup successful: {$fileName} (Database Saja)");

            return [
                'success' => true,
                'file_name' => $fileName,
                'full_path' => $fullPath,
                'backup_mode' => $normalizedMode,
                'message' => "Backup (Database Saja) berhasil dibuat: {$fileName}",
            ];
        } catch (Throwable $e) {
            Log::error('Backup Exception:', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => 'Backup gagal: '.$e->getMessage(),
            ];
        } finally {
            if (file_exists($sqlTempFile)) {
                @unlink($sqlTempFile);
            }
            if (file_exists($zipTempFile)) {
                @unlink($zipTempFile);
            }
            if (is_dir($tempDir)) {
                @rmdir($tempDir);
            }
        }
    }

    /**
     * Ringkasan informasi backup terakhir untuk ditampilkan di halaman sistem lain (misal Pembaharuan)
     */
    public function getLatestBackupSummary(): array
    {
        $files = $this->getBackupFiles();
        if (count($files) === 0) {
            return [
                'count' => 0,
                'latest_name' => null,
                'latest_date' => '-',
                'latest_size' => '0 B',
            ];
        }

        return [
            'count' => count($files),
            'latest_name' => $files[0]['name'],
            'latest_date' => $files[0]['created_at'],
            'latest_size' => $files[0]['size'],
        ];
    }

    /**
     * Melakukan restore database PostgreSQL dan berkas fisik (storage) via form upload standar (<= 2 GB)
     */
    public function restore(Request $request)
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $request->validate([
            // Endpoint direct form tetap mendukung hingga 2 GB; berkas > 2 GB memakai chunked upload
            'backup_file' => 'required|file|extensions:rsv,btb,sql,zip|max:2097152',
            'restore_id' => 'nullable|string|max:100',
        ]);

        $restoreId = $request->input('restore_id');
        $file = $request->file('backup_file');
        if (! $file || ! $file->isValid()) {
            $this->setRestoreProgress($restoreId, 100, 'Upload file backup tidak valid.', 'error');

            return back()->with('error', 'Upload file backup tidak valid.');
        }

        $uploadedPath = (string) $file->getRealPath();
        $result = $this->executeRestoreFromFilePath($uploadedPath, is_string($restoreId) ? $restoreId : null);

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Memulai sesi chunked upload untuk file restore berukuran besar (> 2 GB hingga 10 GB).
     */
    public function restoreChunkInit(Request $request, BackupChunkUploadService $chunkService): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'total_size' => ['required', 'integer', 'min:1'],
            'chunk_size' => ['required', 'integer', 'min:65536'],
            'total_chunks' => ['required', 'integer', 'min:1'],
        ]);

        $result = $chunkService->initUpload(
            (string) $validated['filename'],
            (int) $validated['total_size'],
            (int) $validated['chunk_size'],
            (int) $validated['total_chunks'],
        );

        return response()->json($result, (int) ($result['http_status'] ?? 200));
    }

    /**
     * Menerima satu potongan berkas restore ke sesi sementara.
     */
    public function restoreChunkUpload(Request $request, BackupChunkUploadService $chunkService): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:64'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file'],
        ]);

        $result = $chunkService->storeChunk(
            (string) $validated['upload_id'],
            (int) $validated['chunk_index'],
            $request->file('chunk'),
        );

        return response()->json($result, (int) ($result['http_status'] ?? 200));
    }

    /**
     * Menggabungkan seluruh potongan dan menjalankan restore database + storage.
     */
    public function restoreChunkFinalize(Request $request, BackupChunkUploadService $chunkService): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:64'],
            'restore_id' => ['nullable', 'string', 'max:100'],
        ]);

        $uploadId = (string) $validated['upload_id'];
        $restoreId = isset($validated['restore_id']) ? (string) $validated['restore_id'] : null;

        try {
            $this->setRestoreProgress($restoreId, 20, 'Menggabungkan potongan berkas cadangan di server...', 'processing');
            $assembled = $chunkService->assembleToFile($uploadId);

            if (! ($assembled['ok'] ?? false) || empty($assembled['file_path'])) {
                $errMsg = (string) ($assembled['message'] ?? 'Gagal menggabungkan berkas cadangan.');
                $this->setRestoreProgress($restoreId, 100, $errMsg, 'error');

                return response()->json([
                    'success' => false,
                    'message' => $errMsg,
                ], (int) ($assembled['http_status'] ?? 422));
            }

            $restoreResult = $this->executeRestoreFromFilePath((string) $assembled['file_path'], $restoreId);

            return response()->json(
                [
                    'success' => $restoreResult['success'],
                    'message' => $restoreResult['message'],
                ],
                $restoreResult['success'] ? 200 : 422,
            );
        } finally {
            $chunkService->cleanupSession($uploadId);
        }
    }

    /**
     * Membersihkan sesi chunked upload jika pengguna membatalkan atau gagal di tengah unggahan.
     */
    public function restoreChunkAbort(Request $request, BackupChunkUploadService $chunkService): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:64'],
        ]);

        $chunkService->cleanupSession((string) $validated['upload_id']);

        return response()->json(['success' => true]);
    }

    /**
     * Memulihkan database & berkas langsung dari file backup yang sudah ada di folder `storage/app/backups`.
     */
    public function restoreExisting(Request $request): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'file' => ['required', 'string', 'max:255'],
            'restore_id' => ['nullable', 'string', 'max:100'],
        ]);

        $fileName = basename(trim((string) $validated['file']));
        $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        $backupsDir = @realpath(storage_path('app/backups'));
        $targetPath = $backupsDir !== false ? $backupsDir.DIRECTORY_SEPARATOR.$fileName : '';

        if (
            $fileName === ''
            || ! in_array($ext, BackupChunkUploadService::ALLOWED_EXTENSIONS, true)
            || $targetPath === ''
            || @is_link($targetPath)
            || ! is_file($targetPath)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas cadangan tidak ditemukan di server atau formatnya tidak valid.',
            ], 422);
        }

        $restoreId = isset($validated['restore_id']) ? (string) $validated['restore_id'] : null;
        $result = $this->executeRestoreFromFilePath($targetPath, $restoreId);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['success'] ? 200 : 422);
    }

    /**
     * Menjelajah folder & file backup lokal (.rsv/.btb/.sql) untuk Restore Desktop tanpa upload HTTP.
     */
    public function browseLocalBackupFiles(Request $request, LocalFolderBrowserService $browser): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $path = $request->query('path');
        $result = $browser->browseBackupFiles(is_string($path) ? $path : null);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Memulihkan database & berkas langsung dari path file backup lokal di komputer (0 upload HTTP).
     */
    public function restoreFromLocalPath(Request $request, LocalFolderBrowserService $browser): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'local_path' => ['required', 'string', 'max:1000'],
            'restore_id' => ['nullable', 'string', 'max:100'],
        ]);

        $check = $browser->validateLocalBackupFile((string) $validated['local_path']);
        if (! ($check['success'] ?? false) || empty($check['resolved_path'])) {
            return response()->json([
                'success' => false,
                'message' => (string) ($check['message'] ?? 'Berkas backup lokal tidak valid.'),
            ], 422);
        }

        $restoreId = isset($validated['restore_id']) ? (string) $validated['restore_id'] : null;
        $result = $this->executeRestoreFromFilePath((string) $check['resolved_path'], $restoreId);

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
        ], $result['success'] ? 200 : 422);
    }

    /**
     * Memeriksa ketersediaan ruang disk sebelum proses restore berjalan.
     *
     * @return array{ok: bool, required_bytes: int, free_bytes: ?int, message?: string}
     */
    public function checkRestoreDiskSpace(string $sourceFilePath, ?int $freeDiskBytesOverride = null): array
    {
        $fileSize = (int) (@filesize($sourceFilePath) ?: 0);
        $isCustomRsv = RsvArchiveCodec::isCustomRsvContainer($sourceFilePath);
        $requiredBytes = $fileSize + (100 * 1024 * 1024);

        $tempUnwrappedZip = null;
        try {
            $zipTargetPath = $sourceFilePath;
            if ($fileSize > 0 && $isCustomRsv) {
                $resolved = RsvArchiveCodec::resolveReadableZipPath($sourceFilePath, storage_path('app/temp'));
                $zipTargetPath = $resolved['zip_path'];
                if ($resolved['is_temp']) {
                    $tempUnwrappedZip = $zipTargetPath;
                }
            }

            $zip = new ZipArchive;
            if ($fileSize > 0 && $zip->open($zipTargetPath) === true) {
                $uncompressedTotal = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    if (is_array($stat) && isset($stat['size'])) {
                        $uncompressedTotal += (int) $stat['size'];
                    }
                }
                $zip->close();
                if ($uncompressedTotal > 0) {
                    $requiredBytes = $uncompressedTotal + ($isCustomRsv ? $fileSize : 0) + (100 * 1024 * 1024);
                } else {
                    $requiredBytes = (int) ceil($fileSize * ($isCustomRsv ? 2.3 : 1.3)) + (100 * 1024 * 1024);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Failed to inspect backup archive size requirement: '.$e->getMessage());
        } finally {
            if ($tempUnwrappedZip !== null && is_file($tempUnwrappedZip)) {
                @unlink($tempUnwrappedZip);
            }
        }

        $targetDir = storage_path('app');
        $freeRaw = $freeDiskBytesOverride !== null ? $freeDiskBytesOverride : @disk_free_space($targetDir);
        if (! is_int($freeRaw) && ! is_float($freeRaw)) {
            return [
                'ok' => true,
                'required_bytes' => $requiredBytes,
                'free_bytes' => null,
            ];
        }

        $freeBytes = (int) $freeRaw;
        if ($freeBytes < $requiredBytes) {
            $reqFmt = $this->formatBytes($requiredBytes);
            $freeFmt = $this->formatBytes($freeBytes);

            return [
                'ok' => false,
                'required_bytes' => $requiredBytes,
                'free_bytes' => $freeBytes,
                'message' => "Ruang penyimpanan disk tidak mencukupi untuk mengekstrak cadangan ini. Tersedia: {$freeFmt}, dibutuhkan minimal: {$reqFmt}.",
            ];
        }

        return [
            'ok' => true,
            'required_bytes' => $requiredBytes,
            'free_bytes' => $freeBytes,
        ];
    }

    /**
     * Mesin restore inti (mendukung berkas > 2 GB, pre-flight ruang disk, dan urutan aman DB-first sebelum storage).
     *
     * @return array{success: bool, message: string, files_restored?: int, is_zip?: bool}
     */
    protected function executeRestoreFromFilePath(string $sourceFilePath, ?string $restoreId = null): array
    {
        // Bersihkan file progress temporer lama (> 30 menit)
        $tempAppDir = storage_path('app/temp');
        if (is_dir($tempAppDir)) {
            foreach (glob($tempAppDir.'/restore_progress_*.json') as $oldProgFile) {
                if (@filemtime($oldProgFile) < time() - 1800) {
                    @unlink($oldProgFile);
                }
            }
        }

        $this->setRestoreProgress($restoreId, 24, 'Memvalidasi berkas & kesiapan ruang disk...', 'processing');

        @ini_set('max_execution_time', '1200');
        @ini_set('memory_limit', '1024M');

        $tempDir = storage_path('app/temp/restore_'.uniqid());
        $extractedSqlPath = null;
        $tempUnwrappedZipPath = null;

        try {
            $dbConfig = Config::get('database.connections.pgsql');

            // Step 1: Validasi Path psql & file sumber SEBELUM memodifikasi database atau storage
            $psqlPath = $this->getPostgresBinaryPath('psql');
            if (! file_exists($psqlPath)) {
                $msg = "Executable psql tidak ditemukan di server: {$psqlPath}. Pastikan path PostgreSQL terkonfigurasi dengan benar.";
                $this->setRestoreProgress($restoreId, 100, $msg, 'error');

                return ['success' => false, 'message' => $msg];
            }

            if ($sourceFilePath === '' || ! is_file($sourceFilePath) || filesize($sourceFilePath) === 0) {
                $msg = 'Berkas backup kosong atau tidak terbaca.';
                $this->setRestoreProgress($restoreId, 100, $msg, 'error');

                return ['success' => false, 'message' => $msg];
            }

            // Step 2: Pre-flight disk space check
            $diskCheck = $this->checkRestoreDiskSpace($sourceFilePath);
            if (! ($diskCheck['ok'] ?? true)) {
                $msg = (string) ($diskCheck['message'] ?? 'Ruang disk tidak mencukupi untuk restore.');
                $this->setRestoreProgress($restoreId, 100, $msg, 'error');

                return ['success' => false, 'message' => $msg];
            }

            $totalFilesRestored = 0;
            $isZipPackage = false;
            $isCustomRsv = RsvArchiveCodec::isCustomRsvContainer($sourceFilePath);

            $this->setRestoreProgress($restoreId, 28, 'Memeriksa format paket cadangan (.rsv)...', 'processing');

            if (! file_exists($tempDir)) {
                mkdir($tempDir, 0755, true);
            }

            $resolvedArchive = RsvArchiveCodec::resolveReadableZipPath($sourceFilePath, $tempDir);
            $archiveZipPath = $resolvedArchive['zip_path'];
            if ($resolvedArchive['is_temp']) {
                $tempUnwrappedZipPath = $archiveZipPath;
            }

            // Periksa apakah berkas berupa ZIP archive (baik kontainer SIKASRSV maupun arsip lama) & ekstrak HANYA database.sql terlebih dahulu
            $zip = new ZipArchive;
            if ($zip->open($archiveZipPath) === true) {
                $isZipPackage = true;

                if ($zip->locateName('database.sql') === false) {
                    $zip->close();
                    $msg = 'Format arsip backup tidak valid: berkas database.sql tidak ditemukan di dalam paket.';
                    $this->setRestoreProgress($restoreId, 100, $msg, 'error');

                    return ['success' => false, 'message' => $msg];
                }

                $this->setRestoreProgress($restoreId, 34, 'Mengekstrak basis data SQL dari arsip...', 'processing');

                $extractedSqlPath = $tempDir.'/database.sql';
                if (! $zip->extractTo($tempDir, ['database.sql'])) {
                    $zip->close();
                    throw new Exception('Gagal mengekstrak database.sql dari arsip backup.');
                }

                $zip->close();
                $sqlPathToRestore = $extractedSqlPath;
            } elseif ($isCustomRsv) {
                $msg = 'Format kontainer .rsv (SIKASRSV) rusak atau tidak valid.';
                $this->setRestoreProgress($restoreId, 100, $msg, 'error');

                return ['success' => false, 'message' => $msg];
            } else {
                // File adalah file SQL mentah format lama (backward compatibility)
                $sqlPathToRestore = $sourceFilePath;
            }

            // Step 3 (DB FIRST): Pulihkan Database terlebih dahulu sebelum menimpa berkas fisik storage!
            try {
                $this->setRestoreProgress($restoreId, 42, 'Membersihkan & menyiapkan skema database baru...', 'processing');

                DB::statement('DROP SCHEMA public CASCADE');
                DB::statement('CREATE SCHEMA public');
                DB::statement('GRANT ALL ON SCHEMA public TO public');

                $this->setRestoreProgress($restoreId, 52, 'Mengimpor tabel & data transaksi ke PostgreSQL...', 'processing');
                putenv('PGPASSWORD='.$dbConfig['password']);

                $command = sprintf(
                    '"%s" -h %s -p %s -U %s -d %s -f %s',
                    $psqlPath,
                    escapeshellarg($dbConfig['host']),
                    escapeshellarg($dbConfig['port']),
                    escapeshellarg($dbConfig['username']),
                    escapeshellarg($dbConfig['database']),
                    escapeshellarg($sqlPathToRestore)
                );

                $output = [];
                $returnVar = 0;
                exec($command.' 2>&1', $output, $returnVar);

                putenv('PGPASSWORD');

                if ($returnVar !== 0) {
                    $errorSnippet = implode("\n", array_slice($output, -10));
                    throw new Exception("Eksekusi psql gagal (code {$returnVar}): ".$errorSnippet);
                }

                $this->setRestoreProgress($restoreId, 74, 'Menyinkronkan urutan ID (sequence)...', 'processing');
                $this->resetSequences();

                $this->setRestoreProgress($restoreId, 80, 'Memvalidasi migrasi skema database...', 'processing');
                Artisan::call('migrate', ['--force' => true]);
            } catch (Exception $e) {
                Log::error('Restore execution failed: '.$e->getMessage());

                // SAFEGUARD: Jika restore gagal dan tabel hilang, jalankan migrasi agar sessions & users kembali ada
                try {
                    Artisan::call('migrate', ['--force' => true]);
                } catch (Throwable $migError) {
                    Log::error('Emergency migration failed: '.$migError->getMessage());
                }

                $msg = 'Restore gagal: '.$e->getMessage();
                $this->setRestoreProgress($restoreId, 100, $msg, 'error');

                return ['success' => false, 'message' => $msg];
            }

            // Step 4 (STORAGE COMPATIBILITY): Arsip database-only tidak memiliki storage/; arsip legacy tetap dipulihkan secara aman
            if ($isZipPackage) {
                $zipStorage = new ZipArchive;
                if ($zipStorage->open($archiveZipPath) === true) {
                    try {
                        $manifestRaw = $zipStorage->getFromName('manifest.json');
                        $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
                        $hasStorageEntries = ! is_array($manifest) || ($manifest['has_storage'] ?? true) !== false;

                        if ($hasStorageEntries) {
                            $this->setRestoreProgress($restoreId, 88, 'Memulihkan berkas fisik media dari arsip lama...', 'processing');
                            $externalStorage = app(ExternalStorageService::class);
                            $publicDest = storage_path('app/public');
                            $privateDest = storage_path('app/private');
                            if ($externalStorage->isReadyForWrite()) {
                                $extRoot = $externalStorage->assertReadyForWrite();
                                $publicDest = $extRoot.DIRECTORY_SEPARATOR.ExternalStorageService::VISIBILITY_PUBLIC;
                                $privateDest = $extRoot.DIRECTORY_SEPARATOR.ExternalStorageService::VISIBILITY_PRIVATE;
                            }
                            $publicRestored = $this->extractZipSubdir($zipStorage, 'storage/public', $publicDest);
                            $privateRestored = $this->extractZipSubdir($zipStorage, 'storage/private', $privateDest);
                            $totalFilesRestored = $publicRestored + $privateRestored;
                        }
                    } finally {
                        $zipStorage->close();
                    }
                }
            }

            // Pastikan symlink storage terhubung jika belum ada
            $this->setRestoreProgress($restoreId, 96, 'Memverifikasi konfigurasi penyimpanan...', 'processing');
            if (! file_exists(public_path('storage'))) {
                try {
                    Artisan::call('storage:link');
                } catch (Throwable $linkError) {
                    Log::warning('Storage link error: '.$linkError->getMessage());
                }
            }

            if ($isZipPackage && $totalFilesRestored > 0) {
                $message = "Database dan {$totalFilesRestored} berkas fisik berhasil dipulihkan (restore).";
            } elseif ($isZipPackage) {
                $message = 'Database berhasil dipulihkan (restore). Berkas dokumen tetap terhubung ke Folder Penyimpanan Eksternal lokal.';
            } else {
                $message = 'Database versi legacy berhasil dipulihkan (tanpa berkas fisik).';
            }

            $this->setRestoreProgress($restoreId, 100, $message, 'completed');

            return [
                'success' => true,
                'message' => $message,
                'files_restored' => $totalFilesRestored,
                'is_zip' => $isZipPackage,
            ];
        } catch (Exception $e) {
            $msg = 'Restore gagal: '.$e->getMessage();
            $this->setRestoreProgress($restoreId, 100, $msg, 'error');

            return ['success' => false, 'message' => $msg];
        } finally {
            if ($tempUnwrappedZipPath && file_exists($tempUnwrappedZipPath)) {
                @unlink($tempUnwrappedZipPath);
            }
            if ($extractedSqlPath && file_exists($extractedSqlPath)) {
                @unlink($extractedSqlPath);
            }
            if (is_dir($tempDir)) {
                @rmdir($tempDir);
            }
        }
    }

    /**
     * Mengambil status progres nyata dari proses restore
     */
    public function restoreProgress(string $restoreId)
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $restoreId);
        $progressFile = storage_path('app/temp/restore_progress_'.$safeId.'.json');

        if (file_exists($progressFile)) {
            $content = @file_get_contents($progressFile);
            $data = json_decode($content, true);

            if (is_array($data)) {
                return response()->json($data);
            }
        }

        return response()->json([
            'percent' => 5,
            'message' => 'Menghubungkan ke server...',
            'status' => 'processing',
        ]);
    }

    /**
     * Memperbarui status progres restore ke file temporer
     */
    protected function setRestoreProgress(?string $restoreId, int $percent, string $message, string $status = 'processing'): void
    {
        if (empty($restoreId)) {
            return;
        }

        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $restoreId);
        $tempDir = storage_path('app/temp');
        if (! file_exists($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $progressFile = $tempDir.'/restore_progress_'.$safeId.'.json';
        $payload = [
            'percent' => $percent,
            'message' => $message,
            'status' => $status,
            'updated_at' => microtime(true),
        ];

        @file_put_contents($progressFile, json_encode($payload));
    }

    /**
     * Menambahkan seluruh isi folder ke dalam ZipArchive secara rekursif
     */
    protected function addFolderToZip(ZipArchive $zip, string $sourcePath, string $zipPrefix, array $excludeDirs = []): int
    {
        if (! is_dir($sourcePath)) {
            return 0;
        }

        $sourcePath = rtrim(str_replace('\\', '/', $sourcePath), '/');
        $filesAdded = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourcePath, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $itemPath = str_replace('\\', '/', $item->getPathname());
            $relativePath = substr($itemPath, strlen($sourcePath) + 1);

            // Periksa apakah berada dalam direktori yang dikecualikan
            $shouldExclude = false;
            foreach ($excludeDirs as $exclude) {
                $exclude = trim(str_replace('\\', '/', $exclude), '/');
                if ($relativePath === $exclude || str_starts_with($relativePath, $exclude.'/')) {
                    $shouldExclude = true;
                    break;
                }
            }

            if ($item->getFilename() === '.gitignore' || $item->getFilename() === '.DS_Store') {
                $shouldExclude = true;
            }

            if ($shouldExclude) {
                continue;
            }

            $zipEntryPath = rtrim($zipPrefix, '/').'/'.$relativePath;

            if ($item->isDir()) {
                $zip->addEmptyDir($zipEntryPath);
            } elseif ($item->isFile()) {
                $zip->addFile($itemPath, $zipEntryPath);
                $ext = strtolower((string) pathinfo($itemPath, PATHINFO_EXTENSION));
                if ($ext !== '' && in_array($ext, self::PRECOMPRESSED_EXTENSIONS, true)) {
                    $zip->setCompressionName($zipEntryPath, ZipArchive::CM_STORE);
                }
                $filesAdded++;
            }
        }

        return $filesAdded;
    }

    /**
     * Memvalidasi & menyelesaikan jalur ekstraksi ZIP agar bebas Zip Slip dan ekstensi eksekusi server.
     */
    protected function resolveSafeExtractionPath(string $baseRealPath, string $relativePath, bool $isDirectory = false): ?string
    {
        if ($relativePath === ''
            || str_contains($relativePath, "\0")
            || preg_match('/[\x00-\x1F]/', $relativePath)
            || preg_match('/^[a-zA-Z]:/', $relativePath)) {
            return null;
        }

        $normalizedBase = rtrim(str_replace('\\', '/', $baseRealPath), '/');
        $normalizedRel = str_replace('\\', '/', $relativePath);
        if (str_starts_with($normalizedRel, '/')) {
            return null;
        }

        $segments = explode('/', $normalizedRel);
        foreach ($segments as $segment) {
            if ($segment === ''
                || $segment === '.'
                || $segment === '..'
                || str_contains($segment, ':')
                || preg_match('/[\s.]$/', $segment)) {
                return null;
            }
        }

        if (! $isDirectory) {
            $leaf = rtrim(strtolower(end($segments)), ". \t\0");
            $forbiddenNames = ['.htaccess', '.htpasswd', '.user.ini'];
            if ($leaf === '' || in_array($leaf, $forbiddenNames, true)) {
                return null;
            }

            $ext = strtolower(pathinfo($leaf, PATHINFO_EXTENSION));
            $forbiddenExts = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'htaccess', 'htpasswd', 'cgi', 'pl', 'jsp', 'asp', 'aspx'];
            if ($ext !== '' && in_array($ext, $forbiddenExts, true)) {
                return null;
            }
        }

        $candidate = $normalizedBase.'/'.implode('/', $segments);
        if (! str_starts_with($candidate, $normalizedBase.'/')) {
            return null;
        }

        return $candidate;
    }

    /**
     * Mengekstrak subfolder tertentu dari ZipArchive ke direktori tujuan (Merge & Overwrite)
     */
    protected function extractZipSubdir(ZipArchive $zip, string $zipPrefix, string $destinationPath): int
    {
        $zipPrefix = trim(str_replace('\\', '/', $zipPrefix), '/');
        if (! is_dir($destinationPath)) {
            @mkdir($destinationPath, 0755, true);
        }

        $realDest = realpath($destinationPath);
        if ($realDest === false) {
            return 0;
        }

        $realDestNorm = rtrim(str_replace('\\', '/', $realDest), '/');
        $filesExtracted = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            if (! is_string($rawName)) {
                continue;
            }

            $opsys = 0;
            $externalAttr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $externalAttr) && $opsys === ZipArchive::OPSYS_UNIX) {
                $unixMode = ($externalAttr >> 16) & 0170000;
                if ($unixMode === 0120000) {
                    Log::warning('Blocked symlink ZIP entry during restore', ['entry' => $rawName]);

                    continue;
                }
            }

            $entryName = str_replace('\\', '/', $rawName);

            if (str_starts_with($entryName, $zipPrefix.'/')) {
                $subPath = substr($entryName, strlen($zipPrefix) + 1);
                if ($subPath === '') {
                    continue;
                }

                $isDirectory = str_ends_with($entryName, '/');
                $trimmedSub = $isDirectory ? rtrim($subPath, '/') : $subPath;
                if ($trimmedSub === '') {
                    continue;
                }

                $targetPath = $this->resolveSafeExtractionPath($realDestNorm, $trimmedSub, $isDirectory);
                if ($targetPath === null) {
                    Log::warning('Blocked unsafe ZIP entry during restore', ['entry' => $entryName]);

                    continue;
                }

                if ($isDirectory) {
                    if (! file_exists($targetPath)) {
                        @mkdir($targetPath, 0755, true);
                    }
                    $realTarget = realpath($targetPath);
                    if ($realTarget === false || ! str_starts_with(rtrim(str_replace('\\', '/', $realTarget), '/'), $realDestNorm.'/')) {
                        Log::warning('Blocked escaping directory target during restore', ['entry' => $entryName]);
                    }
                } else {
                    $parentDir = dirname($targetPath);
                    if (! file_exists($parentDir)) {
                        @mkdir($parentDir, 0755, true);
                    }

                    $realParent = realpath($parentDir);
                    $realParentNorm = $realParent !== false ? rtrim(str_replace('\\', '/', $realParent), '/') : '';
                    if ($realParentNorm === '' || ($realParentNorm !== $realDestNorm && ! str_starts_with($realParentNorm, $realDestNorm.'/')) || is_link($targetPath)) {
                        Log::warning('Blocked escaping file target during restore', ['entry' => $entryName]);

                        continue;
                    }

                    $stream = $zip->getStream($rawName);
                    if ($stream) {
                        $targetHandle = fopen($targetPath, 'wb');
                        if ($targetHandle) {
                            stream_copy_to_stream($stream, $targetHandle);
                            fclose($targetHandle);
                            $filesExtracted++;
                        }
                        fclose($stream);
                    }
                }
            }
        }

        return $filesExtracted;
    }

    /**
     * Menemukan path executable PostgreSQL (psql / pg_dump) secara dinamis lintas-OS.
     */
    public function getPostgresBinaryPath(string $binary = 'psql', ?string $osFamily = null): string
    {
        if (! in_array($binary, ['psql', 'pg_dump'], true)) {
            throw new InvalidArgumentException("Binary PostgreSQL tidak diizinkan: {$binary}");
        }

        $dbConfig = Config::get('database.connections.pgsql');
        $configuredPath = trim((string) ($dbConfig['dump']['dump_binary_path'] ?? ''));

        $family = $osFamily ?? PHP_OS_FAMILY;
        $isWindows = $family === 'Windows';
        $ext = $isWindows ? '.exe' : '';
        $binaryWithExt = $binary.$ext;
        $bundledDir = dirname(base_path()).DIRECTORY_SEPARATOR.'pgsql'.DIRECTORY_SEPARATOR.'bin';

        if ($isWindows) {
            $candidateDirs = [
                $configuredPath,
                $bundledDir,
                'C:\\newSIKAS\\pgsql\\bin\\',
                'C:\\laragon\\bin\\postgresql\\pgsql\\bin\\',
                'C:\\laragon\\www\\newSIKAS2\\pgsql\\bin\\',
                'C:\\Program Files\\PostgreSQL\\18\\bin\\',
                'C:\\Program Files\\PostgreSQL\\17\\bin\\',
                'C:\\Program Files\\PostgreSQL\\16\\bin\\',
            ];
        } else {
            $pgVersionDirs = glob('/usr/lib/postgresql/*/bin', GLOB_ONLYDIR) ?: [];
            if (! empty($pgVersionDirs)) {
                usort($pgVersionDirs, static fn (string $a, string $b): int => strnatcmp($b, $a));
            }

            $candidateDirs = array_merge(
                [$configuredPath, $bundledDir, '/usr/bin', '/usr/local/bin'],
                $pgVersionDirs
            );
        }

        foreach ($candidateDirs as $dir) {
            if (empty($dir)) {
                continue;
            }
            $dir = rtrim($dir, '\\/');
            $fullPath = $dir.DIRECTORY_SEPARATOR.$binaryWithExt;
            if (file_exists($fullPath)) {
                return $fullPath;
            }
        }

        if ($osFamily === null) {
            if ($isWindows) {
                $whichOutput = [];
                $whichReturn = 0;
                @exec('where.exe '.escapeshellarg($binary).' 2>NUL', $whichOutput, $whichReturn);
                if ($whichReturn === 0 && ! empty($whichOutput[0]) && file_exists(trim($whichOutput[0]))) {
                    return trim($whichOutput[0]);
                }
            } else {
                $found = (new ExecutableFinder)->find($binary);
                if (is_string($found) && $found !== '' && file_exists($found)) {
                    return $found;
                }
            }
        }

        return $configuredPath !== ''
            ? rtrim($configuredPath, '\\/').DIRECTORY_SEPARATOR.$binaryWithExt
            : ($isWindows ? $bundledDir.DIRECTORY_SEPARATOR.$binaryWithExt : '/usr/bin/'.$binaryWithExt);
    }

    /**
     * Mendownload file backup
     */
    public function download(Request $request)
    {
        $fileName = $request->get('file');
        // Prevent path traversal
        $fileName = basename($fileName);
        $backupPath = storage_path('app/backups/'.$fileName);

        if (! file_exists($backupPath)) {
            return back()->with('error', 'File backup tidak ditemukan');
        }

        return Response::download($backupPath, $fileName, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Menghapus file backup
     */
    public function delete(Request $request)
    {
        $fileName = $request->get('file');
        // Prevent path traversal
        $fileName = basename($fileName);
        $backupPath = storage_path('app/backups/'.$fileName);

        if (! file_exists($backupPath)) {
            return back()->with('error', 'File backup tidak ditemukan');
        }

        if (unlink($backupPath)) {
            return back()->with('success', 'File backup berhasil dihapus');
        } else {
            return back()->with('error', 'Gagal menghapus file backup');
        }
    }

    /**
     * Mendapatkan daftar file backup
     */
    private function getBackupFiles()
    {
        $backupPath = storage_path('app/backups');
        $files = [];

        if (is_dir($backupPath)) {
            // Match .rsv, .btb, and .sql files
            $backupFiles = glob($backupPath.'/*.{rsv,btb,sql}', GLOB_BRACE);

            foreach ($backupFiles as $file) {
                $fileName = basename($file);
                $files[] = [
                    'name' => $fileName,
                    'size' => $this->formatBytes(filesize($file)),
                    'mode' => $this->detectBackupArchiveMode($file),
                    'created_at' => date('d/m/Y H:i:s', filemtime($file)),
                    'path' => $file,
                ];
            }

            // Mengurutkan berdasarkan tanggal terbaru
            usort($files, function ($a, $b) {
                return filemtime($b['path']) - filemtime($a['path']);
            });
        }

        return $files;
    }

    /**
     * Mendeteksi mode paket cadangan (`light`, `full`, atau `sql`) dari manifest.json tanpa mengekstrak arsip.
     */
    protected function detectBackupArchiveMode(string $filePath): string
    {
        $ext = strtolower((string) pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'sql') {
            return 'sql';
        }

        if (! is_file($filePath)) {
            return BackupSetting::MODE_FULL;
        }

        $tempUnwrappedZip = null;
        try {
            $resolved = RsvArchiveCodec::resolveReadableZipPath($filePath, storage_path('app/temp'));
            $zipTargetPath = $resolved['zip_path'];
            if ($resolved['is_temp']) {
                $tempUnwrappedZip = $zipTargetPath;
            }

            $zip = new ZipArchive;
            if ($zip->open($zipTargetPath) !== true) {
                return BackupSetting::MODE_FULL;
            }

            try {
                $manifestRaw = $zip->getFromName('manifest.json');
                if (is_string($manifestRaw) && $manifestRaw !== '') {
                    $manifest = json_decode($manifestRaw, true);
                    if (is_array($manifest)) {
                        $manifestMode = $manifest['backup_mode'] ?? null;
                        if (
                            $manifestMode === BackupSetting::MODE_DATABASE_ONLY
                            || ($manifest['format'] ?? null) === 'database-only'
                            || ($manifest['has_storage'] ?? true) === false
                        ) {
                            return BackupSetting::MODE_DATABASE_ONLY;
                        }
                        if ($manifestMode === BackupSetting::MODE_LIGHT) {
                            return BackupSetting::MODE_LIGHT;
                        }
                    }
                }
            } finally {
                $zip->close();
            }
        } catch (Throwable $e) {
            Log::warning('Failed to detect backup archive mode: '.$e->getMessage());
        } finally {
            if ($tempUnwrappedZip !== null && is_file($tempUnwrappedZip)) {
                @unlink($tempUnwrappedZip);
            }
        }

        return BackupSetting::MODE_FULL;
    }

    /**
     * Menghitung estimasi ukuran arsip Mode Ringan vs Mode Penuh serta total berkas media berat.
     *
     * @return array{
     *   light_estimate_bytes: int,
     *   light_estimate_formatted: string,
     *   full_estimate_bytes: int,
     *   full_estimate_formatted: string,
     *   heavy_media_bytes: int,
     *   heavy_media_formatted: string,
     *   heavy_media_files_count: int
     * }
     */
    protected function computeStorageEstimates(int $dbSizeBytes): array
    {
        $publicRoot = storage_path('app/public');
        $privateRoot = storage_path('app/private');

        $essentialPublic = $this->scanDirectoryStats($publicRoot, self::HEAVY_MEDIA_PUBLIC_EXCLUDES);
        $essentialPrivate = $this->scanDirectoryStats($privateRoot, array_merge(['public'], self::HEAVY_MEDIA_PRIVATE_EXCLUDES));

        $heavyBytes = 0;
        $heavyFiles = 0;
        foreach (self::HEAVY_MEDIA_PUBLIC_EXCLUDES as $subDir) {
            $stat = $this->scanDirectoryStats($publicRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir));
            $heavyBytes += $stat['bytes'];
            $heavyFiles += $stat['files'];
        }
        foreach (self::HEAVY_MEDIA_PRIVATE_EXCLUDES as $subDir) {
            $stat = $this->scanDirectoryStats($privateRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir));
            $heavyBytes += $stat['bytes'];
            $heavyFiles += $stat['files'];
        }

        $essentialStorageBytes = $essentialPublic['bytes'] + $essentialPrivate['bytes'];
        $safeDbBytes = max(0, $dbSizeBytes);
        $lightEstimate = $safeDbBytes + $essentialStorageBytes;
        $fullEstimate = $lightEstimate + $heavyBytes;

        return [
            'light_estimate_bytes' => $lightEstimate,
            'light_estimate_formatted' => $this->formatBytes($lightEstimate),
            'full_estimate_bytes' => $fullEstimate,
            'full_estimate_formatted' => $this->formatBytes($fullEstimate),
            'heavy_media_bytes' => $heavyBytes,
            'heavy_media_formatted' => $this->formatBytes($heavyBytes),
            'heavy_media_files_count' => $heavyFiles,
        ];
    }

    /**
     * Menghitung total byte dan jumlah file reguler di dalam direktori secara rekursif.
     *
     * @param  list<string>  $excludeSubdirs
     * @return array{bytes: int, files: int}
     */
    protected function scanDirectoryStats(string $sourcePath, array $excludeSubdirs = []): array
    {
        if (! is_dir($sourcePath)) {
            return ['bytes' => 0, 'files' => 0];
        }

        $normalizedSource = rtrim(str_replace('\\', '/', $sourcePath), '/');
        $normalizedExcludes = array_map(
            static fn (string $dir): string => trim(str_replace('\\', '/', $dir), '/'),
            $excludeSubdirs
        );

        $bytes = 0;
        $files = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($sourcePath, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isLink() || $item->isDir() || ! $item->isFile()) {
                    continue;
                }

                $name = $item->getFilename();
                if ($name === '.gitignore' || $name === '.DS_Store') {
                    continue;
                }

                if ($normalizedExcludes !== []) {
                    $itemPath = str_replace('\\', '/', $item->getPathname());
                    $relative = substr($itemPath, strlen($normalizedSource) + 1);
                    $excluded = false;
                    foreach ($normalizedExcludes as $exclude) {
                        if ($exclude !== '' && ($relative === $exclude || str_starts_with($relative, $exclude.'/'))) {
                            $excluded = true;
                            break;
                        }
                    }
                    if ($excluded) {
                        continue;
                    }
                }

                $bytes += (int) ($item->getSize() ?: 0);
                $files++;
            }
        } catch (Throwable) {
            // Abaikan error izin baca folder tertentu
        }

        return ['bytes' => $bytes, 'files' => $files];
    }

    /**
     * Format ukuran file dalam bytes ke format yang mudah dibaca
     */
    private function formatBytes($size, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $size > 1024 && $i < count($units) - 1; $i++) {
            $size /= 1024;
        }

        return round($size, $precision).' '.$units[$i];
    }

    /**
     * Update NPSN CODE di .env
     */
    public function updateNpsn(Request $request)
    {
        $allowedNpsns = LicensedNpsnRegistry::allowedWithConfig();

        $request->validate([
            'npsn_code' => ['required', 'string', 'max:255', Rule::in($allowedNpsns)],
        ], [
            'npsn_code.in' => 'NPSN yang dimasukkan tidak terdaftar dalam lisensi resmi aplikasi.',
        ]);

        $path = app()->environmentFilePath();

        if (file_exists($path)) {
            $envContent = file_get_contents($path);

            if (strpos($envContent, 'APP_NPSN_CODE=') !== false) {
                $envContent = preg_replace(
                    '/^APP_NPSN_CODE=.*$/m',
                    'APP_NPSN_CODE='.$request->npsn_code,
                    $envContent
                );
            } else {
                // Ensure newline before appending
                $envContent = rtrim($envContent)."\nAPP_NPSN_CODE=".$request->npsn_code."\n";
            }

            file_put_contents($path, $envContent);
        }

        Config::set('license.npsn_code', $request->npsn_code);
        if (app()->configurationIsCached()) {
            Artisan::call('config:clear');
        }

        return back()->with('success', 'NPSN berhasil diperbarui');
    }

    /**
     * Memperbarui pengaturan Auto-Backup Terjadwal, Retensi Otomatis & Sinkronisasi Cloud/Folder.
     */
    public function updateAutoBackupSettings(Request $request, AutoBackupService $autoBackup)
    {
        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'frequency' => ['required', Rule::in([
                BackupSetting::FREQUENCY_DAILY,
                BackupSetting::FREQUENCY_WEEKLY,
                BackupSetting::FREQUENCY_MONTHLY,
            ])],
            'scheduled_time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):([0-5]\d)$/'],
            'day_of_week' => ['required', 'integer', 'min:0', 'max:6'],
            'day_of_month' => ['required', 'integer', 'min:1', 'max:28'],
            'backup_mode' => ['nullable', Rule::in([
                BackupSetting::MODE_DATABASE_ONLY,
                BackupSetting::MODE_LIGHT,
                BackupSetting::MODE_FULL,
            ])],
            'retention_enabled' => ['required', 'boolean'],
            'retention_max_files' => ['required', 'integer', 'min:1', 'max:365'],
            'retention_max_days' => ['nullable', 'integer', 'min:7', 'max:3650'],
            'sync_mode' => ['required', Rule::in([
                BackupSetting::SYNC_NONE,
                BackupSetting::SYNC_LOCAL_FOLDER,
                BackupSetting::SYNC_GOOGLE_DRIVE_API,
            ])],
            'local_sync_path' => ['nullable', 'string', 'max:500'],
            'sync_apply_retention' => ['required', 'boolean'],
            'sync_media_incremental' => ['nullable', 'boolean'],
            'gdrive_folder_id' => ['nullable', 'string', 'max:255'],
            'gdrive_apply_retention' => ['nullable', 'boolean'],
            'gdrive_client_id' => ['nullable', 'string', 'max:255'],
            'gdrive_client_secret' => ['nullable', 'string', 'max:2000'],
            'gdrive_refresh_token' => ['nullable', 'string', 'max:2000'],
            'clear_gdrive_secrets' => ['nullable', 'boolean'],
        ], [
            'scheduled_time.regex' => 'Format jam jadwal harus HH:MM (contoh: 22:00).',
            'retention_max_files.min' => 'Minimal pertahankan 1 berkas auto-backup.',
            'retention_max_days.min' => 'Batas umur retensi minimal 7 hari (atau kosongkan).',
        ]);

        $setting = BackupSetting::current();
        $clearSecrets = (bool) ($validated['clear_gdrive_secrets'] ?? false);

        $localPath = isset($validated['local_sync_path']) ? trim((string) $validated['local_sync_path']) : '';
        $gdriveFolderId = isset($validated['gdrive_folder_id']) ? trim((string) $validated['gdrive_folder_id']) : '';
        $gdriveClientId = isset($validated['gdrive_client_id']) ? trim((string) $validated['gdrive_client_id']) : '';

        $resolvedSyncMode = $validated['sync_mode'];

        // Pada mode Folder Lokal, jika dikosongkan otomatis jatuh ke folder bawaan aplikasi ('none')
        if ($resolvedSyncMode === BackupSetting::SYNC_LOCAL_FOLDER && $localPath === '') {
            $resolvedSyncMode = BackupSetting::SYNC_NONE;
        }

        // Jangan simpan local_sync_path tak tervalidasi saat mode 'none'
        if ($resolvedSyncMode === BackupSetting::SYNC_NONE) {
            $localPath = '';
        }

        // Validasi format path lokal setiap kali diisi (berlaku untuk mode lokal maupun salinan lokal opsional di mode Cloud)
        if ($localPath !== '') {
            $pathCheck = $autoBackup->validateLocalSyncPathFormat($localPath);
            if (! $pathCheck['success']) {
                return back()->withErrors([
                    'local_sync_path' => $pathCheck['message'],
                ]);
            }
        }

        if ($resolvedSyncMode === BackupSetting::SYNC_GOOGLE_DRIVE_API) {
            $errors = [];
            if ($gdriveFolderId === '') {
                $errors['gdrive_folder_id'] = 'Folder ID Google Drive wajib diisi.';
            } elseif (preg_match('/^[a-zA-Z0-9_-]{5,200}$/', $gdriveFolderId) !== 1) {
                $errors['gdrive_folder_id'] = 'Format Folder ID tidak valid. Salin hanya ID folder di akhir URL Google Drive (bukan seluruh URL).';
            }

            if ($gdriveClientId === '') {
                $errors['gdrive_client_id'] = 'OAuth2 Client ID wajib diisi.';
            }

            $existingSecret = ! $clearSecrets && filled($setting->getRawOriginal('gdrive_client_secret'));
            $existingToken = ! $clearSecrets && filled($setting->getRawOriginal('gdrive_refresh_token'));

            if (! $existingSecret && ! filled($validated['gdrive_client_secret'] ?? null)) {
                $errors['gdrive_client_secret'] = 'OAuth2 Client Secret wajib diisi.';
            }
            if (! $existingToken && ! filled($validated['gdrive_refresh_token'] ?? null)) {
                $errors['gdrive_refresh_token'] = 'OAuth2 Refresh Token wajib diisi.';
            }

            if ($errors !== []) {
                return back()->withErrors($errors);
            }
        }

        $resolvedBackupMode = BackupSetting::MODE_DATABASE_ONLY;
        $resolvedSyncMediaIncremental = false;
        $resolvedGdriveApplyRetention = array_key_exists('gdrive_apply_retention', $validated)
            ? (bool) $validated['gdrive_apply_retention']
            : (bool) ($setting->gdrive_apply_retention ?? true);

        $setting->fill([
            'is_enabled' => (bool) $validated['is_enabled'],
            'frequency' => $validated['frequency'],
            'scheduled_time' => $validated['scheduled_time'],
            'day_of_week' => (int) $validated['day_of_week'],
            'day_of_month' => (int) $validated['day_of_month'],
            'backup_mode' => $resolvedBackupMode,
            'retention_enabled' => (bool) $validated['retention_enabled'],
            'retention_max_files' => (int) $validated['retention_max_files'],
            'retention_max_days' => ($validated['retention_max_days'] ?? null) !== null && ($validated['retention_max_days'] ?? '') !== ''
                ? (int) $validated['retention_max_days']
                : null,
            'sync_mode' => $resolvedSyncMode,
            'local_sync_path' => $localPath !== '' ? $localPath : null,
            'sync_apply_retention' => (bool) $validated['sync_apply_retention'],
            'sync_media_incremental' => $resolvedSyncMediaIncremental,
            'gdrive_folder_id' => $gdriveFolderId !== '' ? $gdriveFolderId : null,
            'gdrive_apply_retention' => $resolvedGdriveApplyRetention,
            'gdrive_client_id' => $gdriveClientId !== '' ? $gdriveClientId : null,
        ]);

        if ($resolvedSyncMode !== BackupSetting::SYNC_GOOGLE_DRIVE_API) {
            $setting->forceFill([
                'pending_cloud_file' => null,
                'pending_cloud_path' => null,
                'pending_cloud_run_id' => null,
                'pending_cloud_retry_at' => null,
            ]);
        }

        if ($clearSecrets) {
            $setting->gdrive_client_secret = null;
            $setting->gdrive_refresh_token = null;
        }

        if (filled($validated['gdrive_client_secret'] ?? null)) {
            $setting->gdrive_client_secret = trim((string) $validated['gdrive_client_secret']);
        }
        if (filled($validated['gdrive_refresh_token'] ?? null)) {
            $setting->gdrive_refresh_token = trim((string) $validated['gdrive_refresh_token']);
        }

        $setting->save();

        return back()->with('success', 'Pengaturan Auto-Backup, Retensi & Sinkronisasi berhasil disimpan.');
    }

    /**
     * Menjalankan proses Auto-Backup (termasuk retensi & sinkronisasi) sekarang juga secara manual.
     */
    public function runAutoBackupNow(Request $request, AutoBackupService $autoBackup)
    {
        $result = $autoBackup->execute('manual_auto', true, null, $request->user(), $request);

        if (! ($result['success'] ?? false)) {
            return back()->with('error', $result['message']);
        }

        if (($result['status'] ?? null) === BackupRun::STATUS_PARTIAL) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Menguji koneksi folder lokal / Google Drive Desktop atau Google Drive Cloud API (read-only).
     */
    public function testAutoBackupSync(
        Request $request,
        AutoBackupService $autoBackup,
        GoogleDriveSyncService $googleDrive,
    ) {
        $validated = $request->validate([
            'sync_mode' => ['required', Rule::in([
                BackupSetting::SYNC_LOCAL_FOLDER,
                BackupSetting::SYNC_GOOGLE_DRIVE_API,
            ])],
            'local_sync_path' => ['nullable', 'string', 'max:500'],
            'gdrive_folder_id' => ['nullable', 'string', 'max:255'],
            'gdrive_client_id' => ['nullable', 'string', 'max:255'],
            'gdrive_client_secret' => ['nullable', 'string', 'max:2000'],
            'gdrive_refresh_token' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['sync_mode'] === BackupSetting::SYNC_LOCAL_FOLDER) {
            $result = $autoBackup->validateLocalSyncFolder($validated['local_sync_path'] ?? null);

            return response()->json($result, $result['success'] ? 200 : 422);
        }

        $stored = BackupSetting::current();

        $clientId = trim((string) (($validated['gdrive_client_id'] ?? '') ?: ($stored->gdrive_client_id ?? '')));
        $folderId = trim((string) (($validated['gdrive_folder_id'] ?? '') ?: ($stored->gdrive_folder_id ?? '')));

        $storedSecret = '';
        $storedRefreshToken = '';
        try {
            $storedSecret = (string) ($stored->gdrive_client_secret ?? '');
        } catch (Throwable) {
            $storedSecret = '';
        }
        try {
            $storedRefreshToken = (string) ($stored->gdrive_refresh_token ?? '');
        } catch (Throwable) {
            $storedRefreshToken = '';
        }

        $clientSecret = filled($validated['gdrive_client_secret'] ?? null)
            ? trim((string) $validated['gdrive_client_secret'])
            : $storedSecret;
        $refreshToken = filled($validated['gdrive_refresh_token'] ?? null)
            ? trim((string) $validated['gdrive_refresh_token'])
            : $storedRefreshToken;

        if ($clientId === '' || $clientSecret === '' || $refreshToken === '' || $folderId === '') {
            return response()->json([
                'success' => false,
                'message' => 'Lengkapi Folder ID, Client ID, Client Secret, dan Refresh Token terlebih dahulu.',
            ], 422);
        }

        $result = $googleDrive->testConnection($clientId, $clientSecret, $refreshToken, $folderId);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Pemicu ringan in-app (Zero-Setup Inno Setup): menjalankan auto-backup saat jatuh tempo
     * dan otomatis retry unggahan Google Drive tertunda begitu koneksi kembali online.
     */
    public function autoBackupHeartbeat(Request $request, AutoBackupService $autoBackup)
    {
        $clientOnline = $request->boolean('online', true);
        $result = $autoBackup->handleHeartbeat($clientOnline, $request->user(), $request, true);

        return response()->json($result);
    }

    /**
     * Mengunggah ulang berkas cadangan tertunda ke Google Drive sekarang juga.
     */
    public function retryPendingCloudSync(Request $request, AutoBackupService $autoBackup)
    {
        $result = $autoBackup->retryPendingCloudSync(true, $request->user(), $request, 'manual_auto');

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Menjelajah folder lokal komputer pengguna secara aman (khusus izin backup: write).
     */
    public function browseLocalFolders(Request $request, LocalFolderBrowserService $browser)
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $path = $request->query('path');
        $result = $browser->browse(is_string($path) ? $path : null);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Membuat sub-folder baru di lokasi pilihan pengguna melalui Modal Folder Picker.
     */
    public function createLocalFolder(Request $request, LocalFolderBrowserService $browser)
    {
        $validated = $request->validate([
            'parent_path' => ['required', 'string', 'max:500'],
            'folder_name' => ['required', 'string', 'max:100'],
        ]);

        $result = $browser->createFolder($validated['parent_path'], $validated['folder_name']);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Aktivasi 1-klik Windows Task Scheduler dinamis (berjalan senyap via VBS tanpa CMD berkedip).
     */
    public function installWindowsScheduler(WindowsTaskSchedulerService $scheduler)
    {
        $result = $scheduler->install();

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Menonaktifkan Windows Task Scheduler `newSIKAS-AutoBackup`.
     */
    public function removeWindowsScheduler(WindowsTaskSchedulerService $scheduler)
    {
        $result = $scheduler->remove();

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Mengembalikan analisis kesehatan storage per kategori, potensi pembersihan temp/orphan, dan media tahunan.
     */
    public function storageHealth(Request $request, StorageHealthService $health): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'read'), 403);

        $dbSize = 0;
        try {
            $dbName = config('database.connections.pgsql.database');
            if (is_string($dbName) && $dbName !== '') {
                $res = DB::selectOne("SELECT pg_database_size('$dbName') as size");
                $dbSize = (int) ($res->size ?? 0);
            }
        } catch (Throwable) {
            $dbSize = 0;
        }

        return response()->json($health->getStorageOverview($dbSize));
    }

    /**
     * Membersihkan file temporer lama (> 24 jam) di temp & arkas_uploads/chunks.
     */
    public function cleanTempStorage(Request $request, StorageHealthService $health): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $result = $health->cleanTemporaryFiles(24);

        return response()->json(array_merge(['success' => true], $result));
    }

    /**
     * Membersihkan file media berat orphan yang tidak lagi dirujuk oleh database (> 1 jam).
     */
    public function cleanOrphanStorage(Request $request, StorageHealthService $health): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $result = $health->cleanOrphanMediaFiles(3600);

        return response()->json(array_merge(['success' => true], $result));
    }

    /**
     * Mengekspor seluruh berkas media fisik milik Tahun Anggaran tertentu sebagai file ZIP download.
     */
    public function exportYearMedia(Request $request, int $tahun, StorageHealthService $health)
    {
        abort_unless($request->user()?->canAccessModule('backup', 'read'), 403);

        if ($tahun < 2000 || $tahun > 2100) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Tahun anggaran tidak valid.'], 422)
                : back()->with('error', 'Tahun anggaran tidak valid.');
        }

        $result = $health->exportYearMediaArchive($tahun);
        if (! ($result['success'] ?? false) || empty($result['zip_path']) || ! is_file($result['zip_path'])) {
            $msg = (string) ($result['message'] ?? 'Gagal menyiapkan arsip media.');

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 404)
                : back()->with('error', $msg);
        }

        return Response::download($result['zip_path'], $result['download_name'], [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Memangkas file media fisik milik Tahun Anggaran tertentu dengan verifikasi password akun.
     */
    public function pruneYearMedia(Request $request, StorageHealthService $health): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! $user || ! Hash::check((string) $validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password konfirmasi yang Anda masukkan salah.',
            ], 422);
        }

        $result = $health->pruneYearMedia((int) $validated['tahun']);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * Mengambil status Folder Penyimpanan Eksternal (beserta pindai file internal lama bila diminta).
     */
    public function externalStorageStatus(Request $request, ExternalStorageService $externalStorage): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'read'), 403);

        return response()->json(array_merge(
            ['success' => true],
            $externalStorage->getDetailedStatus($request->boolean('scan_legacy', false)),
        ));
    }

    /**
     * Memvalidasi & menyimpan path Folder Penyimpanan Eksternal lokal mesin.
     */
    public function updateExternalStoragePath(Request $request, ExternalStorageService $externalStorage): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'root_path' => ['required', 'string', 'max:500'],
        ]);

        $result = $externalStorage->saveRootPath((string) $validated['root_path'], $request->user()?->id);
        if (! ($result['success'] ?? false)) {
            return response()->json($result, 422);
        }

        return response()->json(array_merge(
            $result,
            ['status' => $externalStorage->getDetailedStatus(false)],
        ));
    }

    /**
     * Menyalin / memindahkan file upload lama dari storage internal ke Folder Eksternal dengan verifikasi SHA-256.
     */
    public function migrateLegacyStorage(Request $request, ExternalStorageService $externalStorage): JsonResponse
    {
        abort_unless($request->user()?->canAccessModule('backup', 'write'), 403);

        $validated = $request->validate([
            'delete_source' => ['nullable', 'boolean'],
        ]);

        $result = $externalStorage->migrateLegacyFiles((bool) ($validated['delete_source'] ?? false));

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }
}
