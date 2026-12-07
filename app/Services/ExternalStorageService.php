<?php

namespace App\Services;

use App\Exceptions\ExternalStorageNotReadyException;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ExternalStorageService
{
    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PRIVATE = 'private';

    private const LEGACY_PRIVATE_SKIP_DIRS = [
        'public',
        'backups',
        'temp',
    ];

    private const CATEGORY_LABELS = [
        'bap_dokumentasi' => 'Foto Dokumentasi BAP',
        'kop_surat' => 'Kop Surat & Logo',
        'rekening_koran_logos' => 'Logo Bank Rekening Koran',
        'rekening_koran_arsip' => 'Arsip Scan/PDF Rekening Koran',
        'spj_attachments' => 'Lampiran PDF SPJ',
        'sk_surat' => 'Template & Arsip SK/Surat',
        'kwitansi_templates' => 'Template Kwitansi Word/Excel',
        'spj_templates' => 'Template SPJ Word/Excel',
    ];

    public function __construct(private readonly AutoBackupService $autoBackup) {}

    /**
     * Lokasi berkas konfigurasi lokal mesin (tidak tersimpan di database agar aman saat restore DB).
     */
    public function getConfigPath(): string
    {
        $configured = config('filesystems.external_storage_config_path');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return storage_path('app/external_storage.json');
    }

    /**
     * Ambil metadata konfigurasi dari file JSON lokal mesin.
     *
     * @return array{root_path: ?string, updated_at: ?string, updated_by: ?int}
     */
    public function getConfigMeta(): array
    {
        $configPath = $this->getConfigPath();
        if (! is_file($configPath) || ! is_readable($configPath)) {
            return [
                'root_path' => null,
                'updated_at' => null,
                'updated_by' => null,
            ];
        }

        $raw = @file_get_contents($configPath);
        if (! is_string($raw) || trim($raw) === '') {
            return [
                'root_path' => null,
                'updated_at' => null,
                'updated_by' => null,
            ];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [
                'root_path' => null,
                'updated_at' => null,
                'updated_by' => null,
            ];
        }

        $rootPath = isset($decoded['root_path']) && is_string($decoded['root_path'])
            ? trim($decoded['root_path'])
            : null;

        return [
            'root_path' => $rootPath !== '' ? $rootPath : null,
            'updated_at' => isset($decoded['updated_at']) && is_string($decoded['updated_at']) ? $decoded['updated_at'] : null,
            'updated_by' => isset($decoded['updated_by']) ? (int) $decoded['updated_by'] : null,
        ];
    }

    public function getConfiguredRootPath(): ?string
    {
        return $this->getConfigMeta()['root_path'];
    }

    /**
     * Simpan & aktifkan jalur Folder Penyimpanan Eksternal setelah validasi keamanan serta uji tulis nyata.
     *
     * @return array{success: bool, message: string, root_path?: string, public_root?: string, private_root?: string}
     */
    public function saveRootPath(string $rawPath, ?int $userId = null): array
    {
        $check = $this->autoBackup->validateLocalSyncFolder($rawPath);
        if (! ($check['success'] ?? false) || empty($check['resolved_path'])) {
            return [
                'success' => false,
                'message' => (string) ($check['message'] ?? 'Jalur folder eksternal tidak valid.'),
            ];
        }

        $resolvedRoot = (string) $check['resolved_path'];
        $publicRoot = $resolvedRoot.DIRECTORY_SEPARATOR.self::VISIBILITY_PUBLIC;
        $privateRoot = $resolvedRoot.DIRECTORY_SEPARATOR.self::VISIBILITY_PRIVATE;

        foreach ([$publicRoot, $privateRoot] as $subRoot) {
            if (! is_dir($subRoot) && ! @mkdir($subRoot, 0755, true) && ! is_dir($subRoot)) {
                return [
                    'success' => false,
                    'message' => "Gagal membuat subfolder penyimpanan: {$subRoot}",
                ];
            }

            if (! $this->probeWritableDirectory($subRoot)) {
                return [
                    'success' => false,
                    'message' => "Subfolder penyimpanan tidak dapat ditulisi (periksa izin akses / read-only): {$subRoot}",
                ];
            }
        }

        $payload = [
            'version' => '1.0',
            'root_path' => $resolvedRoot,
            'updated_at' => Carbon::now()->toIso8601String(),
            'updated_by' => $userId,
        ];

        $configPath = $this->getConfigPath();
        $configDir = dirname($configPath);
        if (! is_dir($configDir) && ! @mkdir($configDir, 0755, true) && ! is_dir($configDir)) {
            return [
                'success' => false,
                'message' => "Gagal membuat direktori konfigurasi: {$configDir}",
            ];
        }

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || ! $this->atomicWriteFile($configPath, $encoded)) {
            return [
                'success' => false,
                'message' => 'Gagal menyimpan file konfigurasi penyimpanan eksternal.',
            ];
        }

        return [
            'success' => true,
            'message' => "Folder penyimpanan eksternal aktif: {$resolvedRoot}",
            'root_path' => $resolvedRoot,
            'public_root' => $publicRoot,
            'private_root' => $privateRoot,
        ];
    }

    public function clearRootPath(): void
    {
        $configPath = $this->getConfigPath();
        if (is_file($configPath)) {
            @unlink($configPath);
        }
    }

    /**
     * Ringkasan status ringan O(1) untuk shared props Inertia tanpa memindai isi folder.
     *
     * @return array{configured: bool, available: bool, writable: bool, root_path: ?string, message: ?string, updated_at: ?string}
     */
    public function getSharedStatus(): array
    {
        $meta = $this->getConfigMeta();
        $configuredPath = $meta['root_path'];

        if ($configuredPath === null) {
            return [
                'configured' => false,
                'available' => false,
                'writable' => false,
                'root_path' => null,
                'message' => 'Folder penyimpanan eksternal belum diatur.',
                'updated_at' => $meta['updated_at'],
            ];
        }

        $check = $this->autoBackup->validateLocalSyncFolder($configuredPath);
        $available = (bool) ($check['success'] ?? false) && ! empty($check['resolved_path']);
        $writable = $available && is_writable((string) $check['resolved_path']);

        return [
            'configured' => true,
            'available' => $available,
            'writable' => $writable,
            'root_path' => $available ? (string) $check['resolved_path'] : $configuredPath,
            'message' => $available ? null : (string) ($check['message'] ?? 'Folder penyimpanan eksternal tidak tersedia.'),
            'updated_at' => $meta['updated_at'],
        ];
    }

    /**
     * Status lengkap untuk panel pengaturan Backup > Storage, opsional disertai hasil pindai file internal lama.
     *
     * @return array<string, mixed>
     */
    public function getDetailedStatus(bool $includeLegacyScan = false): array
    {
        $shared = $this->getSharedStatus();
        $root = $shared['available'] ? (string) $shared['root_path'] : null;

        $diskFreeBytes = null;
        $diskTotalBytes = null;
        if ($root !== null && is_dir($root)) {
            $free = @disk_free_space($root);
            $total = @disk_total_space($root);
            $diskFreeBytes = $free !== false ? (int) $free : null;
            $diskTotalBytes = $total !== false ? (int) $total : null;
        }

        $publicRoot = $root !== null ? $root.DIRECTORY_SEPARATOR.self::VISIBILITY_PUBLIC : null;
        $privateRoot = $root !== null ? $root.DIRECTORY_SEPARATOR.self::VISIBILITY_PRIVATE : null;

        return array_merge($shared, [
            'config_path' => $this->getConfigPath(),
            'public_root' => $publicRoot,
            'private_root' => $privateRoot,
            'disk_free_bytes' => $diskFreeBytes,
            'disk_total_bytes' => $diskTotalBytes,
            'legacy_internal' => $includeLegacyScan ? $this->scanLegacyInternalFiles() : null,
        ]);
    }

    public function isReadyForWrite(): bool
    {
        $status = $this->getSharedStatus();

        return $status['configured'] && $status['available'] && $status['writable'];
    }

    /**
     * Pastikan Folder Eksternal siap ditulis (fail-closed) sebelum operasi upload/tulis baru.
     */
    public function assertReadyForWrite(): string
    {
        $configuredPath = $this->getConfiguredRootPath();
        if ($configuredPath === null) {
            throw ExternalStorageNotReadyException::notConfigured();
        }

        $check = $this->autoBackup->validateLocalSyncFolder($configuredPath);
        if (! ($check['success'] ?? false) || empty($check['resolved_path'])) {
            throw ExternalStorageNotReadyException::unavailable(
                $configuredPath,
                (string) ($check['message'] ?? null)
            );
        }

        $resolvedRoot = (string) $check['resolved_path'];
        foreach ([self::VISIBILITY_PUBLIC, self::VISIBILITY_PRIVATE] as $vis) {
            $subRoot = $resolvedRoot.DIRECTORY_SEPARATOR.$vis;
            if (! is_dir($subRoot) && ! @mkdir($subRoot, 0755, true) && ! is_dir($subRoot)) {
                throw ExternalStorageNotReadyException::unavailable($resolvedRoot, "Tidak dapat membuat subfolder {$vis}");
            }
            if (! is_writable($subRoot)) {
                throw ExternalStorageNotReadyException::unavailable($resolvedRoot, "Subfolder {$vis} tidak memiliki izin tulis");
            }
        }

        return $resolvedRoot;
    }

    /**
     * Disk Filesystem Laravel dinamis yang menunjuk ke subfolder eksternal ({root}/public atau {root}/private).
     */
    public function diskForWrite(string $visibility = self::VISIBILITY_PRIVATE): Filesystem
    {
        $vis = $this->normalizeVisibility($visibility);
        if ($this->isDiskFakedInTests($vis)) {
            return Storage::disk($vis === self::VISIBILITY_PUBLIC ? 'public' : 'local');
        }

        $root = $this->assertReadyForWrite();

        return Storage::build([
            'driver' => 'local',
            'root' => $root.DIRECTORY_SEPARATOR.$vis,
            'throw' => false,
        ]);
    }

    /**
     * Normalisasi path relatif & cegah null-byte, absolute path, maupun path traversal (..).
     */
    public function normalizeRelativePath(?string $relativePath, string $visibility = self::VISIBILITY_PRIVATE): ?string
    {
        if (! is_string($relativePath) || str_contains($relativePath, "\0")) {
            return null;
        }

        $cleaned = str_replace('\\', '/', trim($relativePath));
        $cleaned = ltrim($cleaned, '/');
        if ($cleaned === '') {
            return null;
        }

        if ($this->normalizeVisibility($visibility) === self::VISIBILITY_PUBLIC) {
            $cleaned = (string) preg_replace('/^public\//i', '', $cleaned);
        }

        if (preg_match('/^[a-zA-Z]:/', $cleaned) === 1) {
            return null;
        }

        $segments = explode('/', $cleaned);
        $safeSegments = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
            $safeSegments[] = $segment;
        }

        return implode('/', $safeSegments);
    }

    /**
     * Resolusi jalur file untuk pembacaan: cek Folder Eksternal terlebih dahulu, lalu fallback ke storage internal lama.
     */
    public function resolveReadPath(string $visibility, ?string $relativePath): ?string
    {
        $vis = $this->normalizeVisibility($visibility);
        $normalized = $this->normalizeRelativePath($relativePath, $vis);
        if ($normalized === null) {
            return null;
        }

        if ($this->isDiskFakedInTests($vis)) {
            $disk = Storage::disk($vis === self::VISIBILITY_PUBLIC ? 'public' : 'local');

            return $disk->exists($normalized) ? $disk->path($normalized) : null;
        }

        $externalRoot = $this->getAvailableSubRoot($vis);
        if ($externalRoot !== null) {
            $candidate = $this->resolveSafeExistingFile($externalRoot, $normalized);
            if ($candidate !== null) {
                return $candidate;
            }
        }

        $internalRoot = $this->getInternalSubRoot($vis);

        return $this->resolveSafeExistingFile($internalRoot, $normalized);
    }

    /**
     * Helper statis untuk template Blade PDF agar aset publik (kop/logo/foto) tetap terbaca dari Folder Eksternal atau fallback internal.
     */
    public static function publicAssetPathForPdf(?string $relativePath): string
    {
        $resolved = app(self::class)->resolveReadPath(self::VISIBILITY_PUBLIC, $relativePath);
        if ($resolved !== null) {
            return $resolved;
        }

        $normalized = ltrim(str_replace('\\', '/', trim((string) $relativePath)), '/');
        $normalized = (string) preg_replace('/^public\//i', '', $normalized);

        return public_path('storage/'.$normalized);
    }

    /**
     * Resolusi gambar publik (kop/logo) menjadi data URI base64 agar selalu tampil di DomPDF tanpa terhalang chroot drive eksternal.
     */
    public static function resolvePublicImageDataUri(?string $relativePath): ?string
    {
        $resolved = app(self::class)->resolveReadPath(self::VISIBILITY_PUBLIC, $relativePath);
        if ($resolved === null || ! is_file($resolved) || ! is_readable($resolved)) {
            return null;
        }

        $mime = @mime_content_type($resolved) ?: '';
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        $bytes = @file_get_contents($resolved);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * Helper statis untuk atribut src gambar pada template Blade PDF (data URI base64 dari Folder Eksternal/fallback).
     */
    public static function publicImageDataUriForPdf(?string $relativePath): string
    {
        return self::resolvePublicImageDataUri($relativePath) ?? self::publicAssetPathForPdf($relativePath);
    }

    public function exists(string $visibility, ?string $relativePath): bool
    {
        return $this->resolveReadPath($visibility, $relativePath) !== null;
    }

    public function get(string $visibility, ?string $relativePath): ?string
    {
        $path = $this->resolveReadPath($visibility, $relativePath);
        if ($path === null) {
            return null;
        }

        $contents = @file_get_contents($path);

        return is_string($contents) ? $contents : null;
    }

    public function put(string $visibility, string $relativePath, string $contents): string
    {
        $vis = $this->normalizeVisibility($visibility);
        $normalized = $this->normalizeRelativePath($relativePath, $vis);
        if ($normalized === null) {
            throw new \InvalidArgumentException('Jalur berkas relatif tidak valid.');
        }

        $disk = $this->diskForWrite($vis);
        $written = $disk->put($normalized, $contents);
        if (! $written) {
            throw new \RuntimeException("Gagal menulis berkas ke penyimpanan eksternal: {$normalized}");
        }

        return $normalized;
    }

    public function storeUploadedFile(
        UploadedFile $file,
        string $directory,
        string $visibility = self::VISIBILITY_PRIVATE,
        ?string $filename = null
    ): string {
        $vis = $this->normalizeVisibility($visibility);
        $normalizedDir = trim(str_replace('\\', '/', trim($directory)), '/');
        if ($normalizedDir === '' || str_contains($normalizedDir, '..')) {
            throw new \InvalidArgumentException('Direktori tujuan penyimpanan tidak valid.');
        }

        $disk = $this->diskForWrite($vis);

        if ($filename !== null && trim($filename) !== '') {
            $safeName = basename(trim($filename));
            $stored = $disk->putFileAs($normalizedDir, $file, $safeName);
        } else {
            $stored = $disk->putFile($normalizedDir, $file);
        }

        if (! is_string($stored) || $stored === '') {
            throw new \RuntimeException('Gagal menyimpan berkas unggahan ke penyimpanan eksternal.');
        }

        return str_replace('\\', '/', $stored);
    }

    /**
     * Hapus berkas baik di Folder Eksternal maupun sisa di storage internal lama (agar tidak muncul kembali lewat fallback).
     */
    public function delete(string $visibility, ?string $relativePath): bool
    {
        $vis = $this->normalizeVisibility($visibility);
        $normalized = $this->normalizeRelativePath($relativePath, $vis);
        if ($normalized === null) {
            return false;
        }

        if ($this->isDiskFakedInTests($vis)) {
            $disk = Storage::disk($vis === self::VISIBILITY_PUBLIC ? 'public' : 'local');

            return $disk->exists($normalized) ? $disk->delete($normalized) : false;
        }

        $deleted = false;

        $externalRoot = $this->getAvailableSubRoot($vis);
        if ($externalRoot !== null) {
            $extFile = $this->resolveSafeExistingFile($externalRoot, $normalized);
            if ($extFile !== null && @unlink($extFile)) {
                $deleted = true;
            }
        }

        $internalRoot = $this->getInternalSubRoot($vis);
        $intFile = $this->resolveSafeExistingFile($internalRoot, $normalized);
        if ($intFile !== null && @unlink($intFile)) {
            $deleted = true;
        }

        return $deleted;
    }

    /**
     * Daftar direktori yang diizinkan pada DomPDF chroot (aplikasi + Folder Eksternal bila aktif).
     *
     * @return list<string>
     */
    public function dompdfChrootPaths(): array
    {
        $paths = [
            base_path(),
            public_path(),
            storage_path('app/public'),
        ];

        $status = $this->getSharedStatus();
        if ($status['available'] && ! empty($status['root_path'])) {
            $root = (string) $status['root_path'];
            $paths[] = $root;
            $publicSub = $root.DIRECTORY_SEPARATOR.self::VISIBILITY_PUBLIC;
            if (is_dir($publicSub)) {
                $paths[] = $publicSub;
            }
        }

        if ($this->isDiskFakedInTests(self::VISIBILITY_PUBLIC)) {
            $paths[] = rtrim(Storage::disk('public')->path(''), '\\/');
        }

        return array_values(array_unique($paths));
    }

    /**
     * Pindai sisa file upload lama yang masih tersimpan di storage/app/{public|private}.
     *
     * @return array{
     *     files_count: int,
     *     total_bytes: int,
     *     by_category: list<array{key: string, label: string, visibility: string, files: int, bytes: int}>
     * }
     */
    public function scanLegacyInternalFiles(): array
    {
        $entries = $this->collectLegacyEntries();
        $totalBytes = 0;
        $grouped = [];

        foreach ($entries as $entry) {
            $totalBytes += $entry['size'];
            $catKey = $entry['visibility'].':'.$entry['category'];
            if (! isset($grouped[$catKey])) {
                $grouped[$catKey] = [
                    'key' => $entry['category'],
                    'label' => $this->categoryLabel($entry['category']),
                    'visibility' => $entry['visibility'],
                    'files' => 0,
                    'bytes' => 0,
                ];
            }
            $grouped[$catKey]['files']++;
            $grouped[$catKey]['bytes'] += $entry['size'];
        }

        usort($grouped, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);

        return [
            'files_count' => count($entries),
            'total_bytes' => $totalBytes,
            'by_category' => array_values($grouped),
        ];
    }

    /**
     * Salin file lama dari storage internal ke Folder Eksternal dengan verifikasi ukuran & SHA-256.
     * Sumber internal hanya dihapus jika $deleteSourceAfterVerify bernilai true DAN verifikasi cocok.
     *
     * @return array{
     *     success: bool,
     *     message: string,
     *     scanned_files: int,
     *     copied_files: int,
     *     copied_bytes: int,
     *     skipped_identical: int,
     *     deleted_sources: int,
     *     failed_count: int,
     *     failed_files: list<array{path: string, reason: string}>,
     *     remaining_legacy: array<string, mixed>
     * }
     */
    public function migrateLegacyFiles(bool $deleteSourceAfterVerify = false): array
    {
        $externalRoot = $this->assertReadyForWrite();
        $entries = $this->collectLegacyEntries();

        $copiedFiles = 0;
        $copiedBytes = 0;
        $skippedIdentical = 0;
        $deletedSources = 0;
        $failedFiles = [];

        foreach ($entries as $entry) {
            $src = $entry['absolute_path'];
            $rel = $entry['relative_path'];
            $vis = $entry['visibility'];
            $dest = $externalRoot.DIRECTORY_SEPARATOR.$vis.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $destDir = dirname($dest);

            if (! is_file($src) || ! is_readable($src)) {
                $failedFiles[] = ['path' => "{$vis}/{$rel}", 'reason' => 'Berkas sumber tidak dapat dibaca.'];
                continue;
            }

            if (! is_dir($destDir) && ! @mkdir($destDir, 0755, true) && ! is_dir($destDir)) {
                $failedFiles[] = ['path' => "{$vis}/{$rel}", 'reason' => 'Gagal membuat folder tujuan eksternal.'];
                continue;
            }

            if (is_file($dest) && $this->filesMatchIntegrity($src, $dest)) {
                $skippedIdentical++;
                if ($deleteSourceAfterVerify && @unlink($src)) {
                    $deletedSources++;
                }
                continue;
            }

            if (! @copy($src, $dest)) {
                $failedFiles[] = ['path' => "{$vis}/{$rel}", 'reason' => 'Gagal menyalin berkas ke folder eksternal.'];
                continue;
            }

            if (! $this->filesMatchIntegrity($src, $dest)) {
                @unlink($dest);
                $failedFiles[] = ['path' => "{$vis}/{$rel}", 'reason' => 'Verifikasi ukuran atau hash SHA-256 tidak cocok.'];
                continue;
            }

            $copiedFiles++;
            $copiedBytes += $entry['size'];

            if ($deleteSourceAfterVerify && @unlink($src)) {
                $deletedSources++;
            }
        }

        if ($deleteSourceAfterVerify) {
            $this->pruneEmptySubdirectories($this->getInternalSubRoot(self::VISIBILITY_PUBLIC));
            $this->pruneEmptySubdirectories($this->getInternalSubRoot(self::VISIBILITY_PRIVATE), self::LEGACY_PRIVATE_SKIP_DIRS);
        }

        $remaining = $this->scanLegacyInternalFiles();
        $failedCount = count($failedFiles);

        $message = $failedCount === 0
            ? "Migrasi selesai: {$copiedFiles} berkas disalin, {$skippedIdentical} berkas sudah identik di tujuan"
                .($deleteSourceAfterVerify ? ", {$deletedSources} berkas sumber internal dibersihkan." : '.')
            : "Migrasi selesai dengan {$failedCount} berkas gagal: {$copiedFiles} disalin, {$skippedIdentical} identik.";

        return [
            'success' => $failedCount === 0,
            'message' => $message,
            'scanned_files' => count($entries),
            'copied_files' => $copiedFiles,
            'copied_bytes' => $copiedBytes,
            'skipped_identical' => $skippedIdentical,
            'deleted_sources' => $deletedSources,
            'failed_count' => $failedCount,
            'failed_files' => $failedFiles,
            'remaining_legacy' => $remaining,
        ];
    }

    private function normalizeVisibility(string $visibility): string
    {
        return strtolower(trim($visibility)) === self::VISIBILITY_PUBLIC
            ? self::VISIBILITY_PUBLIC
            : self::VISIBILITY_PRIVATE;
    }

    /**
     * Izinkan test PHPUnit lama yang memanggil Storage::fake('public'|'local') tetap berjalan terisolasi,
     * kecuali ketika test secara eksplisit mengonfigurasi filesystems.external_storage_config_path.
     */
    private function isDiskFakedInTests(string $visibility): bool
    {
        if (! app()->runningUnitTests()) {
            return false;
        }

        $customConfig = config('filesystems.external_storage_config_path');
        if (is_string($customConfig) && trim($customConfig) !== '') {
            return false;
        }

        $diskName = $this->normalizeVisibility($visibility) === self::VISIBILITY_PUBLIC ? 'public' : 'local';
        $diskRoot = str_replace('\\', '/', Storage::disk($diskName)->path(''));

        return str_contains($diskRoot, 'framework/testing/disks/');
    }

    private function getAvailableSubRoot(string $visibility): ?string
    {
        $configuredPath = $this->getConfiguredRootPath();
        if ($configuredPath === null) {
            return null;
        }

        $check = $this->autoBackup->validateLocalSyncFolder($configuredPath);
        if (! ($check['success'] ?? false) || empty($check['resolved_path'])) {
            return null;
        }

        $subRoot = (string) $check['resolved_path'].DIRECTORY_SEPARATOR.$this->normalizeVisibility($visibility);

        return is_dir($subRoot) ? $subRoot : null;
    }

    private function getInternalSubRoot(string $visibility): string
    {
        $vis = $this->normalizeVisibility($visibility);
        $override = $vis === self::VISIBILITY_PUBLIC
            ? config('filesystems.external_storage_internal_public_root')
            : config('filesystems.external_storage_internal_private_root');

        if (is_string($override) && trim($override) !== '') {
            return rtrim(trim($override), '\\/');
        }

        return $vis === self::VISIBILITY_PUBLIC
            ? storage_path('app/public')
            : storage_path('app/private');
    }

    private function resolveSafeExistingFile(string $baseRoot, string $normalizedRelative): ?string
    {
        $realBase = @realpath($baseRoot);
        if ($realBase === false || ! is_dir($realBase)) {
            return null;
        }

        $candidate = $realBase.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $normalizedRelative);
        $realCandidate = @realpath($candidate);
        if ($realCandidate === false || ! is_file($realCandidate)) {
            return null;
        }

        if (! $this->isPathInsideBase($realCandidate, $realBase)) {
            return null;
        }

        return $realCandidate;
    }

    private function isPathInsideBase(string $path, string $base): bool
    {
        $normPath = rtrim(str_replace('\\', '/', $path), '/');
        $normBase = rtrim(str_replace('\\', '/', $base), '/');

        if (DIRECTORY_SEPARATOR === '\\') {
            $normPath = strtolower($normPath);
            $normBase = strtolower($normBase);
        }

        return $normPath === $normBase || str_starts_with($normPath, $normBase.'/');
    }

    private function probeWritableDirectory(string $directory): bool
    {
        $probeFile = $directory.DIRECTORY_SEPARATOR.'.sikas_write_test_'.str_replace('.', '', uniqid('', true));
        $written = @file_put_contents($probeFile, 'ok');
        if ($written === false) {
            return false;
        }
        @unlink($probeFile);

        return true;
    }

    private function atomicWriteFile(string $path, string $contents): bool
    {
        $dir = dirname($path);
        $tmpPath = $dir.DIRECTORY_SEPARATOR.'.tmp_'.basename($path).'_'.str_replace('.', '', uniqid('', true));

        if (@file_put_contents($tmpPath, $contents, LOCK_EX) !== false) {
            if (@rename($tmpPath, $path)) {
                return true;
            }
            @unlink($tmpPath);
        }

        return @file_put_contents($path, $contents, LOCK_EX) !== false;
    }

    /**
     * @return list<array{visibility: string, relative_path: string, absolute_path: string, size: int, category: string}>
     */
    private function collectLegacyEntries(): array
    {
        $entries = [];
        $this->collectDirectoryEntries(
            $this->getInternalSubRoot(self::VISIBILITY_PUBLIC),
            self::VISIBILITY_PUBLIC,
            [],
            $entries
        );
        $this->collectDirectoryEntries(
            $this->getInternalSubRoot(self::VISIBILITY_PRIVATE),
            self::VISIBILITY_PRIVATE,
            self::LEGACY_PRIVATE_SKIP_DIRS,
            $entries
        );

        return $entries;
    }

    /**
     * @param  list<string>  $skipTopDirs
     * @param  list<array{visibility: string, relative_path: string, absolute_path: string, size: int, category: string}>  $entries
     */
    private function collectDirectoryEntries(string $rootDir, string $visibility, array $skipTopDirs, array &$entries): void
    {
        $realRoot = @realpath($rootDir);
        if ($realRoot === false || ! is_dir($realRoot)) {
            return;
        }

        $normalizedRoot = rtrim(str_replace('\\', '/', $realRoot), '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }

            $fileName = $fileInfo->getFilename();
            if ($fileName === '.gitignore' || $fileName === 'external_storage.json') {
                continue;
            }

            $absPath = (string) $fileInfo->getPathname();
            $normalizedPath = str_replace('\\', '/', $absPath);
            $relPath = ltrim(substr($normalizedPath, strlen($normalizedRoot)), '/');
            if ($relPath === '') {
                continue;
            }

            $topSegment = explode('/', $relPath)[0];
            if ($topSegment !== '' && in_array(strtolower($topSegment), $skipTopDirs, true)) {
                continue;
            }

            $size = (int) ($fileInfo->getSize() ?: 0);

            $entries[] = [
                'visibility' => $visibility,
                'relative_path' => $relPath,
                'absolute_path' => $absPath,
                'size' => $size,
                'category' => str_contains($relPath, '/') ? $topSegment : 'lainnya',
            ];
        }
    }

    private function filesMatchIntegrity(string $src, string $dest): bool
    {
        $srcSize = @filesize($src);
        $destSize = @filesize($dest);
        if ($srcSize === false || $destSize === false || $srcSize !== $destSize) {
            return false;
        }

        $srcHash = @hash_file('sha256', $src);
        $destHash = @hash_file('sha256', $dest);

        return is_string($srcHash) && is_string($destHash) && hash_equals($srcHash, $destHash);
    }

    /**
     * @param  list<string>  $skipTopDirs
     */
    private function pruneEmptySubdirectories(string $rootDir, array $skipTopDirs = []): void
    {
        $realRoot = @realpath($rootDir);
        if ($realRoot === false || ! is_dir($realRoot)) {
            return;
        }

        $normalizedRoot = rtrim(str_replace('\\', '/', $realRoot), '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isDir()) {
                continue;
            }

            $dirPath = (string) $fileInfo->getPathname();
            $relPath = ltrim(substr(str_replace('\\', '/', $dirPath), strlen($normalizedRoot)), '/');
            if ($relPath === '') {
                continue;
            }

            $topSegment = explode('/', $relPath)[0];
            if ($topSegment !== '' && in_array(strtolower($topSegment), $skipTopDirs, true)) {
                continue;
            }

            $items = @scandir($dirPath);
            if (is_array($items) && count($items) <= 2) {
                @rmdir($dirPath);
            }
        }
    }

    private function categoryLabel(string $category): string
    {
        return self::CATEGORY_LABELS[$category] ?? ucwords(str_replace(['_', '-'], ' ', $category));
    }
}
