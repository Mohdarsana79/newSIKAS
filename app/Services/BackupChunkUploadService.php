<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Throwable;

class BackupChunkUploadService
{
    public const MAX_UPLOAD_BYTES = 10 * 1024 * 1024 * 1024; // 10 GB

    public const DEFAULT_CHUNK_SIZE = 8 * 1024 * 1024; // 8 MB

    public const MAX_CHUNKS = 4096;

    /**
     * @var list<string>
     */
    public const ALLOWED_EXTENSIONS = ['rsv', 'btb', 'sql', 'zip'];

    private const SESSION_TTL_SECONDS = 21600; // 6 jam

    public function getBaseTempDir(): string
    {
        return storage_path('app/temp/restore_uploads');
    }

    /**
     * Memulai sesi upload bertahap (chunked) untuk berkas backup ukuran besar (> 2 GB).
     *
     * @return array{ok: bool, http_status: int, upload_id?: string, chunk_size?: int, total_chunks?: int, message?: string}
     */
    public function initUpload(
        string $filename,
        int $totalSize,
        int $chunkSize,
        int $totalChunks,
        ?int $freeDiskBytesOverride = null,
    ): array {
        $this->pruneExpiredSessions();

        $cleanName = basename(trim($filename));
        $ext = strtolower((string) pathinfo($cleanName, PATHINFO_EXTENSION));
        if ($cleanName === '' || ! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Format berkas tidak valid. Gunakan file .rsv, .btb, .sql, atau .zip.',
            ];
        }

        if ($totalSize < 1 || $totalSize > self::MAX_UPLOAD_BYTES) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Ukuran berkas backup harus antara 1 B hingga 10 GB.',
            ];
        }

        if ($chunkSize < 65536 || $chunkSize > 32 * 1024 * 1024) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Ukuran potongan (chunk_size) harus antara 64 KB hingga 32 MB.',
            ];
        }

        $expectedChunks = (int) ceil($totalSize / $chunkSize);
        if ($totalChunks < 1 || $totalChunks > self::MAX_CHUNKS || $totalChunks !== $expectedChunks) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => "Jumlah potongan tidak sesuai ukuran berkas (diharapkan {$expectedChunks} potongan).",
            ];
        }

        $baseDir = $this->getBaseTempDir();
        if (! is_dir($baseDir) && ! @mkdir($baseDir, 0755, true) && ! is_dir($baseDir)) {
            return [
                'ok' => false,
                'http_status' => 500,
                'message' => 'Gagal menyiapkan direktori sementara upload restore.',
            ];
        }

        // Pre-flight disk check: butuhkan ~2.2x ukuran upload (minimal 100 MB) untuk potongan + penggabungan + ekstrak
        $requiredFreeBytes = max(100 * 1024 * 1024, (int) ceil($totalSize * 2.2));
        $freeDiskBytes = $freeDiskBytesOverride !== null
            ? $freeDiskBytesOverride
            : @disk_free_space($baseDir);

        if (is_int($freeDiskBytes) || is_float($freeDiskBytes)) {
            $freeInt = (int) $freeDiskBytes;
            if ($freeInt < $requiredFreeBytes) {
                $freeFmt = $this->formatBytes($freeInt);
                $reqFmt = $this->formatBytes($requiredFreeBytes);

                return [
                    'ok' => false,
                    'http_status' => 422,
                    'message' => "Ruang penyimpanan disk server tidak mencukupi untuk restore berkas ini. Tersedia: {$freeFmt}, dibutuhkan minimal: {$reqFmt}.",
                ];
            }
        }

        $uploadId = bin2hex(random_bytes(16));
        $sessionDir = $baseDir.DIRECTORY_SEPARATOR.$uploadId;
        if (! @mkdir($sessionDir, 0755, true) && ! is_dir($sessionDir)) {
            return [
                'ok' => false,
                'http_status' => 500,
                'message' => 'Gagal membuat sesi upload sementara.',
            ];
        }

        $meta = [
            'upload_id' => $uploadId,
            'filename' => $cleanName,
            'extension' => $ext,
            'total_size' => $totalSize,
            'chunk_size' => $chunkSize,
            'total_chunks' => $totalChunks,
            'created_at' => time(),
        ];

        file_put_contents(
            $sessionDir.DIRECTORY_SEPARATOR.'meta.json',
            json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        return [
            'ok' => true,
            'http_status' => 200,
            'upload_id' => $uploadId,
            'chunk_size' => $chunkSize,
            'total_chunks' => $totalChunks,
        ];
    }

    /**
     * Menyimpan satu potongan berkas ke direktori sesi secara atomik.
     *
     * @return array{ok: bool, http_status: int, chunk_index?: int, message?: string}
     */
    public function storeChunk(string $uploadId, int $chunkIndex, UploadedFile $chunk): array
    {
        $session = $this->loadSessionMeta($uploadId);
        if (! $session['ok']) {
            return $session;
        }

        $meta = $session['meta'];
        $sessionDir = $session['session_dir'];

        if ($chunkIndex < 0 || $chunkIndex >= (int) $meta['total_chunks']) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Indeks potongan di luar batas sesi upload.',
            ];
        }

        $maxAllowedChunk = (int) $meta['chunk_size'] + 65536;
        $realPath = $chunk->getRealPath();
        $chunkBytes = (int) ($chunk->getSize() ?: ($realPath && is_file($realPath) ? @filesize($realPath) : 0));

        if ($chunkBytes <= 0 || $chunkBytes > $maxAllowedChunk || ! $realPath || ! is_file($realPath)) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Ukuran potongan berkas tidak valid.',
            ];
        }

        $partPath = $sessionDir.DIRECTORY_SEPARATOR.'part_'.$chunkIndex;
        $tmpPath = $partPath.'.'.uniqid('tmp_', true);

        if (! @copy($realPath, $tmpPath) || ! @rename($tmpPath, $partPath)) {
            @unlink($tmpPath);

            return [
                'ok' => false,
                'http_status' => 500,
                'message' => "Gagal menyimpan potongan berkas ke-{$chunkIndex}.",
            ];
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'chunk_index' => $chunkIndex,
        ];
    }

    /**
     * Menggabungkan seluruh potongan secara streaming ke satu file final sambil menghapus part lama.
     *
     * @return array{ok: bool, http_status: int, file_path?: string, filename?: string, size?: int, session_dir?: string, message?: string}
     */
    public function assembleToFile(string $uploadId): array
    {
        $session = $this->loadSessionMeta($uploadId);
        if (! $session['ok']) {
            return $session;
        }

        $meta = $session['meta'];
        $sessionDir = $session['session_dir'];
        $totalChunks = (int) $meta['total_chunks'];
        $expectedSize = (int) $meta['total_size'];
        $ext = (string) ($meta['extension'] ?? 'rsv');

        for ($i = 0; $i < $totalChunks; $i++) {
            $partPath = $sessionDir.DIRECTORY_SEPARATOR.'part_'.$i;
            if (! is_file($partPath)) {
                return [
                    'ok' => false,
                    'http_status' => 422,
                    'message' => 'Potongan berkas belum lengkap (potongan ke-'.($i + 1).' tidak ditemukan).',
                ];
            }
        }

        $assembledPath = $sessionDir.DIRECTORY_SEPARATOR.'assembled.'.$ext;
        $out = @fopen($assembledPath, 'wb');
        if (! $out) {
            return [
                'ok' => false,
                'http_status' => 500,
                'message' => 'Gagal membuka file target penggabungan restore.',
            ];
        }

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = $sessionDir.DIRECTORY_SEPARATOR.'part_'.$i;
                $in = @fopen($partPath, 'rb');
                if (! $in) {
                    throw new \RuntimeException("Gagal membaca potongan ke-{$i}.");
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                @unlink($partPath);
            }
        } catch (Throwable $e) {
            fclose($out);
            @unlink($assembledPath);

            return [
                'ok' => false,
                'http_status' => 500,
                'message' => 'Gagal menggabungkan potongan berkas backup: '.$e->getMessage(),
            ];
        }

        fclose($out);

        $actualSize = (int) (@filesize($assembledPath) ?: 0);
        if ($actualSize !== $expectedSize) {
            @unlink($assembledPath);

            return [
                'ok' => false,
                'http_status' => 422,
                'message' => "Ukuran file hasil penggabungan ({$actualSize} B) tidak sesuai dengan ukuran asli ({$expectedSize} B).",
            ];
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'file_path' => $assembledPath,
            'filename' => (string) $meta['filename'],
            'size' => $actualSize,
            'session_dir' => $sessionDir,
        ];
    }

    public function cleanupSession(string $uploadId): void
    {
        if (preg_match('/^[a-f0-9]{16,64}$/', $uploadId) !== 1) {
            return;
        }

        $sessionDir = $this->getBaseTempDir().DIRECTORY_SEPARATOR.$uploadId;
        if (is_dir($sessionDir)) {
            File::deleteDirectory($sessionDir);
        }
    }

    public function pruneExpiredSessions(): int
    {
        $baseDir = $this->getBaseTempDir();
        if (! is_dir($baseDir)) {
            return 0;
        }

        $cutoff = time() - self::SESSION_TTL_SECONDS;
        $pruned = 0;

        foreach (scandir($baseDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dir = $baseDir.DIRECTORY_SEPARATOR.$entry;
            if (! is_dir($dir) || is_link($dir)) {
                continue;
            }

            $metaFile = $dir.DIRECTORY_SEPARATOR.'meta.json';
            $mtime = is_file($metaFile) ? (int) (@filemtime($metaFile) ?: 0) : (int) (@filemtime($dir) ?: 0);
            if ($mtime > 0 && $mtime < $cutoff) {
                File::deleteDirectory($dir);
                $pruned++;
            }
        }

        return $pruned;
    }

    /**
     * @return array{ok: bool, http_status: int, meta?: array<string, mixed>, session_dir?: string, message?: string}
     */
    protected function loadSessionMeta(string $uploadId): array
    {
        if (preg_match('/^[a-f0-9]{16,64}$/', $uploadId) !== 1) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'ID sesi upload restore tidak valid.',
            ];
        }

        $sessionDir = $this->getBaseTempDir().DIRECTORY_SEPARATOR.$uploadId;
        $metaPath = $sessionDir.DIRECTORY_SEPARATOR.'meta.json';
        if (! is_dir($sessionDir) || ! is_file($metaPath)) {
            return [
                'ok' => false,
                'http_status' => 404,
                'message' => 'Sesi upload restore tidak ditemukan atau sudah kedaluwarsa.',
            ];
        }

        $meta = json_decode((string) file_get_contents($metaPath), true);
        if (! is_array($meta) || empty($meta['total_chunks']) || empty($meta['total_size'])) {
            return [
                'ok' => false,
                'http_status' => 422,
                'message' => 'Metadata sesi upload restore rusak.',
            ];
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'meta' => $meta,
            'session_dir' => $sessionDir,
        ];
    }

    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) max(0, $bytes);
        $i = 0;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }

        return round($size, 2).' '.$units[$i];
    }
}
