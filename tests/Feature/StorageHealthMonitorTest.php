<?php

namespace Tests\Feature;

use App\Models\Bap;
use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\RekeningKoranArsip;
use App\Models\SekolahProfile;
use App\Models\SkDokumen;
use App\Models\SkFolder;
use App\Models\SpjExternalAttachment;
use App\Models\User;
use App\Services\StorageHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ZipArchive;

class StorageHealthMonitorTest extends TestCase
{
    use RefreshDatabase;

    private string $tempRoot;

    /** @var array<string, string> */
    private array $paths;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_storage_health_'.uniqid('', true);
        $this->paths = [
            'public' => $this->tempRoot.DIRECTORY_SEPARATOR.'public',
            'private' => $this->tempRoot.DIRECTORY_SEPARATOR.'private',
            'backups' => $this->tempRoot.DIRECTORY_SEPARATOR.'backups',
            'temp' => $this->tempRoot.DIRECTORY_SEPARATOR.'temp',
            'arkas_uploads' => $this->tempRoot.DIRECTORY_SEPARATOR.'arkas_uploads',
            'arkas_engine' => $this->tempRoot.DIRECTORY_SEPARATOR.'arkas_engine',
            'libreoffice' => $this->tempRoot.DIRECTORY_SEPARATOR.'libreoffice',
        ];

        foreach ($this->paths as $dir) {
            @mkdir($dir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempRoot);
        parent::tearDown();
    }

    private function makeBendahara(): User
    {
        return User::factory()->create([
            'role' => 'bendahara',
            'username' => 'bendahara_storage',
            'email' => 'bendahara_storage@example.test',
            'password' => Hash::make('secret123'),
        ]);
    }

    private function makeKepalaSekolah(): User
    {
        return User::factory()->create([
            'role' => 'kepala_sekolah',
            'username' => 'kepsek_storage',
            'email' => 'kepsek_storage@example.test',
        ]);
    }

    private function writeSizedFile(string $fullPath, string $content, int $mtime): void
    {
        @mkdir(dirname($fullPath), 0777, true);
        file_put_contents($fullPath, $content);
        @touch($fullPath, $mtime);
    }

    /**
     * @return array{sekolah: SekolahProfile, peng2024: Penganggaran, peng2026: Penganggaran, bap2024: Bap, bap2026: Bap, folder: SkFolder}
     */
    private function seedFiscalYearsMediaFixtures(User $user): array
    {
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMPN 1 Uji Storage',
            'npsn' => config('license.npsn_code') ?: '20254321',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Cibeber',
            'kecamatan' => 'Cimahi Selatan',
            'kabupaten_kota' => 'Kota Cimahi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Test No. 1',
            'kop_border' => 'double',
        ]);

        $kode = KodeKegiatan::create([
            'kode' => '05.08.01',
            'program' => 'Program A',
            'sub_program' => 'Sub A',
            'uraian' => 'Uraian A',
        ]);

        $rek = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0001',
            'rincian_objek' => 'ATK',
            'kategori' => 'Operasional',
        ]);

        $peng2024 = Penganggaran::create([
            'pagu_anggaran' => 100000000,
            'tahun_anggaran' => 2024,
            'kepala_sekolah' => 'Kepsek 2024',
            'sk_kepala_sekolah' => 'SK-KS-2024',
            'nip_kepala_sekolah' => '197001012000011001',
            'bendahara' => 'Bendahara 2024',
            'sk_bendahara' => 'SK-BD-2024',
            'nip_bendahara' => '198505052010012005',
            'komite' => 'Komite',
            'tanggal_sk_kepala_sekolah' => '2024-01-03',
            'tanggal_sk_bendahara' => '2024-01-03',
            'sekolah_id' => $sekolah->id,
        ]);

        $peng2026 = Penganggaran::create([
            'pagu_anggaran' => 120000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Kepsek 2026',
            'sk_kepala_sekolah' => 'SK-KS-2026',
            'nip_kepala_sekolah' => '197001012000011001',
            'bendahara' => 'Bendahara 2026',
            'sk_bendahara' => 'SK-BD-2026',
            'nip_bendahara' => '198505052010012005',
            'komite' => 'Komite',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
            'sekolah_id' => $sekolah->id,
        ]);

        $bku2024 = BukuKasUmum::create([
            'penganggaran_id' => $peng2024->id,
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rek->id,
            'id_transaksi' => 'BKU-2024-01',
            'tanggal_transaksi' => '2024-05-10',
            'uraian' => 'Belanja 2024',
            'uraian_opsional' => 'Belanja 2024',
            'total_transaksi_kotor' => 500000,
            'jenis_transaksi' => 'tunai',
        ]);

        $bku2026 = BukuKasUmum::create([
            'penganggaran_id' => $peng2026->id,
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rek->id,
            'id_transaksi' => 'BKU-2026-01',
            'tanggal_transaksi' => '2026-05-10',
            'uraian' => 'Belanja 2026',
            'uraian_opsional' => 'Belanja 2026',
            'total_transaksi_kotor' => 600000,
            'jenis_transaksi' => 'tunai',
        ]);

        $bap2024 = Bap::create([
            'sekolah_id' => $sekolah->id,
            'penganggaran_id' => $peng2024->id,
            'buku_kas_umum_id' => $bku2024->id,
            'nomor_bap' => 'BAP-2024-01',
            'tanggal_bap' => '2024-05-10',
            'foto_dokumentasi' => [
                ['path' => 'bap_dokumentasi/foto_2024.jpg', 'caption' => 'Foto 2024', 'original_name' => 'foto_2024.jpg'],
            ],
        ]);

        $bap2026 = Bap::create([
            'sekolah_id' => $sekolah->id,
            'penganggaran_id' => $peng2026->id,
            'buku_kas_umum_id' => $bku2026->id,
            'nomor_bap' => 'BAP-2026-01',
            'tanggal_bap' => '2026-05-10',
            'foto_dokumentasi' => [
                ['path' => 'bap_dokumentasi/foto_2026.jpg', 'caption' => 'Foto 2026', 'original_name' => 'foto_2026.jpg'],
            ],
        ]);

        RekeningKoranArsip::create([
            'variant' => 'reguler',
            'sekolah_id' => $sekolah->id,
            'tahun_anggaran' => 2024,
            'judul' => 'RK 2024',
            'file_path' => 'rekening_koran_arsip/reguler/rk_2024.pdf',
            'original_filename' => 'rk_2024.pdf',
            'mime_type' => 'application/pdf',
            'file_kind' => 'pdf',
            'file_size' => 1024,
            'uploaded_by' => $user->id,
        ]);

        RekeningKoranArsip::create([
            'variant' => 'reguler',
            'sekolah_id' => $sekolah->id,
            'tahun_anggaran' => 2026,
            'judul' => 'RK 2026',
            'file_path' => 'rekening_koran_arsip/reguler/rk_2026.pdf',
            'original_filename' => 'rk_2026.pdf',
            'mime_type' => 'application/pdf',
            'file_kind' => 'pdf',
            'file_size' => 2048,
            'uploaded_by' => $user->id,
        ]);

        SpjExternalAttachment::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2024,
            'periode_tag' => 'umum',
            'judul' => 'SPJ Lampiran 2024',
            'kategori' => 'lainnya',
            'file_path' => 'spj_attachments/reguler/2024/spj_2024.pdf',
            'original_filename' => 'spj_2024.pdf',
            'file_size' => 1500,
            'sort_order' => 1,
            'uploaded_by' => $user->id,
        ]);

        SpjExternalAttachment::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2026,
            'periode_tag' => 'umum',
            'judul' => 'SPJ Lampiran 2026',
            'kategori' => 'lainnya',
            'file_path' => 'spj_attachments/reguler/2026/spj_2026.pdf',
            'original_filename' => 'spj_2026.pdf',
            'file_size' => 2500,
            'sort_order' => 1,
            'uploaded_by' => $user->id,
        ]);

        $folder = SkFolder::create([
            'nama_folder' => 'SK Tim',
            'created_by' => $user->id,
        ]);

        SkDokumen::create([
            'folder_id' => $folder->id,
            'tipe' => 'uploaded',
            'perihal' => 'SK 2024',
            'tanggal_surat' => '2024-02-01',
            'file_path' => 'sk_surat/archives/sk_2024.pdf',
            'file_name_original' => 'sk_2024.pdf',
            'created_by' => $user->id,
        ]);

        SkDokumen::create([
            'folder_id' => $folder->id,
            'tipe' => 'uploaded',
            'perihal' => 'SK 2026',
            'tanggal_surat' => '2026-02-01',
            'file_path' => 'sk_surat/archives/sk_2026.pdf',
            'file_name_original' => 'sk_2026.pdf',
            'created_by' => $user->id,
        ]);

        $oldMtime = time() - 7200;
        $this->writeSizedFile($this->paths['public'].'/bap_dokumentasi/foto_2024.jpg', str_repeat('A', 200), $oldMtime);
        $this->writeSizedFile($this->paths['public'].'/bap_dokumentasi/foto_2026.jpg', str_repeat('B', 250), $oldMtime);
        $this->writeSizedFile($this->paths['private'].'/rekening_koran_arsip/reguler/rk_2024.pdf', str_repeat('C', 300), $oldMtime);
        $this->writeSizedFile($this->paths['private'].'/rekening_koran_arsip/reguler/rk_2026.pdf', str_repeat('D', 350), $oldMtime);
        $this->writeSizedFile($this->paths['private'].'/spj_attachments/reguler/2024/spj_2024.pdf', str_repeat('E', 400), $oldMtime);
        $this->writeSizedFile($this->paths['private'].'/spj_attachments/reguler/2026/spj_2026.pdf', str_repeat('F', 450), $oldMtime);
        $this->writeSizedFile($this->paths['private'].'/sk_surat/archives/sk_2024.pdf', str_repeat('G', 500), $oldMtime);
        $this->writeSizedFile($this->paths['private'].'/sk_surat/archives/sk_2026.pdf', str_repeat('H', 550), $oldMtime);

        return compact('sekolah', 'peng2024', 'peng2026', 'bap2024', 'bap2026', 'folder');
    }

    public function test_orphan_scanner_and_cleaner_preserves_referenced_and_fresh_files(): void
    {
        $user = $this->makeBendahara();
        $this->seedFiscalYearsMediaFixtures($user);

        $staleTime = time() - 7200; // 2 jam lalu
        $freshTime = time() - 120;  // 2 menit lalu (dalam masa tenggang 1 jam)

        // Tambahkan 2 orphan lama + 1 file baru belum dirujuk + 1 aset kop surat
        $orphanBap = $this->paths['public'].'/bap_dokumentasi/orphan_old.jpg';
        $orphanSpj = $this->paths['private'].'/spj_attachments/reguler/2024/orphan_old.pdf';
        $freshUpload = $this->paths['public'].'/bap_dokumentasi/fresh_in_progress.jpg';
        $kopAsset = $this->paths['public'].'/kop_surat/kop_utama.png';

        $this->writeSizedFile($orphanBap, str_repeat('X', 512), $staleTime);
        $this->writeSizedFile($orphanSpj, str_repeat('Y', 1024), $staleTime);
        $this->writeSizedFile($freshUpload, str_repeat('Z', 300), $freshTime);
        $this->writeSizedFile($kopAsset, str_repeat('K', 400), $staleTime);

        $service = app(StorageHealthService::class);
        $orphans = $service->scanOrphanMediaFiles(3600, $this->paths);
        $orphanRelPaths = array_column($orphans, 'relative_path');

        $this->assertCount(2, $orphans);
        $this->assertContains('bap_dokumentasi/orphan_old.jpg', $orphanRelPaths);
        $this->assertContains('spj_attachments/reguler/2024/orphan_old.pdf', $orphanRelPaths);
        $this->assertNotContains('bap_dokumentasi/fresh_in_progress.jpg', $orphanRelPaths);

        $cleanRes = $service->cleanOrphanMediaFiles(3600, $this->paths);
        $this->assertSame(2, $cleanRes['deleted_count']);
        $this->assertSame(1536, $cleanRes['freed_bytes']);

        $this->assertFileDoesNotExist($orphanBap);
        $this->assertFileDoesNotExist($orphanSpj);
        $this->assertFileExists($freshUpload);
        $this->assertFileExists($kopAsset);
        $this->assertFileExists($this->paths['public'].'/bap_dokumentasi/foto_2024.jpg');
    }

    public function test_temp_cleaner_removes_stale_temp_and_chunks_but_never_touches_arkas_db(): void
    {
        $stale30h = time() - (30 * 3600);
        $fresh5m = time() - 300;

        $oldTemp = $this->paths['temp'].'/old_export.zip';
        $freshTemp = $this->paths['temp'].'/active_pdf.tmp';
        $oldChunk = $this->paths['arkas_uploads'].'/chunks/upload_abc/part_0';
        $arkasDb = $this->paths['arkas_uploads'].'/arkas.db';
        $stateJson = $this->paths['arkas_uploads'].'/state.json';

        $this->writeSizedFile($oldTemp, str_repeat('T', 2048), $stale30h);
        $this->writeSizedFile($freshTemp, str_repeat('F', 512), $fresh5m);
        $this->writeSizedFile($oldChunk, str_repeat('C', 1024), $stale30h);
        $this->writeSizedFile($arkasDb, 'SQLITE_ARKAS_ACTIVE', $stale30h);
        $this->writeSizedFile($stateJson, '{"active_mode":"online"}', $stale30h);

        $service = app(StorageHealthService::class);
        $res = $service->cleanTemporaryFiles(24, $this->paths);

        $this->assertSame(2, $res['deleted_count']);
        $this->assertSame(3072, $res['freed_bytes']);
        $this->assertFileDoesNotExist($oldTemp);
        $this->assertFileDoesNotExist($oldChunk);
        $this->assertFileExists($freshTemp);
        $this->assertFileExists($arkasDb);
        $this->assertFileExists($stateJson);
    }

    public function test_export_and_prune_year_media_only_affects_target_year_and_keeps_db_records(): void
    {
        $user = $this->makeBendahara();
        $fixtures = $this->seedFiscalYearsMediaFixtures($user);

        $service = app(StorageHealthService::class);

        // 1. Export ZIP khusus Tahun Anggaran 2024
        $exportRes = $service->exportYearMediaArchive(2024, $this->paths);
        $this->assertTrue($exportRes['success']);
        $this->assertSame(4, $exportRes['files_count']);
        $this->assertFileExists((string) $exportRes['zip_path']);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open((string) $exportRes['zip_path']));
        $this->assertNotFalse($zip->locateName('manifest.json'));
        $this->assertNotFalse($zip->locateName('bap_dokumentasi/reguler/foto_2024.jpg'));
        $this->assertNotFalse($zip->locateName('rekening_koran_arsip/reguler/rk_2024.pdf'));
        $this->assertNotFalse($zip->locateName('spj_attachments/reguler/spj_2024.pdf'));
        $this->assertNotFalse($zip->locateName('sk_surat_archives/sk_2024.pdf'));
        $this->assertFalse($zip->locateName('bap_dokumentasi/reguler/foto_2026.jpg'));
        $zip->close();
        @unlink((string) $exportRes['zip_path']);

        // 2. Pangkas media 2024 -> file 2024 terhapus, record BAP & SK tetap ada, 2026 utuh
        $pruneRes = $service->pruneYearMedia(2024, $this->paths);
        $this->assertTrue($pruneRes['success']);
        $this->assertSame(4, $pruneRes['deleted_files']);

        $this->assertFileDoesNotExist($this->paths['public'].'/bap_dokumentasi/foto_2024.jpg');
        $this->assertFileDoesNotExist($this->paths['private'].'/rekening_koran_arsip/reguler/rk_2024.pdf');
        $this->assertFileDoesNotExist($this->paths['private'].'/spj_attachments/reguler/2024/spj_2024.pdf');
        $this->assertFileDoesNotExist($this->paths['private'].'/sk_surat/archives/sk_2024.pdf');

        // Record inti BAP & SK 2024 tetap utuh
        $bap2024Fresh = $fixtures['bap2024']->fresh();
        $this->assertNotNull($bap2024Fresh);
        $this->assertSame([], $bap2024Fresh->foto_dokumentasi);
        $this->assertDatabaseHas('sk_dokumens', ['perihal' => 'SK 2024', 'file_path' => null]);
        $this->assertDatabaseMissing('rekening_koran_arsips', ['tahun_anggaran' => 2024]);
        $this->assertDatabaseMissing('spj_external_attachments', ['tahun_anggaran' => 2024]);

        // Tahun 2026 tetap 100% utuh (file & DB)
        $this->assertFileExists($this->paths['public'].'/bap_dokumentasi/foto_2026.jpg');
        $this->assertFileExists($this->paths['private'].'/rekening_koran_arsip/reguler/rk_2026.pdf');
        $this->assertFileExists($this->paths['private'].'/spj_attachments/reguler/2026/spj_2026.pdf');
        $this->assertFileExists($this->paths['private'].'/sk_surat/archives/sk_2026.pdf');
        $this->assertDatabaseHas('rekening_koran_arsips', ['tahun_anggaran' => 2026]);
        $this->assertDatabaseHas('spj_external_attachments', ['tahun_anggaran' => 2026]);
    }

    public function test_storage_monitor_endpoints_enforce_rbac_and_password_confirmation(): void
    {
        $bendahara = $this->makeBendahara();
        $kepsek = $this->makeKepalaSekolah();

        // Kepsek ditolak 403 di semua endpoint storage monitor/cleaner
        $this->actingAs($kepsek)->getJson(route('backup.storage-health'))->assertStatus(403);
        $this->actingAs($kepsek)->postJson(route('backup.storage.clean-temp'))->assertStatus(403);
        $this->actingAs($kepsek)->postJson(route('backup.storage.clean-orphans'))->assertStatus(403);
        $this->actingAs($kepsek)->postJson(route('backup.storage.prune-year-media'), [
            'tahun' => 2024,
            'password' => 'secret123',
        ])->assertStatus(403);

        // Bendahara bisa mengakses overview & cleaner
        $this->actingAs($bendahara)
            ->getJson(route('backup.storage-health'))
            ->assertOk()
            ->assertJsonStructure([
                'disk' => ['total_bytes', 'free_bytes', 'used_percent', 'status'],
                'total_managed_bytes',
                'categories',
                'cleanup_summary' => ['temp_cleanable_count', 'orphan_count'],
                'yearly_media',
            ]);

        // Password salah saat prune ditolak 422
        $this->actingAs($bendahara)
            ->postJson(route('backup.storage.prune-year-media'), [
                'tahun' => 2024,
                'password' => 'password-salah',
            ])
            ->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Password konfirmasi yang Anda masukkan salah.',
            ]);
    }
}
