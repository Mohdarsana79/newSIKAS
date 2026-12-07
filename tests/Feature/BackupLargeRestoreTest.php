<?php

namespace Tests\Feature;

use App\Http\Controllers\DatabaseController;
use App\Models\User;
use App\Services\BackupChunkUploadService;
use App\Services\LocalFolderBrowserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class BackupLargeRestoreTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_large_restore_'.uniqid('', true);
        @mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    private function createBendahara(): User
    {
        return User::factory()->create([
            'role' => 'bendahara',
            'username' => 'bendahara_restore',
            'email' => 'bendahara_restore@example.test',
        ]);
    }

    private function createKepalaSekolah(): User
    {
        return User::factory()->create([
            'role' => 'kepala_sekolah',
            'username' => 'kepsek_restore',
            'email' => 'kepsek_restore@example.test',
        ]);
    }

    public function test_chunk_upload_service_lifecycle_assembly_and_disk_guard(): void
    {
        $service = app(BackupChunkUploadService::class);

        // 1. Tolak ekstensi tidak diizinkan
        $badExt = $service->initUpload('evil.php', 1024, 65536, 1, 500 * 1024 * 1024);
        $this->assertFalse($badExt['ok']);
        $this->assertSame(422, $badExt['http_status']);

        // 2. Tolak jika disk server hampir penuh (< 2.2x ukuran upload)
        $lowDisk = $service->initUpload('backup_besar.rsv', 500 * 1024 * 1024, 8 * 1024 * 1024, 63, 200 * 1024 * 1024);
        $this->assertFalse($lowDisk['ok']);
        $this->assertSame(422, $lowDisk['http_status']);
        $this->assertStringContainsString('Ruang penyimpanan disk server tidak mencukupi', (string) $lowDisk['message']);

        // 3. Multi-chunk assembly sukses (simulasi 2 chunk 65536 + remainder)
        $part0Data = random_bytes(65536);
        $part1Data = random_bytes(12345);
        $fullData = $part0Data.$part1Data;
        $totalSize = strlen($fullData);

        $init = $service->initUpload('restore_2gb_test.rsv', $totalSize, 65536, 2, 2 * 1024 * 1024 * 1024);
        $this->assertTrue($init['ok']);
        $uploadId = (string) $init['upload_id'];

        $f0 = $this->tempDir.DIRECTORY_SEPARATOR.'p0.bin';
        $f1 = $this->tempDir.DIRECTORY_SEPARATOR.'p1.bin';
        file_put_contents($f0, $part0Data);
        file_put_contents($f1, $part1Data);

        $c0 = $service->storeChunk($uploadId, 0, new UploadedFile($f0, 'p0.bin', 'application/octet-stream', null, true));
        $c1 = $service->storeChunk($uploadId, 1, new UploadedFile($f1, 'p1.bin', 'application/octet-stream', null, true));
        $this->assertTrue($c0['ok']);
        $this->assertTrue($c1['ok']);

        $assembled = $service->assembleToFile($uploadId);
        $this->assertTrue($assembled['ok']);
        $this->assertFileExists((string) $assembled['file_path']);
        $this->assertSame($totalSize, $assembled['size']);
        $this->assertSame($fullData, file_get_contents((string) $assembled['file_path']));

        // Pastikan part_0 dan part_1 sudah dibersihkan saat assemble
        $this->assertFileDoesNotExist($assembled['session_dir'].DIRECTORY_SEPARATOR.'part_0');
        $this->assertFileDoesNotExist($assembled['session_dir'].DIRECTORY_SEPARATOR.'part_1');

        $service->cleanupSession($uploadId);
        $this->assertDirectoryDoesNotExist((string) $assembled['session_dir']);
    }

    public function test_chunked_restore_endpoints_enforce_rbac_and_handle_init_upload_abort(): void
    {
        $bendahara = $this->createBendahara();
        $kepsek = $this->createKepalaSekolah();

        // Non-bendahara ditolak (403)
        $this->actingAs($kepsek)
            ->postJson(route('backup.restore-chunk.init'), [
                'filename' => 'test.rsv',
                'total_size' => 1000,
                'chunk_size' => 65536,
                'total_chunks' => 1,
            ])
            ->assertStatus(403);

        // Bendahara memulai sesi, upload 1 chunk, lalu abort bersih
        $initRes = $this->actingAs($bendahara)
            ->postJson(route('backup.restore-chunk.init'), [
                'filename' => 'test_backup.rsv',
                'total_size' => 2048,
                'chunk_size' => 65536,
                'total_chunks' => 1,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $uploadId = (string) $initRes->json('upload_id');
        $this->assertNotEmpty($uploadId);

        $chunkFile = UploadedFile::fake()->create('chunk.bin', 2, 'application/octet-stream');
        $this->actingAs($bendahara)
            ->post(route('backup.restore-chunk.upload'), [
                'upload_id' => $uploadId,
                'chunk_index' => 0,
                'chunk' => $chunkFile,
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'chunk_index' => 0]);

        $this->actingAs($bendahara)
            ->postJson(route('backup.restore-chunk.abort'), [
                'upload_id' => $uploadId,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $service = app(BackupChunkUploadService::class);
        $this->assertDirectoryDoesNotExist($service->getBaseTempDir().DIRECTORY_SEPARATOR.$uploadId);
    }

    public function test_local_backup_file_browser_and_validator_enforces_security_boundaries(): void
    {
        $browser = app(LocalFolderBrowserService::class);

        $validArchive = $this->tempDir.DIRECTORY_SEPARATOR.'school_backup.rsv';
        $validSql = $this->tempDir.DIRECTORY_SEPARATOR.'legacy.sql';
        $disallowedTxt = $this->tempDir.DIRECTORY_SEPARATOR.'secret.txt';
        file_put_contents($validArchive, 'RSV_DUMMY');
        file_put_contents($validSql, 'SELECT 1;');
        file_put_contents($disallowedTxt, 'SECRET');

        // 1. Browsing folder eksternal menampilkan hanya .rsv/.btb/.sql, menyembunyikan .txt
        $browse = $browser->browseBackupFiles($this->tempDir);
        $this->assertTrue($browse['success']);
        $fileNames = array_column($browse['files'], 'name');
        $this->assertContains('school_backup.rsv', $fileNames);
        $this->assertContains('legacy.sql', $fileNames);
        $this->assertNotContains('secret.txt', $fileNames);

        // 2. Validator menerima .rsv eksternal, menolak .txt, .env, UNC, traversal '..'
        $validCheck = $browser->validateLocalBackupFile($validArchive);
        $this->assertTrue($validCheck['success']);
        $this->assertSame('school_backup.rsv', $validCheck['file_name']);

        $this->assertFalse($browser->validateLocalBackupFile($disallowedTxt)['success']);
        $this->assertFalse($browser->validateLocalBackupFile(base_path('.env'))['success']);
        $this->assertFalse($browser->validateLocalBackupFile('\\\\attacker\\share\\bad.rsv')['success']);
        $this->assertFalse($browser->validateLocalBackupFile($this->tempDir.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'bad.rsv')['success']);

        // 3. Browsing root aplikasi yang dilindungi (mis. base_path()) ditolak
        $forbiddenBrowse = $browser->browseBackupFiles(base_path());
        $this->assertFalse($forbiddenBrowse['success']);

        // 4. Endpoint browse-restore-files & restore-local-path enforcing RBAC dan path security
        $bendahara = $this->createBendahara();
        $kepsek = $this->createKepalaSekolah();

        $this->actingAs($kepsek)
            ->getJson(route('backup.browse-restore-files', ['path' => $this->tempDir]))
            ->assertStatus(403);

        $this->actingAs($bendahara)
            ->getJson(route('backup.browse-restore-files', ['path' => $this->tempDir]))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($bendahara)
            ->postJson(route('backup.restore-local-path'), [
                'local_path' => base_path('.env'),
            ])
            ->assertStatus(422);

        $this->actingAs($bendahara)
            ->postJson(route('backup.restore-existing'), [
                'file' => '../../.env',
            ])
            ->assertStatus(422);
    }

    public function test_check_restore_disk_space_calculates_zip_uncompressed_requirement(): void
    {
        $zipPath = $this->tempDir.DIRECTORY_SEPARATOR.'disk_check.rsv';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('database.sql', str_repeat('SELECT 1;', 1000));
        $zip->close();

        $controller = app(DatabaseController::class);

        // Dengan ruang kosong 50 MB (kurang dari margin 100 MB + isi zip), harus ditolak
        $failCheck = $controller->checkRestoreDiskSpace($zipPath, 50 * 1024 * 1024);
        $this->assertFalse($failCheck['ok']);
        $this->assertStringContainsString('Ruang penyimpanan disk tidak mencukupi', (string) $failCheck['message']);

        // Dengan ruang kosong 500 MB, harus lulus
        $okCheck = $controller->checkRestoreDiskSpace($zipPath, 500 * 1024 * 1024);
        $this->assertTrue($okCheck['ok']);
    }
}
