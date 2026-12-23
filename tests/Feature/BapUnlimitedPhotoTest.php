<?php

namespace Tests\Feature;

use App\Models\Bap;
use App\Models\BukuKasUmum;
use App\Models\KinerjaBap;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenerimaanDana;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\SpjDocxTemplateEngine;
use App\Services\SpjTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\PhpWord;
use ReflectionMethod;
use Tests\TestCase;
use ZipArchive;

class BapUnlimitedPhotoTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private SekolahProfile $sekolah;

    private Penganggaran $penganggaran;

    private BukuKasUmum $bku;

    private PenerimaanDana $penerimaan;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bap_unlimited',
            'role' => 'bendahara',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Bebas Foto BAP',
            'npsn' => config('app.npsn_code') ?: '20299123',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Sukamaju',
            'kecamatan' => 'Cibadak',
            'kabupaten_kota' => 'Kab. Sukabumi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Pendidikan No. 5',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 100000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Kurikulum',
            'uraian' => 'Penyusunan Kurikulum',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja ATK',
            'kategori' => 'Operasi',
        ]);

        $this->penerimaan = PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'tanggal_terima' => '2026-02-01',
            'jumlah_dana' => 50000000,
            'saldo_awal' => 0,
        ]);

        $this->bku = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'penerimaan_dana_id' => $this->penerimaan->id,
            'id_transaksi' => 'BKU-UNLIM-01',
            'tanggal_transaksi' => '2026-09-14',
            'uraian' => 'Pengadaan Sarana Kelas',
            'uraian_opsional' => 'Pengadaan Sarana Kelas',
            'jenis_transaksi' => 'tunai',
            'total_transaksi_kotor' => 1200000,
            'total_transaksi_bersih' => 1200000,
        ]);
    }

    private function minimalPngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=') ?: '';
    }

    public function test_store_and_update_bap_allow_more_than_four_photos_and_still_reject_non_images(): void
    {
        $pngBytes = $this->minimalPngBytes();
        $initialFiles = [];
        $initialCaptions = [];

        for ($i = 1; $i <= 6; $i++) {
            $initialFiles[] = UploadedFile::fake()->createWithContent("foto_{$i}.png", $pngBytes);
            $initialCaptions[] = "Keterangan {$i}";
        }

        $storeResp = $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'buku_kas_umum_id' => $this->bku->id,
                'nomor_bap' => '009.BAP/UNLIM/IX/2026',
                'tanggal_bap' => '2026-09-14',
                'tampilkan_foto_pdf' => '1',
                'foto_files' => $initialFiles,
                'foto_captions' => $initialCaptions,
            ]);

        $storeResp->assertOk()->assertJsonPath('success', true);

        $bap = Bap::where('buku_kas_umum_id', $this->bku->id)->firstOrFail();
        $this->assertCount(6, $bap->foto_dokumentasi);
        $this->assertSame('Keterangan 6', $bap->foto_dokumentasi[5]['caption']);

        foreach ($bap->foto_dokumentasi as $item) {
            Storage::disk('public')->assertExists($item['path']);
        }

        // Update mempertahankan 6 foto lama + menambah 2 foto baru = 8 foto
        $updateResp = $this->actingAs($this->bendahara)
            ->post(route('bap.update', $bap->id), [
                '_method' => 'PUT',
                'existing_fotos' => json_encode($bap->foto_dokumentasi),
                'foto_files' => [
                    UploadedFile::fake()->createWithContent('foto_7.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('foto_8.png', $pngBytes),
                ],
                'foto_captions' => ['Keterangan 7', 'Keterangan 8'],
            ]);

        $updateResp->assertOk()->assertJsonPath('success', true);
        $bap->refresh();
        $this->assertCount(8, $bap->foto_dokumentasi);
        $this->assertSame('Keterangan 8', $bap->foto_dokumentasi[7]['caption']);

        // Berkas non-gambar tetap ditolak (422)
        $bku2 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->bku->kode_kegiatan_id,
            'kode_rekening_id' => $this->bku->kode_rekening_id,
            'penerimaan_dana_id' => $this->penerimaan->id,
            'id_transaksi' => 'BKU-UNLIM-02',
            'tanggal_transaksi' => '2026-09-15',
            'uraian' => 'Belanja Lain',
            'jenis_transaksi' => 'tunai',
            'total_transaksi_kotor' => 100000,
            'total_transaksi_bersih' => 100000,
        ]);

        $invalidResp = $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'buku_kas_umum_id' => $bku2->id,
                'foto_files' => [
                    UploadedFile::fake()->createWithContent('evil.php', '<?php echo 1;'),
                ],
            ]);
        $invalidResp->assertStatus(422);
    }

    public function test_bap_pdf_paginates_four_photos_per_page(): void
    {
        $bap = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_bap' => '010.BAP/PAGE/IX/2026',
            'tanggal_bap' => '2026-09-14',
            'nominal' => 1200000,
            'tampilkan_foto_pdf' => true,
        ]);

        $pngUri = 'data:image/png;base64,'.base64_encode($this->minimalPngBytes());
        $makeFotos = static function (int $count) use ($pngUri): array {
            $list = [];
            for ($i = 1; $i <= $count; $i++) {
                $list[] = ['data_uri' => $pngUri, 'caption' => "Foto {$i}"];
            }

            return $list;
        };

        $baseViewData = [
            'bap' => $bap,
            'bku' => $this->bku,
            'sekolah' => $this->sekolah,
            'hariBap' => 'Senin',
            'tanggalTerbilang' => 'empat belas',
            'bulanBap' => 'September',
            'tahunTerbilang' => 'dua ribu dua puluh enam',
            'tanggalSpFormatted' => '-',
            'tanggalPemeriksaanFormatted' => '-',
            'labelIdPihakPertama' => 'NIP',
            'namaSekolahLengkap' => 'SDN Bebas Foto BAP',
            'nominal' => 1200000,
            'terbilangText' => 'Satu juta dua ratus ribu rupiah',
            'fontSize' => 11,
        ];

        $html4 = view('pelengkap.bap_pdf', array_merge($baseViewData, [
            'fotoDataUris' => $makeFotos(4),
        ]))->render();

        $this->assertSame(1, substr_count($html4, '<div class="page-break"></div>'));
        $this->assertStringNotContainsString('Halaman Lampiran', $html4);

        $html6 = view('pelengkap.bap_pdf', array_merge($baseViewData, [
            'fotoDataUris' => $makeFotos(6),
        ]))->render();

        $this->assertSame(2, substr_count($html6, '<div class="page-break"></div>'));
        $this->assertStringContainsString('Halaman Lampiran 1 dari 2', $html6);
        $this->assertStringContainsString('Halaman Lampiran 2 dari 2', $html6);
        $this->assertStringContainsString('Foto 6', $html6);
    }

    public function test_word_template_service_and_engine_support_dynamic_bap_photo_tags_beyond_four(): void
    {
        $pngBytes = $this->minimalPngBytes();
        $fotos = [];
        for ($i = 1; $i <= 6; $i++) {
            $relPath = "bap_dokumentasi/dynamic_{$i}.png";
            Storage::disk('public')->put($relPath, $pngBytes);
            $fotos[] = [
                'path' => $relPath,
                'caption' => "Caption Dinamis {$i}",
                'original_name' => "dynamic_{$i}.png",
            ];
        }

        $bap = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_bap' => '011.BAP/WORD/IX/2026',
            'tanggal_bap' => '2026-09-14',
            'nominal' => 1200000,
            'foto_dokumentasi' => $fotos,
            'tampilkan_foto_pdf' => true,
        ]);

        /** @var SpjTemplateService $templateService */
        $templateService = app(SpjTemplateService::class);
        $buildVarsMethod = new ReflectionMethod(SpjTemplateService::class, 'buildBapVariables');
        $buildVarsMethod->setAccessible(true);
        $payload = $buildVarsMethod->invoke($templateService, $bap, 'reguler');

        $this->assertSame('Caption Dinamis 5', $payload['text']['foto_dokumentasi_5_keterangan'] ?? null);
        $this->assertSame('Caption Dinamis 6', $payload['text']['foto_dokumentasi_6_keterangan'] ?? null);
        $this->assertNotEmpty($payload['images']['foto_dokumentasi_5'] ?? null);
        $this->assertNotEmpty($payload['images']['foto_dokumentasi_6'] ?? null);

        $resolveMethod = new ReflectionMethod(SpjDocxTemplateEngine::class, 'resolveImageVariableBaseKey');
        $resolveMethod->setAccessible(true);

        $this->assertSame('foto_dokumentasi_6', $resolveMethod->invoke($templateService, 'foto_dokumentasi_6:8cm'));
        $this->assertSame('foto_dokumentasi_12', $resolveMethod->invoke($templateService, 'foto_dokumentasi_12'));
        $this->assertNull($resolveMethod->invoke($templateService, 'foto_dokumentasi_0'));

        // Pastikan template .docx berisi tag dinamis slot ke-5 terdeteksi sebagai recognized (termasuk dengan spasi)
        $tmpDocx = tempnam(sys_get_temp_dir(), 'bap_dyn_').'.docx';
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        $section->addText('${foto_dokumentasi_5}');
        $section->addText('${ foto_dokumentasi_5_keterangan }');
        $section->addText('${foto_dokumentasi_6}');
        $section->addText('${foto_dokumentasi_6_keterangan}');
        $phpWord->save($tmpDocx, 'Word2007');

        try {
            $analysis = $templateService->analyzeTemplateFile($tmpDocx, SpjTemplate::TYPE_BAP);
            $this->assertContains('foto_dokumentasi_5', $analysis['recognized']);
            $this->assertContains('foto_dokumentasi_5_keterangan', $analysis['recognized']);
            $this->assertNotContains('foto_dokumentasi_5', $analysis['unrecognized']);
            $this->assertNotContains('foto_dokumentasi_5_keterangan', $analysis['unrecognized']);
        } finally {
            @unlink($tmpDocx);
        }
    }

    public function test_kinerja_variant_supports_five_photos_and_compiles_dynamic_word_tags_while_clearing_unused_slots(): void
    {
        $pngBytes = $this->minimalPngBytes();

        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 75000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Ahmad',
            'sk_kepala_sekolah' => 'SK-KS-KNR/2026',
            'bendahara' => 'Siti Aminah',
            'sk_bendahara' => 'SK-BD-KNR/2026',
            'komite' => 'Budi Santoso',
            'nip_kepala_sekolah' => '197001012000011001',
            'nip_bendahara' => '198001012005012001',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
        ]);

        $kinerjaTerima = KinerjaPenerimaanDana::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'sumber_dana' => 'BOSP Kinerja',
            'tanggal_terima' => '2026-02-01',
            'jumlah_dana' => 25000000,
            'saldo_awal' => 0,
        ]);

        $kinerjaBku = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_kegiatan_id' => $this->bku->kode_kegiatan_id,
            'kode_rekening_id' => $this->bku->kode_rekening_id,
            'kinerja_penerimaan_dana_id' => $kinerjaTerima->id,
            'id_transaksi' => 'BKU-KNR-01',
            'tanggal_transaksi' => '2026-09-20',
            'uraian' => 'Belanja BOSP Kinerja',
            'jenis_transaksi' => 'tunai',
            'total_transaksi_kotor' => 500000,
            'total_transaksi_bersih' => 500000,
        ]);

        $files = [];
        $captions = [];
        for ($i = 1; $i <= 5; $i++) {
            $files[] = UploadedFile::fake()->createWithContent("kinerja_{$i}.png", $pngBytes);
            $captions[] = "Kinerja Foto {$i}";
        }

        $storeResp = $this->actingAs($this->bendahara)
            ->post(route('kinerja-bap.store'), [
                'kinerja_buku_kas_umum_id' => $kinerjaBku->id,
                'nomor_bap' => '012.BAP/KNR/IX/2026',
                'tanggal_bap' => '2026-09-20',
                'foto_files' => $files,
                'foto_captions' => $captions,
            ]);
        $storeResp->assertOk()->assertJsonPath('success', true);

        $bap = KinerjaBap::where('kinerja_buku_kas_umum_id', $kinerjaBku->id)->firstOrFail();
        $this->assertCount(5, $bap->foto_dokumentasi);

        // Upload & kompilasi template Word berisi slot 5 (terisi) dan slot 6 (kosong -> harus bersih)
        $docxPath = tempnam(sys_get_temp_dir(), 'bap_knr_').'.docx';
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        $section->addText('Foto 5: ${foto_dokumentasi_5}');
        $section->addText('Keterangan 5: ${foto_dokumentasi_5_keterangan}');
        $section->addText('Foto 6: ${foto_dokumentasi_6}');
        $section->addText('Keterangan 6: ${foto_dokumentasi_6_keterangan}');
        $phpWord->save($docxPath, 'Word2007');

        $tplResp = $this->actingAs($this->bendahara)
            ->post(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_BAP]), [
                'nama' => 'BAP 5+ Foto Test',
                'file' => new UploadedFile(
                    $docxPath,
                    'bap_5plus.docx',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    null,
                    true
                ),
            ]);
        $tplResp->assertCreated();
        $templateId = (int) $tplResp->json('data.id');

        $outDocxPath = null;
        try {
            $compileResp = $this->actingAs($this->bendahara)
                ->get(route('kinerja-bap.custom.docx', [$bap->id, $templateId]));
            $compileResp->assertOk();

            $outDocxPath = $compileResp->getFile()->getPathname();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($outDocxPath) === true);
            $xml = (string) $zip->getFromName('word/document.xml');
            $hasMedia = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with((string) $zip->getNameIndex($i), 'word/media/')) {
                    $hasMedia = true;
                    break;
                }
            }
            $zip->close();

            $this->assertTrue($hasMedia, 'Expected embedded media for ${foto_dokumentasi_5}');
            $this->assertStringContainsString('Kinerja Foto 5', $xml);
            $this->assertStringNotContainsString('foto_dokumentasi_5', $xml);
            $this->assertStringNotContainsString('foto_dokumentasi_6', $xml);
        } finally {
            @unlink($docxPath);
            if ($outDocxPath !== null) {
                @unlink($outDocxPath);
            }
        }
    }
}
