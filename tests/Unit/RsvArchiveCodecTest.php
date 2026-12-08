<?php

namespace Tests\Unit;

use App\Http\Controllers\DatabaseController;
use App\Models\BackupSetting;
use App\Services\BackupChunkUploadService;
use App\Services\LocalFolderBrowserService;
use App\Services\RsvArchiveCodec;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class RsvArchiveCodecTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_rsv_codec_'.uniqid('', true);
        @mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_custom_rsv_container_masks_zip_signatures_and_decodes_roundtrip(): void
    {
        $rawZip = $this->tempDir.DIRECTORY_SEPARATOR.'raw.zip';
        $rsvPath = $this->tempDir.DIRECTORY_SEPARATOR.'backup_whatsapp.rsv';

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($rawZip, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $sqlSample = str_repeat("-- SIKAS SQL DUMP\nSELECT 1;\n", 500);
        $zip->addFromString('database.sql', $sqlSample);
        $zip->addFromString('manifest.json', json_encode([
            'version' => '2.0',
            'format' => 'database-only',
            'backup_mode' => BackupSetting::MODE_DATABASE_ONLY,
            'has_storage' => false,
        ]));
        $zip->close();

        RsvArchiveCodec::encodeFromZipFile($rawZip, $rsvPath);

        $this->assertTrue(RsvArchiveCodec::isCustomRsvContainer($rsvPath));

        $rsvBytes = (string) file_get_contents($rsvPath);
        $this->assertStringStartsWith(RsvArchiveCodec::MAGIC, $rsvBytes);
        // Pastikan tidak ada magic bytes ZIP PK\x03\x04 maupun End-of-Central-Directory PK\x05\x06 di dalam .rsv
        $this->assertFalse(str_contains($rsvBytes, "PK\x03\x04"));
        $this->assertFalse(str_contains($rsvBytes, "PK\x05\x06"));

        $resolved = RsvArchiveCodec::resolveReadableZipPath($rsvPath, $this->tempDir);
        $this->assertTrue($resolved['is_temp']);
        $this->assertSame(file_get_contents($rawZip), file_get_contents($resolved['zip_path']));

        // Pastikan DatabaseController mengenali mode database_only dan menghitung disk space dari kontainer .rsv
        $controller = new class extends DatabaseController
        {
            public function exposeDetectMode(string $path): string
            {
                return $this->detectBackupArchiveMode($path);
            }
        };

        $this->assertSame(BackupSetting::MODE_DATABASE_ONLY, $controller->exposeDetectMode($rsvPath));
        $diskOk = $controller->checkRestoreDiskSpace($rsvPath, 500 * 1024 * 1024);
        $this->assertTrue($diskOk['ok']);

        if (is_file($resolved['zip_path'])) {
            @unlink($resolved['zip_path']);
        }
    }

    public function test_restore_services_accept_zip_fallback_and_legacy_raw_zip_rsv(): void
    {
        $chunkService = app(BackupChunkUploadService::class);
        $zipInit = $chunkService->initUpload('old_whatsapp_backup.zip', 2048, 65536, 1, 500 * 1024 * 1024);
        $this->assertTrue($zipInit['ok']);
        $chunkService->cleanupSession((string) $zipInit['upload_id']);

        $browser = app(LocalFolderBrowserService::class);
        $oldZipFile = $this->tempDir.DIRECTORY_SEPARATOR.'legacy_via_wa.zip';
        file_put_contents($oldZipFile, 'PK_DUMMY');

        $validation = $browser->validateLocalBackupFile($oldZipFile);
        $this->assertTrue($validation['success']);
        $this->assertSame('legacy_via_wa.zip', $validation['file_name']);

        // Legacy raw ZIP .rsv masih langsung terbaca tanpa konversi temp
        $rawRsv = $this->tempDir.DIRECTORY_SEPARATOR.'legacy.rsv';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($rawRsv, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', 'SELECT 1;');
        $zip->close();

        $this->assertFalse(RsvArchiveCodec::isCustomRsvContainer($rawRsv));
        $resolved = RsvArchiveCodec::resolveReadableZipPath($rawRsv, $this->tempDir);
        $this->assertFalse($resolved['is_temp']);
        $this->assertSame($rawRsv, $resolved['zip_path']);
    }
}
