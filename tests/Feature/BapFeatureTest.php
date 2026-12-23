<?php

namespace Tests\Feature;

use App\Models\Bap;
use App\Models\Bast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\SuratPesanan;
use App\Models\User;
use App\Services\SpjPrintManifestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class BapFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected User $kepsek;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kodeKegiatan;

    protected RekeningBelanja $rekeningBelanja;

    protected PenerimaanDana $penerimaanDana;

    /** @var array<int, string> */
    protected array $tempFilesToClean = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bap',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_bap',
            'role' => 'kepala_sekolah',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMPN 3 Harapan',
            'npsn' => config('app.npsn_code') ?: '20254321',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Cibeber',
            'kecamatan' => 'Cimahi Selatan',
            'kabupaten_kota' => 'Kota Cimahi',
            'provinsi' => 'Jawa Barat',
            'alamat' => 'Jl. Raya Baros No. 10',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'pagu_anggaran' => 150000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Budi Santoso, M.Pd',
            'sk_kepala_sekolah' => 'SK-KS-10/2026',
            'bendahara' => 'Siti Aminah, S.Pd',
            'sk_bendahara' => 'SK-BD-10/2026',
            'komite' => 'H. Ahmad Yani',
            'nip_kepala_sekolah' => '197001012000011001',
            'jenis_nip_kepala_sekolah' => 'NIY',
            'nip_bendahara' => '198505052010012005',
            'jenis_nip_bendahara' => 'NIP',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
            'sekolah_id' => $this->sekolah->id,
        ]);

        $this->kodeKegiatan = KodeKegiatan::create([
            'kode' => '05.08.01',
            'program' => 'Pengembangan Sarana dan Prasarana',
            'sub_program' => 'Pemeliharaan Sarana',
            'uraian' => 'Belanja Perlengkapan Kantor & Materai',
        ]);

        $this->rekeningBelanja = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor',
            'kategori' => 'Operasional',
        ]);

        $this->penerimaanDana = PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'jumlah_dana' => 80000000,
            'tanggal_terima' => '2026-01-20',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFilesToClean as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFilesToClean = [];

        parent::tearDown();
    }

    protected function createBkuWithDetails(
        string $idTransaksi = 'BKU-BAP-001',
        string $uraian = 'Materai 10.000 & ATK Kantor',
        string $tanggal = '2026-09-14',
        string $penerima = 'CV. Mitra Mandiri',
        float $total = 150000
    ): BukuKasUmum {
        $bku = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'id_transaksi' => $idTransaksi,
            'tanggal_transaksi' => $tanggal,
            'uraian' => $uraian,
            'uraian_opsional' => $uraian,
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => $total,
            'dibelanjakan' => $total,
            'total_transaksi_kotor' => $total,
            'nama_penerima_pembayaran' => $penerima,
            'nama_toko' => $penerima,
            'alamat_toko' => 'Jl. Sudirman No. 88',
        ]);

        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bku->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'uraian' => $uraian,
            'volume' => 10,
            'satuan' => 'lembar',
            'harga_satuan' => $total / 10,
            'jumlah' => $total,
            'kondisi' => 'Baik',
        ]);

        return $bku;
    }

    protected function buildMinimalPngBytes(int $width = 24, int $height = 18): string
    {
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        };

        $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $scanline = "\x00".str_repeat("\x33\x99\xFF", $width);
        $raw = str_repeat($scanline, $height);
        $idat = gzcompress($raw, 9) ?: '';

        return "\x89PNG\r\n\x1A\n"
            .$chunk('IHDR', $ihdr)
            .$chunk('IDAT', $idat)
            .$chunk('IEND', '');
    }

    protected function createDocxFile(array $lines): string
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        foreach ($lines as $line) {
            $section->addText($line);
        }

        $baseTmp = tempnam(sys_get_temp_dir(), 'bap_tpl_');
        if ($baseTmp !== false && is_file($baseTmp)) {
            @unlink($baseTmp);
        }
        $path = ($baseTmp ?: sys_get_temp_dir().DIRECTORY_SEPARATOR.'bap_tpl_'.uniqid('', true)).'.docx';
        $phpWord->save($path, 'Word2007');
        $this->tempFilesToClean[] = $path;

        return $path;
    }

    public function test_bku_available_endpoint_prefills_from_sp_bast_and_excludes_existing_bap(): void
    {
        $bku = $this->createBkuWithDetails('BKU-PREFILL-01', 'Pembelian Materai 10.000', '2026-09-14', 'CV. Mitra Mandiri', 250000);

        SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_sp' => '007.SP/MEU/IX/2026',
            'tanggal_sp' => '2026-09-10',
            'pihak_kesatu_nama' => 'Drs. Budi Santoso, M.Pd',
            'pihak_kedua_nama_perusahaan' => 'CV. Media Edukasi Utama',
            'pihak_kedua_penanggung_jawab' => 'Andi Wijaya',
            'pihak_kedua_alamat' => 'Jl. Asia Afrika No. 45',
        ]);

        Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_bast' => '007.SHP/MEU/IX/2026',
            'tanggal_bast' => '2026-09-12',
            'pihak_pertama_nama' => 'Andi Wijaya',
            'pihak_pertama_jabatan' => 'Direktur',
            'pihak_pertama_instansi' => 'CV. Media Edukasi Utama',
            'pihak_pertama_alamat' => 'Jl. Asia Afrika No. 45',
        ]);

        $resp = $this->actingAs($this->bendahara)
            ->getJson(route('api.bap.bku-available', ['tahun' => 2026]));

        $resp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bku->id)
            ->assertJsonPath('data.0.jenis_nip_kepala_sekolah', 'NIY')
            ->assertJsonPath('data.0.prefill.pihak_pertama_nama', 'Drs. Budi Santoso, M.Pd')
            ->assertJsonPath('data.0.prefill.pihak_kedua_nama', 'Andi Wijaya')
            ->assertJsonPath('data.0.prefill.pihak_kedua_instansi', 'CV. Media Edukasi Utama')
            ->assertJsonPath('data.0.prefill.nomor_sp', '007.SP/MEU/IX/2026')
            ->assertJsonPath('data.0.prefill.nomor_pemeriksaan', '007.SHP/MEU/IX/2026')
            ->assertJsonPath('data.0.prefill.nominal', 250000);

        Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_bap' => '007.BAP/IX/2026',
            'nominal' => 250000,
        ]);

        $afterResp = $this->actingAs($this->bendahara)
            ->getJson(route('api.bap.bku-available', ['tahun' => 2026]));

        $afterResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');
    }

    public function test_bap_crud_multi_photo_upload_update_media_serving_and_validation(): void
    {
        $bku = $this->createBkuWithDetails('BKU-CRUD-01', 'Pengadaan ATK', '2026-09-14', 'Toko Karya', 500000);
        $pngBytes = $this->buildMinimalPngBytes();

        $foto1 = UploadedFile::fake()->createWithContent('foto_transfer.png', $pngBytes);
        $foto2 = UploadedFile::fake()->createWithContent('foto_nota.png', $pngBytes);

        // 1. Store BAP with 2 photos
        $storeResp = $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'buku_kas_umum_id' => $bku->id,
                'nomor_bap' => '008.BAP/BOS/IX/2026',
                'tanggal_bap' => '2026-09-14',
                'pihak_pertama_nama' => 'Drs. Budi Santoso, M.Pd',
                'pihak_pertama_nip' => '197001012000011001',
                'pihak_pertama_jabatan' => 'Kepala Sekolah SMPN 3 Harapan',
                'pihak_pertama_alamat' => 'Jl. Raya Baros No. 10',
                'pihak_kedua_nama' => 'Rudi Hartono',
                'pihak_kedua_jabatan' => 'Direktur',
                'pihak_kedua_instansi' => 'Toko Karya',
                'pihak_kedua_alamat' => 'Jl. Sudirman No. 88',
                'nomor_sp' => '008.SP/IX/2026',
                'tanggal_sp' => '2026-09-10',
                'uraian_pekerjaan' => 'Pengadaan ATK',
                'nomor_pemeriksaan' => '008.BA/IX/2026',
                'tanggal_pemeriksaan' => '2026-09-12',
                'persentase_pekerjaan' => '100%',
                'nama_kegiatan' => 'Kegiatan Biaya Operasional Sekolah',
                'nominal' => 500000,
                'tampilkan_foto_pdf' => '1',
                'foto_files' => [$foto1, $foto2],
                'foto_captions' => ['Bukti transfer bank', 'Penyerahan kwitansi'],
            ]);

        $storeResp->assertOk()
            ->assertJsonPath('success', true);

        $bap = Bap::where('buku_kas_umum_id', $bku->id)->firstOrFail();
        $this->assertCount(2, $bap->foto_dokumentasi);
        $this->assertTrue($bap->tampilkan_foto_pdf);
        $this->assertSame('Bukti transfer bank', $bap->foto_dokumentasi[0]['caption']);

        $storedPath1 = $bap->foto_dokumentasi[0]['path'];
        $storedPath2 = $bap->foto_dokumentasi[1]['path'];
        Storage::disk('public')->assertExists($storedPath1);
        Storage::disk('public')->assertExists($storedPath2);

        // 2. Serve stored media via /bap-media/{filename}
        $mediaResp = $this->actingAs($this->bendahara)
            ->get(route('bap-media.show', ['filename' => basename($storedPath1)]));

        $mediaResp->assertOk();
        $this->assertStringStartsWith('image/png', (string) $mediaResp->headers->get('Content-Type'));
        $this->assertSame('nosniff', $mediaResp->headers->get('X-Content-Type-Options'));

        $this->actingAs($this->bendahara)
            ->get(route('bap-media.show', ['filename' => 'tidak_ada_file.png']))
            ->assertNotFound();

        // 3. Allow > 4 photos on update (1 existing + 4 new = 5)
        $fivePhotosResp = $this->actingAs($this->bendahara)
            ->post(route('bap.update', $bap->id), [
                '_method' => 'PUT',
                'existing_fotos' => json_encode([
                    [
                        'path' => $storedPath1,
                        'caption' => 'Keep',
                        'original_name' => 'foto_transfer.png',
                    ],
                ]),
                'foto_files' => [
                    UploadedFile::fake()->createWithContent('a.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('b.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('c.png', $pngBytes),
                    UploadedFile::fake()->createWithContent('d.png', $pngBytes),
                ],
            ]);
        $fivePhotosResp->assertOk()->assertJsonPath('success', true);
        $this->assertCount(5, $bap->fresh()->foto_dokumentasi);

        // 4. Update: keep foto1 with new caption, drop foto2, add foto3, disable tampilkan_foto_pdf
        $foto3 = UploadedFile::fake()->createWithContent('foto_barang.png', $pngBytes);
        $updateResp = $this->actingAs($this->bendahara)
            ->post(route('bap.update', $bap->id), [
                '_method' => 'PUT',
                'nomor_bap' => '008.BAP/BOS/IX/2026-REV',
                'tanggal_bap' => '2026-09-15',
                'nominal' => 550000,
                'tampilkan_foto_pdf' => '0',
                'existing_fotos' => json_encode([
                    [
                        'path' => $storedPath1,
                        'caption' => 'Bukti transfer bank (revisi)',
                        'original_name' => 'foto_transfer.png',
                    ],
                ]),
                'foto_files' => [$foto3],
                'foto_captions' => ['Dokumentasi barang diterima'],
            ]);

        $updateResp->assertOk()->assertJsonPath('success', true);
        $bap->refresh();
        $this->assertSame('008.BAP/BOS/IX/2026-REV', $bap->nomor_bap);
        $this->assertFalse($bap->tampilkan_foto_pdf);
        $this->assertCount(2, $bap->foto_dokumentasi);
        $this->assertSame('Bukti transfer bank (revisi)', $bap->foto_dokumentasi[0]['caption']);
        $this->assertSame('Dokumentasi barang diterima', $bap->foto_dokumentasi[1]['caption']);

        Storage::disk('public')->assertExists($storedPath1);
        Storage::disk('public')->assertMissing($storedPath2);
        $storedPath3 = $bap->foto_dokumentasi[1]['path'];
        Storage::disk('public')->assertExists($storedPath3);

        // 5. Destroy BAP removes DB row and cleans up stored photos
        $deleteResp = $this->actingAs($this->bendahara)
            ->deleteJson(route('bap.destroy', $bap->id));
        $deleteResp->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseMissing('baps', ['id' => $bap->id]);
        Storage::disk('public')->assertMissing($storedPath1);
        Storage::disk('public')->assertMissing($storedPath3);
    }

    public function test_default_pdf_renders_dynamic_nip_label_terbilang_and_conditional_photo_page(): void
    {
        $bku = $this->createBkuWithDetails('BKU-PDF-01', 'Materai 10.000', '2026-09-14', 'CV. Media Edukasi Utama', 150000);
        $pngBytes = $this->buildMinimalPngBytes();
        $storedPhotoPath = 'bap_dokumentasi/uji_pdf_foto.png';
        Storage::disk('public')->put($storedPhotoPath, $pngBytes);

        $bap = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_bap' => '007.BAP/IHCS - BOSD/IX/2026',
            'tanggal_bap' => '2026-09-14',
            'pihak_pertama_nama' => 'Drs. Budi Santoso, M.Pd',
            'pihak_pertama_nip' => '197001012000011001',
            'pihak_pertama_jabatan' => 'Kepala Sekolah SMPN 3 Harapan',
            'pihak_pertama_alamat' => 'Jl. Raya Baros No. 10',
            'pihak_kedua_nama' => 'Andi Wijaya',
            'pihak_kedua_jabatan' => 'Direktur',
            'pihak_kedua_instansi' => 'CV. Media Edukasi Utama',
            'pihak_kedua_alamat' => 'Jl. Asia Afrika No. 45',
            'nomor_sp' => '007.SP/MEU/IX/2026',
            'tanggal_sp' => '2026-09-10',
            'uraian_pekerjaan' => 'Materai 10.000',
            'nomor_pemeriksaan' => '007.SHP/MEU/IX/2026',
            'tanggal_pemeriksaan' => '2026-09-12',
            'persentase_pekerjaan' => '100%',
            'nama_kegiatan' => 'Kegiatan Biaya Operasional Sekolah',
            'nominal' => 150000,
            'foto_dokumentasi' => [
                ['path' => $storedPhotoPath, 'caption' => 'Penyerahan bukti bayar', 'original_name' => 'uji.png'],
            ],
            'tampilkan_foto_pdf' => true,
        ]);

        // Hit real preview PDF endpoint
        $previewResp = $this->actingAs($this->bendahara)
            ->get(route('bap.preview', $bap->id));
        $previewResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewResp->headers->get('Content-Type'));

        // Verify Blade HTML content directly when tampilkan_foto_pdf = true
        $htmlWithPhotos = view('pelengkap.bap_pdf', [
            'bap' => $bap,
            'bku' => $bku,
            'sekolah' => $this->sekolah,
            'hariBap' => 'Senin',
            'tanggalTerbilang' => 'empat belas',
            'bulanBap' => 'September',
            'tahunTerbilang' => 'dua ribu dua puluh enam',
            'tanggalSpFormatted' => '10 September 2026',
            'tanggalPemeriksaanFormatted' => '12 September 2026',
            'labelIdPihakPertama' => 'NIY',
            'namaSekolahLengkap' => 'SMPN 3 Harapan',
            'nominal' => 150000,
            'terbilangText' => 'Seratus lima puluh ribu rupiah',
            'fotoDataUris' => [
                ['data_uri' => 'data:image/png;base64,'.base64_encode($pngBytes), 'caption' => 'Penyerahan bukti bayar'],
            ],
            'fontSize' => 11,
        ])->render();

        $this->assertStringContainsString('BERITA ACARA PEMBAYARAN', $htmlWithPhotos);
        $this->assertStringContainsString('<td class="party-label">NIY</td>', $htmlWithPhotos);
        $this->assertStringContainsString('197001012000011001', $htmlWithPhotos);
        $this->assertStringContainsString('150.000', $htmlWithPhotos);
        $this->assertStringContainsString('Seratus lima puluh ribu rupiah', $htmlWithPhotos);
        $this->assertStringContainsString('007.SP/MEU/IX/2026', $htmlWithPhotos);
        $this->assertStringContainsString('007.SHP/MEU/IX/2026', $htmlWithPhotos);
        $this->assertStringContainsString('LAMPIRAN DOKUMENTASI PEMBAYARAN', $htmlWithPhotos);
        $this->assertStringContainsString('Penyerahan bukti bayar', $htmlWithPhotos);

        // Verify Page 2 is omitted when tampilkan_foto_pdf = false
        $bap->update(['tampilkan_foto_pdf' => false]);
        $htmlWithoutPhotos = view('pelengkap.bap_pdf', [
            'bap' => $bap->fresh(),
            'bku' => $bku,
            'sekolah' => $this->sekolah,
            'hariBap' => 'Senin',
            'tanggalTerbilang' => 'empat belas',
            'bulanBap' => 'September',
            'tahunTerbilang' => 'dua ribu dua puluh enam',
            'tanggalSpFormatted' => '10 September 2026',
            'tanggalPemeriksaanFormatted' => '12 September 2026',
            'labelIdPihakPertama' => 'NUPTK',
            'namaSekolahLengkap' => 'SMPN 3 Harapan',
            'nominal' => 150000,
            'terbilangText' => 'Seratus lima puluh ribu rupiah',
            'fotoDataUris' => [
                ['data_uri' => 'data:image/png;base64,'.base64_encode($pngBytes), 'caption' => 'Penyerahan bukti bayar'],
            ],
            'fontSize' => 11,
        ])->render();

        $this->assertStringContainsString('<td class="party-label">NUPTK</td>', $htmlWithoutPhotos);
        $this->assertStringNotContainsString('LAMPIRAN DOKUMENTASI PEMBAYARAN', $htmlWithoutPhotos);
    }

    public function test_custom_word_template_sample_upload_and_compile_with_embedded_photo(): void
    {
        // 1. Sample DOCX download works for type=bap
        $sampleResp = $this->actingAs($this->bendahara)
            ->get(route('api.spj-templates.sample', ['type' => SpjTemplate::TYPE_BAP]));
        $sampleResp->assertOk();
        $samplePath = $sampleResp->getFile()->getPathname();
        $this->tempFilesToClean[] = $samplePath;
        $this->assertGreaterThan(1000, filesize($samplePath));

        // 2. Upload custom Word template containing text & photo placeholders
        $docxPath = $this->createDocxFile([
            'Nomor BAP: ${nomor_bap}',
            'Identitas (${pihak_pertama_jenis_id}): ${pihak_pertama_nama} - ${pihak_pertama_nip}',
            'Nominal: ${nominal_rupiah} (${terbilang})',
            'Foto 1: ${foto_dokumentasi_1}',
            'Keterangan Foto 1: ${foto_dokumentasi_1_keterangan}',
        ]);

        $uploadedDocx = new UploadedFile(
            $docxPath,
            'template_bap_custom.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $storeTplResp = $this->actingAs($this->bendahara)
            ->post(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_BAP]), [
                'nama' => 'BAP Custom Sekolah',
                'deskripsi' => 'Dengan foto dokumentasi',
                'file' => $uploadedDocx,
            ]);

        $storeTplResp->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.document_type', 'bap');

        $this->assertContains('nomor_bap', $storeTplResp->json('data.detected_variables.recognized'));
        $this->assertContains('pihak_pertama_jenis_id', $storeTplResp->json('data.detected_variables.recognized'));
        $this->assertContains('foto_dokumentasi_1', $storeTplResp->json('data.detected_variables.image_vars'));

        $templateId = (int) $storeTplResp->json('data.id');

        // 3. Create BAP with 1 uploaded photo on public fake disk and compile custom DOCX
        $bku = $this->createBkuWithDetails('BKU-WORD-01', 'Cetak Banner Kegiatan', '2026-09-18', 'CV. Kreatif', 350000);
        $storedPhotoPath = 'bap_dokumentasi/foto_word_test.png';
        Storage::disk('public')->put($storedPhotoPath, $this->buildMinimalPngBytes(40, 30));

        $bap = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_bap' => '099.BAP/KREATIF/IX/2026',
            'tanggal_bap' => '2026-09-18',
            'pihak_pertama_nama' => 'Drs. Budi Santoso, M.Pd',
            'pihak_pertama_nip' => '197001012000011001',
            'pihak_pertama_jabatan' => 'Kepala Sekolah',
            'pihak_kedua_nama' => 'Dedi Kurniawan',
            'pihak_kedua_instansi' => 'CV. Kreatif',
            'uraian_pekerjaan' => 'Cetak Banner Kegiatan',
            'nominal' => 350000,
            'foto_dokumentasi' => [
                ['path' => $storedPhotoPath, 'caption' => 'Foto penyerahan banner', 'original_name' => 'banner.png'],
            ],
            'tampilkan_foto_pdf' => true,
        ]);

        $compileResp = $this->actingAs($this->bendahara)
            ->get(route('bap.custom.docx', [$bap->id, $templateId]));
        $compileResp->assertOk();

        $outDocxPath = $compileResp->getFile()->getPathname();
        $this->tempFilesToClean[] = $outDocxPath;

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($outDocxPath) === true);
        $xml = $zip->getFromName('word/document.xml');
        $hasEmbeddedMedia = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if (str_starts_with($entryName, 'word/media/')) {
                $hasEmbeddedMedia = true;
                break;
            }
        }
        $zip->close();

        $this->assertIsString($xml);
        $this->assertStringContainsString('099.BAP/KREATIF/IX/2026', $xml);
        $this->assertStringContainsString('NIY', $xml);
        $this->assertStringContainsString('Drs. Budi Santoso, M.Pd', $xml);
        $this->assertStringContainsString('Foto penyerahan banner', $xml);
        $this->assertTrue($hasEmbeddedMedia, 'Expected word/media/* image embedded for ${foto_dokumentasi_1}');
    }

    public function test_bosda_variant_bab_iv_manifest_and_rbac_enforcement(): void
    {
        $bosdaPenganggaran = BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 75000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Budi Santoso, M.Pd',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-BOSDA/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Siti Aminah, S.Pd',
            'nip_bendahara' => '198505052010012005',
            'sk_bendahara' => 'SK-BD-BOSDA/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'H. Ahmad Yani',
            'status_persetujuan' => 'disetujui',
        ]);

        $bosdaBku = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'id_transaksi' => 'BOSDA-BKU-01',
            'tanggal_transaksi' => '2026-09-20',
            'uraian' => 'Belanja Operasional BOSDA',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 420000,
            'dibelanjakan' => 420000,
            'total_transaksi_kotor' => 420000,
            'nama_penerima_pembayaran' => 'CV. Cahaya Abadi',
        ]);

        // BOSDA store
        $this->actingAs($this->bendahara)
            ->post(route('bosda-bap.store'), [
                'bosda_buku_kas_umum_id' => $bosdaBku->id,
                'nomor_bap' => '001.BAP/BOSDA/IX/2026',
                'tanggal_bap' => '2026-09-20',
                'nominal' => 420000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('bosda_baps', [
            'bosda_buku_kas_umum_id' => $bosdaBku->id,
            'nomor_bap' => '001.BAP/BOSDA/IX/2026',
        ]);

        // Create Reguler BAP for BAB IV SPJ Manifest & RBAC checks
        $regulerBku = $this->createBkuWithDetails('BKU-RBAC-01', 'Belanja Spidol', '2026-02-10', 'Toko Buku', 90000);
        $regulerBap = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $regulerBku->id,
            'nomor_bap' => '010.BAP/REG/II/2026',
            'tanggal_bap' => '2026-02-10',
            'nominal' => 90000,
        ]);

        // Verify BAB IV SPJ Manifest includes 'bap' with count >= 1
        $manifest = app(SpjPrintManifestService::class)->buildManifest(
            'reguler',
            2026,
            'tahap_1'
        );

        $babIv = collect($manifest['chapters'] ?? [])->firstWhere('key', 'bukti_transaksi');
        $this->assertNotNull($babIv);
        $bapItem = collect($babIv['items'] ?? [])->firstWhere('key', 'bap');
        $this->assertNotNull($bapItem);
        $this->assertGreaterThanOrEqual(1, (int) ($bapItem['count'] ?? 0));

        // RBAC: kepala_sekolah is read-only
        $this->actingAs($this->kepsek)
            ->get(route('bap.index'))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->get(route('bap.preview', $regulerBap->id))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->postJson(route('bap.store'), [
                'buku_kas_umum_id' => $regulerBku->id,
                'nomor_bap' => 'FORBIDDEN',
            ])
            ->assertForbidden();

        $this->actingAs($this->kepsek)
            ->deleteJson(route('bap.destroy', $regulerBap->id))
            ->assertForbidden();
    }
}
