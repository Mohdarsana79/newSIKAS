<?php

namespace App\Services;

use App\Config\VariantConfig;
use App\Http\Controllers\DatabaseController;
use App\Models\RekeningKoranArsip;
use App\Models\SkDokumen;
use App\Models\SpjExternalAttachment;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

class StorageHealthService
{
    private const TEMP_MIN_GUARD_SECONDS = 600; // Selalu lindungi file temp < 10 menit agar tidak menabrak request aktif

    /**
     * @param  array<string, string>|null  $pathOverrides
     * @return array{
     *   public: string,
     *   private: string,
     *   backups: string,
     *   temp: string,
     *   arkas_uploads: string,
     *   arkas_engine: string,
     *   libreoffice: string
     * }
     */
    protected function resolvePaths(?array $pathOverrides = null): array
    {
        $overrides = $pathOverrides ?? [];

        $defaultPublic = storage_path('app/public');
        $defaultPrivate = storage_path('app/private');

        if (! isset($overrides['public']) || ! isset($overrides['private'])) {
            $extStatus = app(ExternalStorageService::class)->getSharedStatus();
            if (($extStatus['available'] ?? false) && ! empty($extStatus['root_path'])) {
                $extRoot = rtrim((string) $extStatus['root_path'], '\\/');
                $extPublic = $extRoot.DIRECTORY_SEPARATOR.ExternalStorageService::VISIBILITY_PUBLIC;
                $extPrivate = $extRoot.DIRECTORY_SEPARATOR.ExternalStorageService::VISIBILITY_PRIVATE;
                if (is_dir($extPublic)) {
                    $defaultPublic = $extPublic;
                }
                if (is_dir($extPrivate)) {
                    $defaultPrivate = $extPrivate;
                }
            }
        }

        return [
            'public' => rtrim((string) ($overrides['public'] ?? $defaultPublic), '\\/'),
            'private' => rtrim((string) ($overrides['private'] ?? $defaultPrivate), '\\/'),
            'backups' => rtrim((string) ($overrides['backups'] ?? storage_path('app/backups')), '\\/'),
            'temp' => rtrim((string) ($overrides['temp'] ?? storage_path('app/temp')), '\\/'),
            'arkas_uploads' => rtrim((string) ($overrides['arkas_uploads'] ?? storage_path('app/arkas_uploads')), '\\/'),
            'arkas_engine' => rtrim((string) ($overrides['arkas_engine'] ?? storage_path('app/arkas_engine')), '\\/'),
            'libreoffice' => rtrim((string) ($overrides['libreoffice'] ?? storage_path('app/libreoffice')), '\\/'),
        ];
    }

    /**
     * Menghasilkan ringkasan kesehatan storage, rincian 9 kategori, potensi pembersihan temp/orphan, dan media per tahun anggaran.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return array<string, mixed>
     */
    public function getStorageOverview(int $dbSizeBytes = 0, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $safeDbBytes = max(0, $dbSizeBytes);

        // 1. Kesehatan disk (utamakan drive folder eksternal jika aktif, fallback ke drive aplikasi)
        $probeDir = ($pathOverrides === null && is_dir($paths['public']))
            ? $paths['public']
            : (is_dir($paths['backups']) ? $paths['backups'] : storage_path('app'));
        $diskTotal = @disk_total_space($probeDir);
        $diskFree = @disk_free_space($probeDir);
        $diskTotalBytes = (is_int($diskTotal) || is_float($diskTotal)) ? max(0, (int) $diskTotal) : 0;
        $diskFreeBytes = (is_int($diskFree) || is_float($diskFree)) ? max(0, (int) $diskFree) : 0;
        $diskUsedBytes = max(0, $diskTotalBytes - $diskFreeBytes);
        $diskUsedPct = $diskTotalBytes > 0 ? round(($diskUsedBytes / $diskTotalBytes) * 100, 1) : 0.0;
        $diskStatus = $diskUsedPct >= 90 ? 'critical' : ($diskUsedPct >= 75 ? 'warning' : 'healthy');

        // 2. Scan 9 kategori
        $backupsStat = $this->scanDirStats($paths['backups']);
        $bapStat = $this->scanDirStats($paths['public'].DIRECTORY_SEPARATOR.'bap_dokumentasi');
        $rkStat = $this->scanDirStats($paths['private'].DIRECTORY_SEPARATOR.'rekening_koran_arsip');
        $spjAttStat = $this->scanDirStats($paths['private'].DIRECTORY_SEPARATOR.'spj_attachments');
        $skArchStat = $this->scanDirStats($paths['private'].DIRECTORY_SEPARATOR.'sk_surat'.DIRECTORY_SEPARATOR.'archives');

        $essPublicStat = $this->scanDirStats($paths['public'], DatabaseController::HEAVY_MEDIA_PUBLIC_EXCLUDES);
        $essPrivateStat = $this->scanDirStats(
            $paths['private'],
            array_merge(['public'], DatabaseController::HEAVY_MEDIA_PRIVATE_EXCLUDES)
        );
        $templatesStat = [
            'bytes' => $essPublicStat['bytes'] + $essPrivateStat['bytes'],
            'files' => $essPublicStat['files'] + $essPrivateStat['files'],
        ];

        $tempStat = $this->scanDirStats($paths['temp']);
        $arkasUpStat = $this->scanDirStats($paths['arkas_uploads']);
        $arkasEngStat = $this->scanDirStats($paths['arkas_engine']);
        $libreStat = $this->scanDirStats($paths['libreoffice']);
        $systemStat = [
            'bytes' => $arkasUpStat['bytes'] + $arkasEngStat['bytes'] + $libreStat['bytes'],
            'files' => $arkasUpStat['files'] + $arkasEngStat['files'] + $libreStat['files'],
        ];

        $totalManagedBytes = $safeDbBytes
            + $backupsStat['bytes']
            + $bapStat['bytes']
            + $rkStat['bytes']
            + $spjAttStat['bytes']
            + $skArchStat['bytes']
            + $templatesStat['bytes']
            + $tempStat['bytes']
            + $systemStat['bytes'];

        $categories = [
            [
                'key' => 'database',
                'label' => 'Database PostgreSQL',
                'group' => 'essential',
                'files' => 1,
                'bytes' => $safeDbBytes,
                'formatted' => $this->formatBytes($safeDbBytes),
                'description' => 'Data transaksi RKAS, BKU, Pajak, Kwitansi, PTK, dan pengaturan aplikasi.',
            ],
            [
                'key' => 'backups',
                'label' => 'Arsip Backup (.rsv / .sql)',
                'group' => 'backup',
                'files' => $backupsStat['files'],
                'bytes' => $backupsStat['bytes'],
                'formatted' => $this->formatBytes($backupsStat['bytes']),
                'description' => 'Berkas cadangan manual & auto-backup di storage/app/backups.',
            ],
            [
                'key' => 'bap_dokumentasi',
                'label' => 'Foto Dokumentasi BAP',
                'group' => 'heavy_media',
                'files' => $bapStat['files'],
                'bytes' => $bapStat['bytes'],
                'formatted' => $this->formatBytes($bapStat['bytes']),
                'description' => 'Foto dokumentasi pemeriksaan barang/jasa lintas varian.',
            ],
            [
                'key' => 'rekening_koran_arsip',
                'label' => 'Arsip Rekening Koran (PDF/Scan)',
                'group' => 'heavy_media',
                'files' => $rkStat['files'],
                'bytes' => $rkStat['bytes'],
                'formatted' => $this->formatBytes($rkStat['bytes']),
                'description' => 'Unggahan PDF & gambar scan Rekening Koran bank.',
            ],
            [
                'key' => 'spj_attachments',
                'label' => 'Lampiran PDF Eksternal SPJ',
                'group' => 'heavy_media',
                'files' => $spjAttStat['files'],
                'bytes' => $spjAttStat['bytes'],
                'formatted' => $this->formatBytes($spjAttStat['bytes']),
                'description' => 'Dokumen PDF eksternal BAB V pada Cetak SPJ Gabungan.',
            ],
            [
                'key' => 'sk_surat_archives',
                'label' => 'Arsip Scan SK & Surat Fisik',
                'group' => 'heavy_media',
                'files' => $skArchStat['files'],
                'bytes' => $skArchStat['bytes'],
                'formatted' => $this->formatBytes($skArchStat['bytes']),
                'description' => 'Scan surat resmi bertanda tangan dan berstempel basah.',
            ],
            [
                'key' => 'templates_and_assets',
                'label' => 'Kop Surat, Logo & Template Word/Excel',
                'group' => 'essential',
                'files' => $templatesStat['files'],
                'bytes' => $templatesStat['bytes'],
                'formatted' => $this->formatBytes($templatesStat['bytes']),
                'description' => 'Aset ringan esensial yang selalu disertakan pada Backup Ringan.',
            ],
            [
                'key' => 'temp',
                'label' => 'Berkas Temporer (temp)',
                'group' => 'temp',
                'files' => $tempStat['files'],
                'bytes' => $tempStat['bytes'],
                'formatted' => $this->formatBytes($tempStat['bytes']),
                'description' => 'Sisa proses generator PDF/ZIP/chunked upload sementara.',
            ],
            [
                'key' => 'system_engines',
                'label' => 'Engine & Database ARKAS',
                'group' => 'system',
                'files' => $systemStat['files'],
                'bytes' => $systemStat['bytes'],
                'formatted' => $this->formatBytes($systemStat['bytes']),
                'description' => 'LibreOffice portable dan salinan arkas.db aktif.',
            ],
        ];

        foreach ($categories as &$cat) {
            $cat['percent'] = $totalManagedBytes > 0
                ? round(($cat['bytes'] / $totalManagedBytes) * 100, 1)
                : 0.0;
        }
        unset($cat);

        // 3. Ringkasan pembersihan aman (temp > 24 jam + orphan > 1 jam)
        $cleanableTemp = $this->scanCleanableTempEntries(24, $paths);
        $tempCleanableBytes = array_sum(array_column($cleanableTemp, 'size'));

        $orphans = $this->scanOrphanMediaFiles(3600, $paths);
        $orphanBytes = array_sum(array_column($orphans, 'size'));
        $orphanSamples = array_map(
            static fn (array $o): string => $o['disk'].'/'.$o['relative_path'].' ('.$o['size_formatted'].')',
            array_slice($orphans, 0, 20),
        );

        // 4. Rincian media per tahun anggaran
        $yearlyMedia = $this->buildYearlyMediaBreakdown($paths);

        return [
            'disk' => [
                'total_bytes' => $diskTotalBytes,
                'total_formatted' => $this->formatBytes($diskTotalBytes),
                'free_bytes' => $diskFreeBytes,
                'free_formatted' => $this->formatBytes($diskFreeBytes),
                'used_bytes' => $diskUsedBytes,
                'used_formatted' => $this->formatBytes($diskUsedBytes),
                'used_percent' => $diskUsedPct,
                'status' => $diskStatus,
            ],
            'total_managed_bytes' => $totalManagedBytes,
            'total_managed_formatted' => $this->formatBytes($totalManagedBytes),
            'categories' => $categories,
            'cleanup_summary' => [
                'temp_cleanable_count' => count($cleanableTemp),
                'temp_cleanable_bytes' => $tempCleanableBytes,
                'temp_cleanable_formatted' => $this->formatBytes($tempCleanableBytes),
                'orphan_count' => count($orphans),
                'orphan_bytes' => $orphanBytes,
                'orphan_formatted' => $this->formatBytes($orphanBytes),
                'orphan_samples' => $orphanSamples,
            ],
            'yearly_media' => $yearlyMedia,
        ];
    }

    /**
     * Mengumpulkan seluruh path relatif file media berat yang masih dirujuk aktif di database lintas 5 varian BOSP.
     *
     * @return array{public: array<string, true>, private: array<string, true>}
     */
    public function collectReferencedHeavyMediaPaths(): array
    {
        $publicRefs = [];
        $privateRefs = [];

        // 1. BAP foto_dokumentasi pada 5 varian
        foreach (VariantConfig::VARIANTS as $variant) {
            try {
                $bapClass = VariantConfig::getModelClass('bap', $variant);
                $table = (new $bapClass)->getTable();
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $rows = $bapClass::query()->whereNotNull('foto_dokumentasi')->get(['id', 'foto_dokumentasi']);
                foreach ($rows as $row) {
                    $photos = $row->foto_dokumentasi;
                    if (! is_array($photos)) {
                        continue;
                    }
                    foreach ($photos as $photo) {
                        if (is_array($photo) && ! empty($photo['path']) && is_string($photo['path'])) {
                            $norm = $this->normalizeRelativePath($photo['path']);
                            if ($norm !== '') {
                                $publicRefs[$norm] = true;
                            }
                        }
                    }
                }
            } catch (Throwable) {
                // Abaikan jika tabel varian tertentu belum ada
            }
        }

        // 2. Rekening Koran Arsip
        try {
            if (Schema::hasTable('rekening_koran_arsips')) {
                $paths = RekeningKoranArsip::query()->whereNotNull('file_path')->pluck('file_path');
                foreach ($paths as $p) {
                    if (is_string($p)) {
                        $norm = $this->normalizeRelativePath($p);
                        if ($norm !== '') {
                            $privateRefs[$norm] = true;
                        }
                    }
                }
            }
        } catch (Throwable) {
        }

        // 3. Lampiran PDF Eksternal SPJ
        try {
            if (Schema::hasTable('spj_external_attachments')) {
                $paths = SpjExternalAttachment::query()->whereNotNull('file_path')->pluck('file_path');
                foreach ($paths as $p) {
                    if (is_string($p)) {
                        $norm = $this->normalizeRelativePath($p);
                        if ($norm !== '') {
                            $privateRefs[$norm] = true;
                        }
                    }
                }
            }
        } catch (Throwable) {
        }

        // 4. SK & Surat Arsip
        try {
            if (Schema::hasTable('sk_dokumens')) {
                $paths = SkDokumen::query()->whereNotNull('file_path')->pluck('file_path');
                foreach ($paths as $p) {
                    if (is_string($p)) {
                        $norm = $this->normalizeRelativePath($p);
                        if ($norm !== '') {
                            $privateRefs[$norm] = true;
                        }
                    }
                }
            }
        } catch (Throwable) {
        }

        return [
            'public' => $publicRefs,
            'private' => $privateRefs,
        ];
    }

    /**
     * Memindai file media berat yang tidak lagi dirujuk oleh record DB mana pun dan melewati masa tenggang.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return list<array{disk: string, relative_path: string, full_path: string, size: int, size_formatted: string, mtime: int}>
     */
    public function scanOrphanMediaFiles(int $minAgeSeconds = 3600, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $refs = $this->collectReferencedHeavyMediaPaths();
        $cutoff = time() - max(0, $minAgeSeconds);

        $targets = [
            ['disk' => 'public', 'root' => $paths['public'], 'subdirs' => DatabaseController::HEAVY_MEDIA_PUBLIC_EXCLUDES],
            ['disk' => 'private', 'root' => $paths['private'], 'subdirs' => DatabaseController::HEAVY_MEDIA_PRIVATE_EXCLUDES],
        ];

        $orphans = [];

        foreach ($targets as $target) {
            $disk = $target['disk'];
            $baseRoot = $target['root'];
            $normBaseRoot = rtrim(str_replace('\\', '/', $baseRoot), '/');

            foreach ($target['subdirs'] as $subDir) {
                $scanDir = $baseRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir);
                if (! is_dir($scanDir)) {
                    continue;
                }

                try {
                    $iterator = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($scanDir, RecursiveDirectoryIterator::SKIP_DOTS),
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

                        $fullPath = $item->getPathname();
                        $mtime = (int) (@filemtime($fullPath) ?: 0);
                        if ($minAgeSeconds > 0 && ($mtime === 0 || $mtime > $cutoff)) {
                            continue;
                        }

                        $normFull = str_replace('\\', '/', $fullPath);
                        $relPath = ltrim(substr($normFull, strlen($normBaseRoot)), '/');
                        if ($relPath === '') {
                            continue;
                        }

                        if (! isset($refs[$disk][$relPath])) {
                            $size = (int) ($item->getSize() ?: 0);
                            $orphans[] = [
                                'disk' => $disk,
                                'relative_path' => $relPath,
                                'full_path' => $fullPath,
                                'size' => $size,
                                'size_formatted' => $this->formatBytes($size),
                                'mtime' => $mtime,
                            ];
                        }
                    }
                } catch (Throwable) {
                    // Abaikan error akses direktori tertentu
                }
            }
        }

        return $orphans;
    }

    /**
     * Menghapus file media orphan yang terverifikasi tidak lagi dirujuk oleh database.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return array{deleted_count: int, freed_bytes: int, freed_formatted: string, message: string}
     */
    public function cleanOrphanMediaFiles(int $minAgeSeconds = 3600, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $orphans = $this->scanOrphanMediaFiles($minAgeSeconds, $paths);

        $deletedCount = 0;
        $freedBytes = 0;

        foreach ($orphans as $orphan) {
            $fullPath = $orphan['full_path'];
            if (! @is_link($fullPath) && is_file($fullPath) && @unlink($fullPath)) {
                $deletedCount++;
                $freedBytes += $orphan['size'];
            }
        }

        // Rapikan sub-folder kosong hasil penghapusan di 4 direktori media berat
        foreach (DatabaseController::HEAVY_MEDIA_PUBLIC_EXCLUDES as $subDir) {
            $this->pruneEmptySubdirs($paths['public'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir));
        }
        foreach (DatabaseController::HEAVY_MEDIA_PRIVATE_EXCLUDES as $subDir) {
            $this->pruneEmptySubdirs($paths['private'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir));
        }

        $freedFormatted = $this->formatBytes($freedBytes);
        $message = $deletedCount > 0
            ? "Berhasil membersihkan {$deletedCount} file orphan ({$freedFormatted} ruang dibebaskan)."
            : 'Tidak ada file orphan yang perlu dibersihkan.';

        return [
            'deleted_count' => $deletedCount,
            'freed_bytes' => $freedBytes,
            'freed_formatted' => $freedFormatted,
            'message' => $message,
        ];
    }

    /**
     * Membersihkan file temporer di `storage/app/temp` dan potongan kadaluwarsa di `arkas_uploads/chunks` (> minAgeHours).
     * Tidak pernah menyentuh `arkas_uploads/arkas.db` maupun `state.json`.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return array{deleted_count: int, freed_bytes: int, freed_formatted: string, message: string}
     */
    public function cleanTemporaryFiles(int $minAgeHours = 24, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $entries = $this->scanCleanableTempEntries($minAgeHours, $paths);

        $deletedCount = 0;
        $freedBytes = 0;

        foreach ($entries as $entry) {
            $fullPath = $entry['full_path'];
            if (! @is_link($fullPath) && is_file($fullPath) && @unlink($fullPath)) {
                $deletedCount++;
                $freedBytes += $entry['size'];
            }
        }

        $this->pruneEmptySubdirs($paths['temp']);
        $chunksDir = $paths['arkas_uploads'].DIRECTORY_SEPARATOR.'chunks';
        if (is_dir($chunksDir)) {
            $this->pruneEmptySubdirs($chunksDir);
        }

        $freedFormatted = $this->formatBytes($freedBytes);
        $message = $deletedCount > 0
            ? "Berhasil membersihkan {$deletedCount} berkas temporer ({$freedFormatted} ruang dibebaskan)."
            : 'Tidak ada berkas temporer lama yang perlu dibersihkan.';

        return [
            'deleted_count' => $deletedCount,
            'freed_bytes' => $freedBytes,
            'freed_formatted' => $freedFormatted,
            'message' => $message,
        ];
    }

    /**
     * Mengumpulkan daftar berkas fisik media berat milik satu Tahun Anggaran lintas 5 varian BOSP.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return array{
     *   items: list<array{
     *     kind: 'bap'|'rekening_koran'|'spj_attachment'|'sk_archive',
     *     disk: 'public'|'private',
     *     relative_path: string,
     *     full_path: string,
     *     zip_entry: string,
     *     size: int,
     *     variant: ?string,
     *     model_class: ?string,
     *     record_id: int
     *   }>,
     *   counts: array{bap_photos: int, rekening_koran: int, spj_attachments: int, sk_archives: int},
     *   total_bytes: int
     * }
     */
    public function collectYearMediaEntries(int $tahun, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $items = [];
        $counts = [
            'bap_photos' => 0,
            'rekening_koran' => 0,
            'spj_attachments' => 0,
            'sk_archives' => 0,
        ];
        $totalBytes = 0;

        // 1. BAP dokumentasi lintas 5 varian
        foreach (VariantConfig::VARIANTS as $variant) {
            try {
                $bapClass = VariantConfig::getModelClass('bap', $variant);
                $pengClass = VariantConfig::getModelClass('penganggaran', $variant);
                $pengFk = VariantConfig::penganggaranFk($variant);

                if (! Schema::hasTable((new $bapClass)->getTable()) || ! Schema::hasTable((new $pengClass)->getTable())) {
                    continue;
                }

                $pengIds = $pengClass::query()->where('tahun_anggaran', $tahun)->pluck('id')->all();
                if ($pengIds === []) {
                    continue;
                }

                $baps = $bapClass::query()
                    ->whereIn($pengFk, $pengIds)
                    ->whereNotNull('foto_dokumentasi')
                    ->get(['id', 'foto_dokumentasi']);

                foreach ($baps as $bap) {
                    $photos = $bap->foto_dokumentasi;
                    if (! is_array($photos)) {
                        continue;
                    }
                    foreach ($photos as $photo) {
                        if (! is_array($photo) || empty($photo['path']) || ! is_string($photo['path'])) {
                            continue;
                        }
                        $relPath = $this->normalizeRelativePath($photo['path']);
                        if ($relPath === '') {
                            continue;
                        }
                        $fullPath = $paths['public'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                        if (! @is_link($fullPath) && is_file($fullPath)) {
                            $size = (int) (@filesize($fullPath) ?: 0);
                            $items[] = [
                                'kind' => 'bap',
                                'disk' => 'public',
                                'relative_path' => $relPath,
                                'full_path' => $fullPath,
                                'zip_entry' => 'bap_dokumentasi/'.$variant.'/'.basename($relPath),
                                'size' => $size,
                                'variant' => $variant,
                                'model_class' => $bapClass,
                                'record_id' => (int) $bap->id,
                            ];
                            $counts['bap_photos']++;
                            $totalBytes += $size;
                        }
                    }
                }
            } catch (Throwable) {
            }
        }

        // 2. Rekening Koran Arsip
        try {
            if (Schema::hasTable('rekening_koran_arsips')) {
                $arsips = RekeningKoranArsip::query()
                    ->where('tahun_anggaran', $tahun)
                    ->whereNotNull('file_path')
                    ->get(['id', 'variant', 'file_path']);

                foreach ($arsips as $arsip) {
                    $relPath = $this->normalizeRelativePath((string) $arsip->file_path);
                    if ($relPath === '') {
                        continue;
                    }
                    $fullPath = $paths['private'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                    if (! @is_link($fullPath) && is_file($fullPath)) {
                        $size = (int) (@filesize($fullPath) ?: 0);
                        $items[] = [
                            'kind' => 'rekening_koran',
                            'disk' => 'private',
                            'relative_path' => $relPath,
                            'full_path' => $fullPath,
                            'zip_entry' => 'rekening_koran_arsip/'.($arsip->variant ?: 'umum').'/'.basename($relPath),
                            'size' => $size,
                            'variant' => $arsip->variant,
                            'model_class' => RekeningKoranArsip::class,
                            'record_id' => (int) $arsip->id,
                        ];
                        $counts['rekening_koran']++;
                        $totalBytes += $size;
                    }
                }
            }
        } catch (Throwable) {
        }

        // 3. Lampiran PDF Eksternal SPJ
        try {
            if (Schema::hasTable('spj_external_attachments')) {
                $atts = SpjExternalAttachment::query()
                    ->where('tahun_anggaran', $tahun)
                    ->whereNotNull('file_path')
                    ->get(['id', 'variant', 'file_path']);

                foreach ($atts as $att) {
                    $relPath = $this->normalizeRelativePath((string) $att->file_path);
                    if ($relPath === '') {
                        continue;
                    }
                    $fullPath = $paths['private'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                    if (! @is_link($fullPath) && is_file($fullPath)) {
                        $size = (int) (@filesize($fullPath) ?: 0);
                        $items[] = [
                            'kind' => 'spj_attachment',
                            'disk' => 'private',
                            'relative_path' => $relPath,
                            'full_path' => $fullPath,
                            'zip_entry' => 'spj_attachments/'.($att->variant ?: 'umum').'/'.basename($relPath),
                            'size' => $size,
                            'variant' => $att->variant,
                            'model_class' => SpjExternalAttachment::class,
                            'record_id' => (int) $att->id,
                        ];
                        $counts['spj_attachments']++;
                        $totalBytes += $size;
                    }
                }
            }
        } catch (Throwable) {
        }

        // 4. SK & Surat Archives (evaluasi tahun di PHP agar identik di PostgreSQL & SQLite)
        try {
            if (Schema::hasTable('sk_dokumens')) {
                $skRows = SkDokumen::query()
                    ->whereNotNull('file_path')
                    ->get(['id', 'file_path', 'tanggal_surat', 'created_at']);

                foreach ($skRows as $sk) {
                    $relPath = $this->normalizeRelativePath((string) $sk->file_path);
                    if ($relPath === '' || ! str_starts_with($relPath, 'sk_surat/archives/')) {
                        continue;
                    }
                    $rowYear = $this->resolveSkDokumenYear($sk->tanggal_surat, $sk->created_at);
                    if ($rowYear !== $tahun) {
                        continue;
                    }
                    $fullPath = $paths['private'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                    if (! @is_link($fullPath) && is_file($fullPath)) {
                        $size = (int) (@filesize($fullPath) ?: 0);
                        $items[] = [
                            'kind' => 'sk_archive',
                            'disk' => 'private',
                            'relative_path' => $relPath,
                            'full_path' => $fullPath,
                            'zip_entry' => 'sk_surat_archives/'.basename($relPath),
                            'size' => $size,
                            'variant' => null,
                            'model_class' => SkDokumen::class,
                            'record_id' => (int) $sk->id,
                        ];
                        $counts['sk_archives']++;
                        $totalBytes += $size;
                    }
                }
            }
        } catch (Throwable) {
        }

        return [
            'items' => $items,
            'counts' => $counts,
            'total_bytes' => $totalBytes,
        ];
    }

    /**
     * Mengekspor seluruh arsip media milik Tahun Anggaran tertentu menjadi satu file ZIP sementara.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return array{success: bool, zip_path?: string, download_name?: string, files_count?: int, total_bytes?: int, message: string}
     */
    public function exportYearMediaArchive(int $tahun, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $collected = $this->collectYearMediaEntries($tahun, $paths);

        if ($collected['items'] === []) {
            return [
                'success' => false,
                'message' => "Tidak ditemukan berkas media fisik untuk Tahun Anggaran {$tahun}.",
            ];
        }

        $tempDir = $paths['temp'];
        if (! is_dir($tempDir) && ! @mkdir($tempDir, 0755, true) && ! is_dir($tempDir)) {
            return [
                'success' => false,
                'message' => 'Gagal menyiapkan folder sementara ekspor arsip media.',
            ];
        }

        $zipPath = $tempDir.DIRECTORY_SEPARATOR."media_arsip_SIKAS_{$tahun}_".date('Ymd_His').'_'.uniqid().'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return [
                'success' => false,
                'message' => 'Gagal membuat arsip ZIP media tahunan.',
            ];
        }

        $usedNames = [];
        $filesAdded = 0;

        foreach ($collected['items'] as $item) {
            $entryName = $item['zip_entry'];
            if (isset($usedNames[$entryName])) {
                $ext = pathinfo($entryName, PATHINFO_EXTENSION);
                $base = substr($entryName, 0, strlen($entryName) - ($ext !== '' ? strlen($ext) + 1 : 0));
                $counter = 2;
                while (isset($usedNames[$candidate = $base.'_'.$counter.($ext !== '' ? '.'.$ext : '')])) {
                    $counter++;
                }
                $entryName = $candidate;
            }
            $usedNames[$entryName] = true;

            if ($zip->addFile($item['full_path'], $entryName)) {
                $ext = strtolower((string) pathinfo($item['full_path'], PATHINFO_EXTENSION));
                if ($ext !== '' && in_array($ext, DatabaseController::PRECOMPRESSED_EXTENSIONS, true)) {
                    $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
                }
                $filesAdded++;
            }
        }

        $manifest = [
            'app' => config('app.name', 'SIKAS'),
            'tahun_anggaran' => $tahun,
            'exported_at' => Carbon::now()->toIso8601String(),
            'files_count' => $filesAdded,
            'total_bytes' => $collected['total_bytes'],
            'counts' => $collected['counts'],
        ];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($zip->close() !== true) {
            @unlink($zipPath);

            return [
                'success' => false,
                'message' => 'Gagal menyelesaikan penulisan file ZIP arsip media.',
            ];
        }

        return [
            'success' => true,
            'zip_path' => $zipPath,
            'download_name' => "arsip_media_SIKAS_{$tahun}.zip",
            'files_count' => $filesAdded,
            'total_bytes' => $collected['total_bytes'],
            'message' => "Arsip media Tahun Anggaran {$tahun} berhasil disiapkan ({$filesAdded} berkas).",
        ];
    }

    /**
     * Menghapus berkas fisik media milik Tahun Anggaran tertentu sambil tetap mempertahankan data transaksi inti di DB.
     *
     * @param  array<string, string>|null  $pathOverrides
     * @return array{success: bool, deleted_files: int, freed_bytes: int, freed_formatted: string, message: string}
     */
    public function pruneYearMedia(int $tahun, ?array $pathOverrides = null): array
    {
        $paths = $this->resolvePaths($pathOverrides);
        $collected = $this->collectYearMediaEntries($tahun, $paths);

        if ($collected['items'] === []) {
            return [
                'success' => false,
                'deleted_files' => 0,
                'freed_bytes' => 0,
                'freed_formatted' => '0 B',
                'message' => "Tidak ditemukan berkas media fisik untuk Tahun Anggaran {$tahun}.",
            ];
        }

        $deletedFiles = 0;
        $freedBytes = 0;
        $bapPrunedPathsByRecord = [];
        $rkIdsToDelete = [];
        $spjAttIdsToDelete = [];
        $skIdsToClear = [];

        foreach ($collected['items'] as $item) {
            $fullPath = $item['full_path'];
            if (! @is_link($fullPath) && is_file($fullPath) && @unlink($fullPath)) {
                $deletedFiles++;
                $freedBytes += $item['size'];
            }

            if ($item['kind'] === 'bap' && $item['model_class'] !== null) {
                $key = $item['model_class'].'#'.$item['record_id'];
                if (! isset($bapPrunedPathsByRecord[$key])) {
                    $bapPrunedPathsByRecord[$key] = [
                        'class' => $item['model_class'],
                        'id' => $item['record_id'],
                        'paths' => [],
                    ];
                }
                $bapPrunedPathsByRecord[$key]['paths'][$item['relative_path']] = true;
            } elseif ($item['kind'] === 'rekening_koran') {
                $rkIdsToDelete[] = $item['record_id'];
            } elseif ($item['kind'] === 'spj_attachment') {
                $spjAttIdsToDelete[] = $item['record_id'];
            } elseif ($item['kind'] === 'sk_archive') {
                $skIdsToClear[] = $item['record_id'];
            }
        }

        // Perbarui metadata DB secara aman tanpa menghapus transaksi utama (BAP text, BKU, RKAS, SK metadata)
        foreach ($bapPrunedPathsByRecord as $group) {
            $bapClass = $group['class'];
            $row = $bapClass::query()->find($group['id']);
            if ($row && is_array($row->foto_dokumentasi)) {
                $remaining = array_values(array_filter(
                    $row->foto_dokumentasi,
                    fn ($photo): bool => ! is_array($photo)
                        || empty($photo['path'])
                        || ! isset($group['paths'][$this->normalizeRelativePath((string) $photo['path'])])
                ));
                $row->forceFill(['foto_dokumentasi' => $remaining])->save();
            }
        }

        if ($rkIdsToDelete !== []) {
            RekeningKoranArsip::query()->whereIn('id', array_values(array_unique($rkIdsToDelete)))->delete();
        }
        if ($spjAttIdsToDelete !== []) {
            SpjExternalAttachment::query()->whereIn('id', array_values(array_unique($spjAttIdsToDelete)))->delete();
        }
        if ($skIdsToClear !== []) {
            SkDokumen::query()->whereIn('id', array_values(array_unique($skIdsToClear)))->update(['file_path' => null]);
        }

        // Bersihkan folder kosong yang tersisa
        foreach (DatabaseController::HEAVY_MEDIA_PUBLIC_EXCLUDES as $subDir) {
            $this->pruneEmptySubdirs($paths['public'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir));
        }
        foreach (DatabaseController::HEAVY_MEDIA_PRIVATE_EXCLUDES as $subDir) {
            $this->pruneEmptySubdirs($paths['private'].DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subDir));
        }

        $freedFormatted = $this->formatBytes($freedBytes);

        return [
            'success' => true,
            'deleted_files' => $deletedFiles,
            'freed_bytes' => $freedBytes,
            'freed_formatted' => $freedFormatted,
            'message' => "Berhasil memangkas {$deletedFiles} berkas media Tahun Anggaran {$tahun} ({$freedFormatted} dibebaskan). Data transaksi database tetap tersimpan.",
        ];
    }

    /**
     * @param  array<string, string>  $paths
     * @return list<array<string, mixed>>
     */
    protected function buildYearlyMediaBreakdown(array $paths): array
    {
        $years = [];

        foreach (VariantConfig::VARIANTS as $variant) {
            try {
                $pengClass = VariantConfig::getModelClass('penganggaran', $variant);
                if (! Schema::hasTable((new $pengClass)->getTable())) {
                    continue;
                }
                foreach ($pengClass::query()->distinct()->pluck('tahun_anggaran') as $y) {
                    $intY = (int) $y;
                    if ($intY >= 2000 && $intY <= 2100) {
                        $years[$intY] = true;
                    }
                }
            } catch (Throwable) {
            }
        }

        try {
            if (Schema::hasTable('rekening_koran_arsips')) {
                foreach (RekeningKoranArsip::query()->distinct()->pluck('tahun_anggaran') as $y) {
                    $intY = (int) $y;
                    if ($intY >= 2000 && $intY <= 2100) {
                        $years[$intY] = true;
                    }
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('spj_external_attachments')) {
                foreach (SpjExternalAttachment::query()->distinct()->pluck('tahun_anggaran') as $y) {
                    $intY = (int) $y;
                    if ($intY >= 2000 && $intY <= 2100) {
                        $years[$intY] = true;
                    }
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('sk_dokumens')) {
                $skRows = SkDokumen::query()->whereNotNull('file_path')->get(['file_path', 'tanggal_surat', 'created_at']);
                foreach ($skRows as $sk) {
                    $relPath = $this->normalizeRelativePath((string) $sk->file_path);
                    if (! str_starts_with($relPath, 'sk_surat/archives/')) {
                        continue;
                    }
                    $y = $this->resolveSkDokumenYear($sk->tanggal_surat, $sk->created_at);
                    if ($y !== null && $y >= 2000 && $y <= 2100) {
                        $years[$y] = true;
                    }
                }
            }
        } catch (Throwable) {
        }

        $yearList = array_keys($years);
        rsort($yearList);

        $currentYear = (int) date('Y');
        $result = [];

        foreach ($yearList as $year) {
            $collected = $this->collectYearMediaEntries($year, $paths);
            $filesCount = count($collected['items']);
            $result[] = [
                'tahun' => $year,
                'is_current_year' => $year === $currentYear,
                'bap_photos' => $collected['counts']['bap_photos'],
                'rekening_koran' => $collected['counts']['rekening_koran'],
                'spj_attachments' => $collected['counts']['spj_attachments'],
                'sk_archives' => $collected['counts']['sk_archives'],
                'total_files' => $filesCount,
                'total_bytes' => $collected['total_bytes'],
                'total_formatted' => $this->formatBytes($collected['total_bytes']),
            ];
        }

        return $result;
    }

    /**
     * @param  array<string, string>  $paths
     * @return list<array{full_path: string, size: int}>
     */
    protected function scanCleanableTempEntries(int $minAgeHours, array $paths): array
    {
        $ageSeconds = max(self::TEMP_MIN_GUARD_SECONDS, $minAgeHours * 3600);
        $cutoff = time() - $ageSeconds;
        $entries = [];

        $scanDirs = [$paths['temp']];
        $arkasChunks = $paths['arkas_uploads'].DIRECTORY_SEPARATOR.'chunks';
        if (is_dir($arkasChunks)) {
            $scanDirs[] = $arkasChunks;
        }

        foreach ($scanDirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            try {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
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

                    $fullPath = $item->getPathname();
                    $mtime = (int) (@filemtime($fullPath) ?: 0);
                    if ($mtime === 0 || $mtime > $cutoff) {
                        continue;
                    }

                    $entries[] = [
                        'full_path' => $fullPath,
                        'size' => (int) ($item->getSize() ?: 0),
                    ];
                }
            } catch (Throwable) {
            }
        }

        return $entries;
    }

    /**
     * @param  list<string>  $excludeSubdirs
     * @return array{bytes: int, files: int}
     */
    protected function scanDirStats(string $sourcePath, array $excludeSubdirs = []): array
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
                    $relative = ltrim(substr($itemPath, strlen($normalizedSource)), '/');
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
        }

        return ['bytes' => $bytes, 'files' => $files];
    }

    protected function pruneEmptySubdirs(string $rootDir): void
    {
        if (! is_dir($rootDir) || @is_link($rootDir)) {
            return;
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($rootDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if (! $item->isLink() && $item->isDir()) {
                    $dirPath = $item->getPathname();
                    $entries = @scandir($dirPath);
                    if (is_array($entries) && count($entries) <= 2) {
                        @rmdir($dirPath);
                    }
                }
            }
        } catch (Throwable) {
        }
    }

    protected function resolveSkDokumenYear(mixed $tanggalSurat, mixed $createdAt): ?int
    {
        try {
            if ($tanggalSurat instanceof Carbon) {
                return (int) $tanggalSurat->year;
            }
            if (is_string($tanggalSurat) && trim($tanggalSurat) !== '') {
                return (int) Carbon::parse($tanggalSurat)->year;
            }
            if ($createdAt instanceof Carbon) {
                return (int) $createdAt->year;
            }
            if (is_string($createdAt) && trim($createdAt) !== '') {
                return (int) Carbon::parse($createdAt)->year;
            }
        } catch (Throwable) {
        }

        return null;
    }

    protected function normalizeRelativePath(string $rawPath): string
    {
        $norm = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
        if (str_starts_with($norm, 'storage/')) {
            $norm = ltrim(substr($norm, strlen('storage/')), '/');
        }
        if (str_contains($norm, '..')) {
            return '';
        }

        return $norm;
    }

    public function formatBytes(int $bytes): string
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
