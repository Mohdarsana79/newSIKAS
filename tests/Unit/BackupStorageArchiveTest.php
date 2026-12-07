<?php

namespace Tests\Unit;

use App\Http\Controllers\DatabaseController;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class BackupStorageArchiveTest extends TestCase
{
    protected string $testPublicDir;

    protected string $testPrivateDir;

    protected string $testBackupZip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testPublicDir = storage_path('app/temp/test_public_'.uniqid());
        $this->testPrivateDir = storage_path('app/temp/test_private_'.uniqid());
        $this->testBackupZip = storage_path('app/temp/test_backup_'.uniqid().'.rsv');

        @mkdir($this->testPublicDir.'/kop_surat', 0755, true);
        @mkdir($this->testPrivateDir.'/sk_surat/templates', 0755, true);

        // Buat dummy files
        file_put_contents($this->testPublicDir.'/kop_surat/logo_test.png', 'DUMMY_PNG_DATA');
        file_put_contents($this->testPrivateDir.'/sk_surat/templates/template_test.docx', 'DUMMY_DOCX_DATA');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->testBackupZip)) {
            @unlink($this->testBackupZip);
        }
        File::deleteDirectory($this->testPublicDir);
        File::deleteDirectory($this->testPrivateDir);

        parent::tearDown();
    }

    public function test_add_folder_to_zip_and_extract_subdirs()
    {
        $controller = new class extends DatabaseController
        {
            public function test_add_folder(ZipArchive $zip, string $source, string $prefix, array $excludes = []): int
            {
                return $this->addFolderToZip($zip, $source, $prefix, $excludes);
            }

            public function test_extract_subdir(ZipArchive $zip, string $prefix, string $dest): int
            {
                return $this->extractZipSubdir($zip, $prefix, $dest);
            }
        };

        // 1. Pack into zip
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->testBackupZip, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        $zip->addFromString('database.sql', 'CREATE TABLE dummy (id INT);');
        $publicCount = $controller->test_add_folder($zip, $this->testPublicDir, 'storage/public');
        $privateCount = $controller->test_add_folder($zip, $this->testPrivateDir, 'storage/private');

        $this->assertEquals(1, $publicCount);
        $this->assertEquals(1, $privateCount);

        $zip->close();

        // 2. Inspect ZIP contents
        $verifyZip = new ZipArchive;
        $this->assertTrue($verifyZip->open($this->testBackupZip));
        $this->assertNotFalse($verifyZip->locateName('database.sql'));
        $this->assertNotFalse($verifyZip->locateName('storage/public/kop_surat/logo_test.png'));
        $this->assertNotFalse($verifyZip->locateName('storage/private/sk_surat/templates/template_test.docx'));

        // 3. Test extraction
        $destPublic = storage_path('app/temp/dest_public_'.uniqid());
        $destPrivate = storage_path('app/temp/dest_private_'.uniqid());

        $extractedPub = $controller->test_extract_subdir($verifyZip, 'storage/public', $destPublic);
        $extractedPriv = $controller->test_extract_subdir($verifyZip, 'storage/private', $destPrivate);

        $this->assertEquals(1, $extractedPub);
        $this->assertEquals(1, $extractedPriv);

        $this->assertFileExists($destPublic.'/kop_surat/logo_test.png');
        $this->assertEquals('DUMMY_PNG_DATA', file_get_contents($destPublic.'/kop_surat/logo_test.png'));

        $this->assertFileExists($destPrivate.'/sk_surat/templates/template_test.docx');
        $this->assertEquals('DUMMY_DOCX_DATA', file_get_contents($destPrivate.'/sk_surat/templates/template_test.docx'));

        $verifyZip->close();

        // Cleanup
        File::deleteDirectory($destPublic);
        File::deleteDirectory($destPrivate);
    }

    public function test_restore_progress_endpoint_and_state()
    {
        $controller = new class extends DatabaseController
        {
            public function test_set_progress(?string $id, int $pct, string $msg, string $status = 'processing'): void
            {
                $this->setRestoreProgress($id, $pct, $msg, $status);
            }
        };

        $testId = 'test_id_'.uniqid();
        $progressFile = storage_path('app/temp/restore_progress_'.$testId.'.json');

        // Test default when file does not exist
        $response = $controller->restoreProgress('non_existent_id');
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertEquals(5, $data['percent']);
        $this->assertEquals('processing', $data['status']);

        // Test updating progress
        $controller->test_set_progress($testId, 45, 'Menyiapkan skema database baru...', 'processing');
        $this->assertFileExists($progressFile);

        $response2 = $controller->restoreProgress($testId);
        $data2 = json_decode($response2->getContent(), true);
        $this->assertEquals(45, $data2['percent']);
        $this->assertEquals('Menyiapkan skema database baru...', $data2['message']);
        $this->assertEquals('processing', $data2['status']);

        // Test completed status
        $controller->test_set_progress($testId, 100, 'Pemulihan selesai!', 'completed');
        $response3 = $controller->restoreProgress($testId);
        $data3 = json_decode($response3->getContent(), true);
        $this->assertEquals(100, $data3['percent']);
        $this->assertEquals('completed', $data3['status']);

        // Test route response without auth/session/license block
        $responseHttp = $this->get('/backup/restore-progress/'.$testId);
        $responseHttp->assertStatus(200);
        $responseHttp->assertJson([
            'percent' => 100,
            'status' => 'completed',
        ]);

        // Cleanup
        if (file_exists($progressFile)) {
            @unlink($progressFile);
        }
    }

    public function test_add_folder_to_zip_uses_cm_store_for_precompressed_extensions_and_excludes_heavy_media_dirs_in_light_mode(): void
    {
        $pubRoot = storage_path('app/temp/unit_pub_'.uniqid());
        $privRoot = storage_path('app/temp/unit_priv_'.uniqid());
        $zipPath = storage_path('app/temp/unit_mode_'.uniqid().'.rsv');

        @mkdir($pubRoot.'/kop_surat', 0755, true);
        @mkdir($pubRoot.'/bap_dokumentasi', 0755, true);
        @mkdir($privRoot.'/spj_templates', 0755, true);
        @mkdir($privRoot.'/kwitansi_templates', 0755, true);
        @mkdir($privRoot.'/sk_surat/templates', 0755, true);
        @mkdir($privRoot.'/rekening_koran_arsip/reguler', 0755, true);
        @mkdir($privRoot.'/spj_attachments/reguler/2026', 0755, true);
        @mkdir($privRoot.'/sk_surat/archives', 0755, true);

        // Gunakan konten berulang cukup panjang agar DEFLATE vs CM_STORE terukur jelas
        file_put_contents($pubRoot.'/kop_surat/logo.png', str_repeat('PNG_BYTES_', 50));
        file_put_contents($pubRoot.'/kop_surat/catatan.txt', str_repeat('TEXT_LINES_', 50));
        file_put_contents($pubRoot.'/bap_dokumentasi/foto1.jpg', str_repeat('JPG_BYTES_', 50));
        file_put_contents($privRoot.'/spj_templates/bku.docx', str_repeat('DOCX_BYTES_', 50));
        file_put_contents($privRoot.'/kwitansi_templates/kw.docx', str_repeat('DOCX_BYTES_', 50));
        file_put_contents($privRoot.'/sk_surat/templates/sk.docx', str_repeat('DOCX_BYTES_', 50));
        file_put_contents($privRoot.'/rekening_koran_arsip/reguler/rk.pdf', str_repeat('PDF_BYTES_', 50));
        file_put_contents($privRoot.'/spj_attachments/reguler/2026/spj.pdf', str_repeat('PDF_BYTES_', 50));
        file_put_contents($privRoot.'/sk_surat/archives/arsip.pdf', str_repeat('PDF_BYTES_', 50));

        $controller = new class extends DatabaseController
        {
            public function expose_add_folder(ZipArchive $zip, string $source, string $prefix, array $excludes = []): int
            {
                return $this->addFolderToZip($zip, $source, $prefix, $excludes);
            }
        };

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $zip->addFromString('database.sql', str_repeat('CREATE TABLE t (id INT); ', 50));

            $pubCount = $controller->expose_add_folder($zip, $pubRoot, 'storage/public', DatabaseController::HEAVY_MEDIA_PUBLIC_EXCLUDES);
            $privCount = $controller->expose_add_folder(
                $zip,
                $privRoot,
                'storage/private',
                array_merge(['public'], DatabaseController::HEAVY_MEDIA_PRIVATE_EXCLUDES)
            );
            $zip->close();

            // Hanya aset esensial (kop_surat/logo.png, kop_surat/catatan.txt, 3 template docx) yang masuk
            $this->assertSame(2, $pubCount);
            $this->assertSame(3, $privCount);

            $verifyZip = new ZipArchive;
            $this->assertTrue($verifyZip->open($zipPath));

            // 1. Verifikasi folder berat tidak ikut di mode ringan
            $this->assertFalse($verifyZip->locateName('storage/public/bap_dokumentasi/foto1.jpg'));
            $this->assertFalse($verifyZip->locateName('storage/private/rekening_koran_arsip/reguler/rk.pdf'));
            $this->assertFalse($verifyZip->locateName('storage/private/spj_attachments/reguler/2026/spj.pdf'));
            $this->assertFalse($verifyZip->locateName('storage/private/sk_surat/archives/arsip.pdf'));

            // 2. Verifikasi file template & kop ikut masuk
            $this->assertNotFalse($verifyZip->locateName('storage/public/kop_surat/logo.png'));
            $this->assertNotFalse($verifyZip->locateName('storage/public/kop_surat/catatan.txt'));
            $this->assertNotFalse($verifyZip->locateName('storage/private/spj_templates/bku.docx'));
            $this->assertNotFalse($verifyZip->locateName('storage/private/kwitansi_templates/kw.docx'));
            $this->assertNotFalse($verifyZip->locateName('storage/private/sk_surat/templates/sk.docx'));

            // 3. Verifikasi metode kompresi: CM_STORE untuk biner pre-compressed, CM_DEFLATE untuk sql/txt
            $statSql = $verifyZip->statName('database.sql');
            $statTxt = $verifyZip->statName('storage/public/kop_surat/catatan.txt');
            $statPng = $verifyZip->statName('storage/public/kop_surat/logo.png');
            $statDocx = $verifyZip->statName('storage/private/spj_templates/bku.docx');

            $this->assertSame(ZipArchive::CM_DEFLATE, $statSql['comp_method']);
            $this->assertSame(ZipArchive::CM_DEFLATE, $statTxt['comp_method']);
            $this->assertSame(ZipArchive::CM_STORE, $statPng['comp_method']);
            $this->assertSame(ZipArchive::CM_STORE, $statDocx['comp_method']);

            $verifyZip->close();
        } finally {
            @unlink($zipPath);
            File::deleteDirectory($pubRoot);
            File::deleteDirectory($privRoot);
        }
    }

    public function test_detect_backup_archive_mode_recognizes_database_only_and_legacy_modes(): void
    {
        $controller = new class extends DatabaseController
        {
            public function test_detect_mode(string $path): string
            {
                return $this->detectBackupArchiveMode($path);
            }
        };

        $tempDir = storage_path('app/temp/unit_detect_'.uniqid());
        @mkdir($tempDir, 0755, true);

        $dbOnlyZip = $tempDir.'/db_only.rsv';
        $legacyLightZip = $tempDir.'/light.rsv';
        $legacyFullZip = $tempDir.'/full.rsv';
        $sqlFile = $tempDir.'/legacy.sql';

        try {
            $z1 = new ZipArchive;
            $this->assertTrue($z1->open($dbOnlyZip, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $z1->addFromString('database.sql', '-- db only');
            $z1->addFromString('manifest.json', json_encode([
                'version' => '2.0',
                'format' => 'database-only',
                'backup_mode' => \App\Models\BackupSetting::MODE_DATABASE_ONLY,
                'has_database' => true,
                'has_storage' => false,
                'storage_files_count' => 0,
            ]));
            $z1->close();

            $z2 = new ZipArchive;
            $this->assertTrue($z2->open($legacyLightZip, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $z2->addFromString('database.sql', '-- legacy light');
            $z2->addFromString('manifest.json', json_encode([
                'backup_mode' => \App\Models\BackupSetting::MODE_LIGHT,
                'has_storage' => true,
            ]));
            $z2->close();

            $z3 = new ZipArchive;
            $this->assertTrue($z3->open($legacyFullZip, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $z3->addFromString('database.sql', '-- legacy full');
            $z3->addFromString('manifest.json', json_encode([
                'backup_mode' => \App\Models\BackupSetting::MODE_FULL,
                'has_storage' => true,
            ]));
            $z3->close();

            file_put_contents($sqlFile, '-- sql');

            $this->assertSame(\App\Models\BackupSetting::MODE_DATABASE_ONLY, $controller->test_detect_mode($dbOnlyZip));
            $this->assertSame(\App\Models\BackupSetting::MODE_LIGHT, $controller->test_detect_mode($legacyLightZip));
            $this->assertSame(\App\Models\BackupSetting::MODE_FULL, $controller->test_detect_mode($legacyFullZip));
            $this->assertSame('sql', $controller->test_detect_mode($sqlFile));
        } finally {
            File::deleteDirectory($tempDir);
        }
    }
}
