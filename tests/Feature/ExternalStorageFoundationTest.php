<?php

namespace Tests\Feature;

use App\Exceptions\ExternalStorageNotReadyException;
use App\Models\User;
use App\Services\ExternalStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExternalStorageFoundationTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    private string $configFile;

    private string $externalDir;

    private string $internalPublicDir;

    private string $internalPrivateDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_ext_storage_'.str_replace('.', '', uniqid('', true));
        $this->configFile = $this->tempRoot.DIRECTORY_SEPARATOR.'external_storage.json';
        $this->externalDir = $this->tempRoot.DIRECTORY_SEPARATOR.'external_drive';
        $this->internalPublicDir = $this->tempRoot.DIRECTORY_SEPARATOR.'internal_public';
        $this->internalPrivateDir = $this->tempRoot.DIRECTORY_SEPARATOR.'internal_private';

        foreach ([$this->externalDir, $this->internalPublicDir, $this->internalPrivateDir] as $dir) {
            @mkdir($dir, 0777, true);
        }

        config()->set('filesystems.external_storage_config_path', $this->configFile);
        config()->set('filesystems.external_storage_internal_public_root', $this->internalPublicDir);
        config()->set('filesystems.external_storage_internal_private_root', $this->internalPrivateDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempRoot);
        parent::tearDown();
    }

    private function makeUser(string $role = 'bendahara'): User
    {
        return User::factory()->create([
            'role' => $role,
            'username' => 'user_'.uniqid(),
            'email' => 'user_'.uniqid().'@example.test',
            'password' => Hash::make('secret123'),
        ]);
    }

    public function test_unconfigured_external_storage_blocks_writes_and_reports_shared_status(): void
    {
        $service = app(ExternalStorageService::class);
        $status = $service->getSharedStatus();

        $this->assertFalse($status['configured']);
        $this->assertFalse($status['available']);
        $this->assertFalse($status['writable']);
        $this->assertNull($status['root_path']);
        $this->assertFalse($service->isReadyForWrite());

        try {
            $service->assertReadyForWrite();
            $this->fail('Expected ExternalStorageNotReadyException when unconfigured.');
        } catch (ExternalStorageNotReadyException $e) {
            $this->assertSame(ExternalStorageNotReadyException::CODE_NOT_CONFIGURED, $e->errorCode);
        }
    }

    public function test_bendahara_can_configure_external_storage_and_create_subfolders(): void
    {
        $bendahara = $this->makeUser('bendahara');

        $response = $this->actingAs($bendahara)
            ->postJson(route('backup.external-storage.update'), [
                'root_path' => $this->externalDir,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status.configured', true)
            ->assertJsonPath('status.available', true)
            ->assertJsonPath('status.writable', true);

        $this->assertFileExists($this->configFile);
        $this->assertDirectoryExists($this->externalDir.DIRECTORY_SEPARATOR.'public');
        $this->assertDirectoryExists($this->externalDir.DIRECTORY_SEPARATOR.'private');
        $this->assertTrue(app(ExternalStorageService::class)->isReadyForWrite());
    }

    public function test_rejects_forbidden_or_traversal_paths(): void
    {
        $bendahara = $this->makeUser('bendahara');

        $invalidPaths = [
            base_path(),
            storage_path('app/public'),
            'D:\\Arsip\\..\\Rahasia',
            '\\\\fileserver\\share\\sikas',
        ];

        foreach ($invalidPaths as $badPath) {
            $this->actingAs($bendahara)
                ->postJson(route('backup.external-storage.update'), ['root_path' => $badPath])
                ->assertStatus(422)
                ->assertJsonPath('success', false);
        }

        $this->assertFileDoesNotExist($this->configFile);
    }

    public function test_unavailable_configured_folder_throws_unavailable_without_internal_write(): void
    {
        $bendahara = $this->makeUser('bendahara');
        $service = app(ExternalStorageService::class);

        $saveResult = $service->saveRootPath($this->externalDir, $bendahara->id);
        $this->assertTrue($saveResult['success']);

        // Simulasikan drive eksternal dicabut / folder hilang
        File::deleteDirectory($this->externalDir);

        $status = $service->getSharedStatus();
        $this->assertTrue($status['configured']);
        $this->assertFalse($status['available']);
        $this->assertFalse($service->isReadyForWrite());

        try {
            $service->put(ExternalStorageService::VISIBILITY_PRIVATE, 'spj_attachments/test.pdf', '%PDF-test');
            $this->fail('Expected ExternalStorageNotReadyException when external folder is missing.');
        } catch (ExternalStorageNotReadyException $e) {
            $this->assertSame(ExternalStorageNotReadyException::CODE_UNAVAILABLE, $e->errorCode);
        }

        $this->assertFileDoesNotExist($this->internalPrivateDir.DIRECTORY_SEPARATOR.'spj_attachments'.DIRECTORY_SEPARATOR.'test.pdf');
    }

    public function test_put_reads_from_external_with_legacy_fallback_and_delete_cleans_both(): void
    {
        $service = app(ExternalStorageService::class);
        $this->assertTrue($service->saveRootPath($this->externalDir)['success']);

        // 1. File lama masih di internal -> terbaca via fallback
        @mkdir($this->internalPublicDir.DIRECTORY_SEPARATOR.'kop_surat', 0777, true);
        $legacyKop = $this->internalPublicDir.DIRECTORY_SEPARATOR.'kop_surat'.DIRECTORY_SEPARATOR.'lama.png';
        file_put_contents($legacyKop, 'legacy-png');

        $resolvedLegacy = $service->resolveReadPath(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png');
        $this->assertSame(realpath($legacyKop), $resolvedLegacy);
        $this->assertSame('legacy-png', $service->get(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png'));

        // 2. Tulis versi baru di eksternal -> pembacaan memprioritaskan eksternal
        $service->put(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png', 'external-png');
        $expectedExternalFile = $this->externalDir.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'kop_surat'.DIRECTORY_SEPARATOR.'lama.png';
        $this->assertFileExists($expectedExternalFile);
        $this->assertSame(realpath($expectedExternalFile), $service->resolveReadPath(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png'));
        $this->assertSame('external-png', $service->get(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png'));

        // 3. Delete menghapus baik eksternal maupun sisa internal
        $this->assertTrue($service->delete(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png'));
        $this->assertFileDoesNotExist($expectedExternalFile);
        $this->assertFileDoesNotExist($legacyKop);
        $this->assertFalse($service->exists(ExternalStorageService::VISIBILITY_PUBLIC, 'kop_surat/lama.png'));

        // 4. Anti-traversal
        $this->assertNull($service->resolveReadPath(ExternalStorageService::VISIBILITY_PRIVATE, '../external_storage.json'));
    }

    public function test_legacy_migration_verifies_sha256_and_supports_keep_or_delete_source(): void
    {
        $bendahara = $this->makeUser('bendahara');
        app(ExternalStorageService::class)->saveRootPath($this->externalDir, $bendahara->id);

        @mkdir($this->internalPublicDir.DIRECTORY_SEPARATOR.'bap_dokumentasi', 0777, true);
        @mkdir($this->internalPrivateDir.DIRECTORY_SEPARATOR.'spj_attachments'.DIRECTORY_SEPARATOR.'reguler'.DIRECTORY_SEPARATOR.'2026', 0777, true);
        @mkdir($this->internalPrivateDir.DIRECTORY_SEPARATOR.'backups', 0777, true);

        $srcFoto = $this->internalPublicDir.DIRECTORY_SEPARATOR.'bap_dokumentasi'.DIRECTORY_SEPARATOR.'foto1.webp';
        $srcPdf = $this->internalPrivateDir.DIRECTORY_SEPARATOR.'spj_attachments'.DIRECTORY_SEPARATOR.'reguler'.DIRECTORY_SEPARATOR.'2026'.DIRECTORY_SEPARATOR.'lampiran.pdf';
        $ignoredBackup = $this->internalPrivateDir.DIRECTORY_SEPARATOR.'backups'.DIRECTORY_SEPARATOR.'old.zip';

        file_put_contents($srcFoto, 'webp-binary-content');
        file_put_contents($srcPdf, '%PDF-1.7 sample bytes');
        file_put_contents($ignoredBackup, 'zip-content-should-not-migrate');

        // Pindai dulu lewat endpoint
        $this->actingAs($bendahara)
            ->getJson(route('backup.external-storage.status', ['scan_legacy' => 1]))
            ->assertOk()
            ->assertJsonPath('legacy_internal.files_count', 2);

        // Migrasi tanpa hapus sumber
        $copyResp = $this->actingAs($bendahara)
            ->postJson(route('backup.external-storage.migrate'), ['delete_source' => false]);

        $copyResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('copied_files', 2)
            ->assertJsonPath('deleted_sources', 0)
            ->assertJsonPath('failed_count', 0);

        $destFoto = $this->externalDir.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'bap_dokumentasi'.DIRECTORY_SEPARATOR.'foto1.webp';
        $destPdf = $this->externalDir.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'spj_attachments'.DIRECTORY_SEPARATOR.'reguler'.DIRECTORY_SEPARATOR.'2026'.DIRECTORY_SEPARATOR.'lampiran.pdf';
        $this->assertFileExists($destFoto);
        $this->assertFileExists($destPdf);
        $this->assertSame(hash_file('sha256', $srcFoto), hash_file('sha256', $destFoto));
        $this->assertSame(hash_file('sha256', $srcPdf), hash_file('sha256', $destPdf));
        $this->assertFileExists($srcFoto);
        $this->assertFileExists($srcPdf);

        // Jalankan ulang dengan delete_source=true -> harus skip identik & hapus sumber setelah verifikasi
        $cleanupResp = $this->actingAs($bendahara)
            ->postJson(route('backup.external-storage.migrate'), ['delete_source' => true]);

        $cleanupResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('copied_files', 0)
            ->assertJsonPath('skipped_identical', 2)
            ->assertJsonPath('deleted_sources', 2)
            ->assertJsonPath('remaining_legacy.files_count', 0);

        $this->assertFileDoesNotExist($srcFoto);
        $this->assertFileDoesNotExist($srcPdf);
        $this->assertFileExists($ignoredBackup);
    }

    public function test_non_bendahara_cannot_access_external_storage_endpoints(): void
    {
        $kepsek = $this->makeUser('kepala_sekolah');

        $this->actingAs($kepsek)
            ->getJson(route('backup.external-storage.status'))
            ->assertStatus(403);

        $this->actingAs($kepsek)
            ->postJson(route('backup.external-storage.update'), ['root_path' => $this->externalDir])
            ->assertStatus(403);

        $this->actingAs($kepsek)
            ->postJson(route('backup.external-storage.migrate'), ['delete_source' => false])
            ->assertStatus(403);
    }
}
