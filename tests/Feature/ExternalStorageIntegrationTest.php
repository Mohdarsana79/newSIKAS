<?php

namespace Tests\Feature;

use App\Exceptions\ExternalStorageNotReadyException;
use App\Models\RekeningKoranArsip;
use App\Models\SekolahProfile;
use App\Models\SpjExternalAttachment;
use App\Models\User;
use App\Services\ExternalStorageService;
use App\Services\StorageHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExternalStorageIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    private string $configFile;

    private string $externalDir;

    private string $internalPublicDir;

    private string $internalPrivateDir;

    private User $bendahara;

    private SekolahProfile $sekolah;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_ext_int_'.str_replace('.', '', uniqid('', true));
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

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Integrasi Eksternal',
            'npsn' => '40209992',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 77',
            'kop_dokumen' => ['kwitansi' => true],
        ]);

        $this->bendahara = User::factory()->create([
            'role' => 'bendahara',
            'username' => 'bendahara_ext_int',
            'email' => 'bendahara_ext_int@example.test',
            'password' => Hash::make('secret123'),
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempRoot);
        parent::tearDown();
    }

    private function makeValidPdfUpload(string $name = 'lampiran.pdf'): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_spj_attachment_upload_is_blocked_when_external_storage_not_configured(): void
    {
        $response = $this->actingAs($this->bendahara)
            ->postJson(route('api.cetak-spj.attachments.store'), [
                'tahun_anggaran' => 2026,
                'periode_tag' => 'tahap_1',
                'judul' => 'Lampiran Uji',
                'kategori' => 'lainnya',
                'file' => $this->makeValidPdfUpload(),
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ExternalStorageNotReadyException::CODE_NOT_CONFIGURED);

        $this->assertSame(0, SpjExternalAttachment::count());
    }

    public function test_spj_attachment_lifecycle_uses_external_storage_for_store_stream_and_delete(): void
    {
        app(ExternalStorageService::class)->saveRootPath($this->externalDir, $this->bendahara->id);

        $uploadResp = $this->actingAs($this->bendahara)
            ->postJson(route('api.cetak-spj.attachments.store'), [
                'tahun_anggaran' => 2026,
                'periode_tag' => 'tahap_1',
                'judul' => 'Lampiran Eksternal',
                'kategori' => 'lainnya',
                'file' => $this->makeValidPdfUpload('bukti_eksternal.pdf'),
            ]);

        $uploadResp->assertStatus(201)
            ->assertJsonPath('success', true);

        $attachment = SpjExternalAttachment::firstOrFail();
        $expectedExternalPath = $this->externalDir.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $attachment->file_path);
        $this->assertFileExists($expectedExternalPath);

        // Stream via HTTP
        $this->actingAs($this->bendahara)
            ->get(route('api.cetak-spj.attachments.stream', $attachment->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Delete removes file from external folder
        $this->actingAs($this->bendahara)
            ->deleteJson(route('api.cetak-spj.attachments.destroy', $attachment->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertFileDoesNotExist($expectedExternalPath);
    }

    public function test_kop_surat_upload_stores_to_external_serves_via_kop_media_and_renders_pdf_data_uri(): void
    {
        app(ExternalStorageService::class)->saveRootPath($this->externalDir, $this->bendahara->id);

        $pngFile = UploadedFile::fake()->image('kop_sekolah.png', 400, 120);

        $this->actingAs($this->bendahara)
            ->post(route('sekolah-profile.upload-kop', $this->sekolah->id), [
                'kop_surat' => $pngFile,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->sekolah->refresh();
        $this->assertNotEmpty($this->sekolah->kop_surat);

        $expectedExternalKop = $this->externalDir.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, (string) $this->sekolah->kop_surat);
        $this->assertFileExists($expectedExternalKop);

        // Serve via /kop-media/{filename}
        $filename = basename((string) $this->sekolah->kop_surat);
        $this->actingAs($this->bendahara)
            ->get(route('kop-media.show', ['filename' => $filename]))
            ->assertOk();

        // Data URI helper & doc_kop_surat partial render from external storage
        $dataUri = ExternalStorageService::resolvePublicImageDataUri($this->sekolah->kop_surat);
        $this->assertNotNull($dataUri);
        $this->assertStringStartsWith('data:image/', $dataUri);

        $bladeHtml = view('partials.doc_kop_surat', [
            'sekolah' => $this->sekolah,
            'docKey' => 'kwitansi',
        ])->render();
        $this->assertStringContainsString('data:image/', $bladeHtml);
    }

    public function test_kop_media_endpoint_falls_back_to_legacy_internal_public_file(): void
    {
        app(ExternalStorageService::class)->saveRootPath($this->externalDir, $this->bendahara->id);

        @mkdir($this->internalPublicDir.DIRECTORY_SEPARATOR.'kop_surat', 0777, true);
        $legacyPng = $this->internalPublicDir.DIRECTORY_SEPARATOR.'kop_surat'.DIRECTORY_SEPARATOR.'legacy_kop.png';
        $img = imagecreatetruecolor(20, 20);
        imagepng($img, $legacyPng);
        imagedestroy($img);

        $this->actingAs($this->bendahara)
            ->get(route('kop-media.show', ['filename' => 'legacy_kop.png']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_rekening_koran_arsip_upload_returns_422_when_external_folder_is_offline(): void
    {
        app(ExternalStorageService::class)->saveRootPath($this->externalDir, $this->bendahara->id);

        // Simulasikan drive eksternal terputus / folder hilang
        File::deleteDirectory($this->externalDir);

        $response = $this->actingAs($this->bendahara)
            ->postJson(route('api.rekening-koran.arsip.store'), [
                'tahun_anggaran' => 2026,
                'judul' => 'Rekening Koran Januari 2026',
                'file' => $this->makeValidPdfUpload('rk_jan.pdf'),
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error_code', ExternalStorageNotReadyException::CODE_UNAVAILABLE);

        $this->assertSame(0, RekeningKoranArsip::count());
    }

    public function test_kop_upload_failure_when_external_offline_preserves_existing_legacy_kop(): void
    {
        @mkdir($this->internalPublicDir.DIRECTORY_SEPARATOR.'kop_surat', 0777, true);
        $legacyKop = $this->internalPublicDir.DIRECTORY_SEPARATOR.'kop_surat'.DIRECTORY_SEPARATOR.'existing_kop.png';
        $img = imagecreatetruecolor(30, 30);
        imagepng($img, $legacyKop);
        imagedestroy($img);

        $this->sekolah->update([
            'kop_surat' => 'kop_surat/existing_kop.png',
            'kop_surat_upload' => 'kop_surat/existing_kop.png',
            'kop_jenis' => 'upload',
        ]);

        // External storage belum diatur -> upload kop baru gagal, namun kop lama TIDAK boleh terhapus
        $this->actingAs($this->bendahara)
            ->from('/sekolah-profile')
            ->post(route('sekolah-profile.upload-kop', $this->sekolah->id), [
                'kop_surat' => UploadedFile::fake()->image('baru.png', 200, 80),
            ])
            ->assertRedirect('/sekolah-profile')
            ->assertSessionHasErrors('external_storage');

        $this->assertFileExists($legacyKop);
        $this->sekolah->refresh();
        $this->assertSame('kop_surat/existing_kop.png', $this->sekolah->kop_surat_upload);
    }

    public function test_variant_external_storage_endpoints_share_machine_config_and_inertia_prop(): void
    {
        $this->withoutVite();

        // Sebelum dikonfigurasi -> shared prop externalStorage.configured = false
        $this->actingAs($this->bendahara)
            ->get(route('backup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Backup/Index')
                ->where('externalStorage.configured', false)
                ->where('externalStorage.available', false)
            );

        // Simpan lewat varian kinerja -> otomatis terbaca di reguler & bosda
        $this->actingAs($this->bendahara)
            ->postJson(route('kinerja-backup.external-storage.update'), [
                'root_path' => $this->externalDir,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-backup.external-storage.status'))
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('available', true)
            ->assertJsonPath('root_path', realpath($this->externalDir));

        $this->actingAs($this->bendahara)
            ->get(route('backup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Backup/Index')
                ->where('externalStorage.configured', true)
                ->where('externalStorage.available', true)
            );
    }

    public function test_storage_health_service_scans_active_external_storage_root(): void
    {
        $extService = app(ExternalStorageService::class);
        $this->assertTrue($extService->saveRootPath($this->externalDir, $this->bendahara->id)['success']);

        $extService->put(ExternalStorageService::VISIBILITY_PUBLIC, 'bap_dokumentasi/uji_ext.jpg', str_repeat('A', 2048));
        $extService->put(ExternalStorageService::VISIBILITY_PRIVATE, 'spj_attachments/reguler/2026/uji.pdf', str_repeat('B', 4096));

        $overview = app(StorageHealthService::class)->getStorageOverview(1024);
        $categoriesByKey = collect($overview['categories'])->keyBy('key');

        $this->assertSame(1, $categoriesByKey['bap_dokumentasi']['files']);
        $this->assertSame(2048, $categoriesByKey['bap_dokumentasi']['bytes']);
        $this->assertSame(1, $categoriesByKey['spj_attachments']['files']);
        $this->assertSame(4096, $categoriesByKey['spj_attachments']['bytes']);
    }
}
