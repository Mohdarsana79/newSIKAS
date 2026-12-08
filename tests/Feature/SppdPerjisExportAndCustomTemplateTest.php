<?php

namespace Tests\Feature;

use App\Models\KwitansiPerjis;
use App\Models\Penganggaran;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\Sppd;
use App\Models\User;
use App\Services\SpjPrintManifestService;
use App\Services\SpjTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class SppdPerjisExportAndCustomTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected User $kepsek;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    /** @var array<int, string> */
    protected array $tempFilesToClean = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_export',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_export',
            'role' => 'kepala_sekolah',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Ibnu Hajar',
            'npsn' => config('app.npsn_code') ?: '20254321',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Sepinggan',
            'kecamatan' => 'Balikpapan Selatan',
            'kabupaten_kota' => 'Kota Balikpapan',
            'provinsi' => 'Kalimantan Timur',
            'alamat' => 'Jl. Pendidikan No. 1',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'pagu_anggaran' => 250000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Figa Galu M',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'H. Agus Salim',
            'nip_kepala_sekolah' => '197001011995011001',
            'nip_bendahara' => '198501012010012002',
            'tanggal_sk_kepala_sekolah' => '2026-01-05',
            'tanggal_sk_bendahara' => '2026-01-05',
            'sekolah_id' => $this->sekolah->id,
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

    public function test_standard_pdf_exports_work_for_sppd_and_kwitansi_perjis(): void
    {
        $this->actingAs($this->bendahara);

        $sppd = Sppd::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2026,
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'nomor_sppd' => '800.1.11.1/749/Disdikbud',
            'ppk_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_nama' => 'Rizky Adhitya Akbar, S.E',
            'maksud_perjalanan' => 'Uji Petik',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'lama_perjalanan' => 4,
            'pengikut' => [
                ['nama' => 'Figa Galu M', 'tanggal_lahir' => '01-01-1990', 'keterangan' => 'Bendahara'],
            ],
        ]);

        $perjis = KwitansiPerjis::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2026,
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'sppd_id' => $sppd->id,
            'nomor_rincian' => '800.1.11.1/749/Disdikbud',
            'terima_dari' => 'Pengguna Anggaran Dinas Pendidikan',
            'peserta_nama' => 'Rizky Adhitya Akbar, S.E',
            'tempat_tujuan' => 'SMP Negeri 3 Batam',
            'tujuan_singkat' => 'Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'lama_dinas' => 4,
            'tanggal_kwitansi' => '2026-08-04',
            'rincian_biaya' => [
                ['kategori' => 'uang_harian', 'uraian' => 'Non PNS', 'qty' => 4, 'satuan' => 'hari', 'tarif' => 240180, 'subtotal' => 960720],
                ['kategori' => 'penginapan', 'uraian' => 'Hotel', 'qty' => 3, 'satuan' => 'malam', 'tarif' => 750000, 'subtotal' => 2250000],
            ],
            'total_uang_harian' => 960720,
            'total_penginapan' => 2250000,
            'jumlah_biaya' => 3210720,
            'terbilang' => 'Tiga Juta Dua Ratus Sepuluh Ribu Tujuh Ratus Dua Puluh Rupiah',
        ]);

        foreach ([
            route('sppd.preview', ['id' => $sppd->id]),
            route('sppd.pdf', ['id' => $sppd->id]),
            route('sppd.download-all'),
            route('kwitansi-perjis.preview', ['id' => $perjis->id]),
            route('kwitansi-perjis.pdf', ['id' => $perjis->id]),
            route('kwitansi-perjis.download-all'),
        ] as $url) {
            $res = $this->get($url);
            $res->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $res->getContent());
        }
    }

    public function test_custom_word_templates_and_cetak_spj_manifest_support_sppd_and_kwitansi_perjis(): void
    {
        $this->actingAs($this->bendahara);

        // 1. Starter .docx valid untuk sppd & kwitansi_perjis
        $service = app(SpjTemplateService::class);
        foreach ([SpjTemplate::TYPE_SPPD, SpjTemplate::TYPE_KWITANSI_PERJIS] as $type) {
            $sample = $service->generateSampleDocx($type);
            $this->tempFilesToClean[] = $sample;
            $this->assertFileExists($sample);

            $resSample = $this->get(route('api.spj-templates.sample', ['type' => $type]));
            $resSample->assertOk();
        }

        // 2. Tolak file .docm
        $badFile = UploadedFile::fake()->create('macro.docm', 10);
        $this->postJson(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_SPPD]), [
            'nama' => 'Macro Bad',
            'file' => $badFile,
        ])->assertStatus(422);

        // 3. Upload template SPPD kustom dengan cloneRow pengikut + variabel form manual
        $sppdDocxPath = $this->buildSppdCustomDocx();
        $sppdUpload = new UploadedFile($sppdDocxPath, 'sppd_kustom.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $sppdTplRes = $this->postJson(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_SPPD]), [
            'nama' => 'Format Dinas Balikpapan',
            'file' => $sppdUpload,
        ]);
        $sppdTplRes->assertCreated()->assertJsonPath('success', true);
        $sppdTemplate = SpjTemplate::findOrFail($sppdTplRes->json('data.id'));

        // Kepala sekolah ditolak saat upload template
        $this->actingAs($this->kepsek);
        $this->postJson(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_SPPD]), [
            'nama' => 'Blocked',
        ])->assertForbidden();

        // 4. Upload template Kwitansi Perjis dengan tabel gabungan item_* + tabel per kategori uh_*, tr_*, pg_* + variabel kustom
        $this->actingAs($this->bendahara);
        $perjisDocxPath = $this->buildPerjisCustomDocx();
        $perjisUpload = new UploadedFile($perjisDocxPath, 'perjis_kustom.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $perjisTplRes = $this->postJson(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_KWITANSI_PERJIS]), [
            'nama' => 'Perjis Format Dinas',
            'file' => $perjisUpload,
        ]);
        $perjisTplRes->assertCreated()->assertJsonPath('success', true);
        $perjisTemplate = SpjTemplate::findOrFail($perjisTplRes->json('data.id'));

        $sppd = Sppd::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2026,
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'nomor_sppd' => '800.1.11.1/749/Disdikbud',
            'ppk_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_nama' => 'Rizky Adhitya Akbar, S.E',
            'maksud_perjalanan' => 'Mengikuti Uji Petik',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'lama_perjalanan' => 4,
            'pengikut' => [
                ['nama' => 'Pengikut Satu', 'tanggal_lahir' => '01-01-1991', 'keterangan' => 'Staf'],
                ['nama' => 'Pengikut Dua', 'tanggal_lahir' => '02-02-1992', 'keterangan' => 'Operator'],
            ],
            'custom_variables' => ['kode_surat_tugas' => 'ST-99/2026'],
        ]);

        $perjis = KwitansiPerjis::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2026,
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'sppd_id' => $sppd->id,
            'nomor_rincian' => '800.1.11.1/749/Disdikbud',
            'terima_dari' => 'Pengguna Anggaran Dinas Pendidikan',
            'peserta_nama' => 'Rizky Adhitya Akbar, S.E',
            'tempat_tujuan' => 'Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'lama_dinas' => 4,
            'tanggal_kwitansi' => '2026-04-23',
            'rincian_biaya' => [
                ['kategori' => 'uang_harian', 'uraian' => 'Non PNS', 'qty' => 4, 'satuan' => 'hari', 'tarif' => 240180, 'subtotal' => 960720],
                ['kategori' => 'transportasi', 'uraian' => 'BPN - BTH', 'qty' => 1, 'satuan' => 'kali', 'tarif' => 2019680, 'subtotal' => 2019680],
                ['kategori' => 'penginapan', 'uraian' => 'Hotel Batam', 'qty' => 3, 'satuan' => 'malam', 'tarif' => 750000, 'subtotal' => 2250000],
            ],
            'total_uang_harian' => 960720,
            'total_transportasi' => 2019680,
            'total_penginapan' => 2250000,
            'jumlah_biaya' => 5230400,
            'terbilang' => 'Lima Juta Dua Ratus Tiga Puluh Ribu Empat Ratus Rupiah',
            'custom_variables' => ['catatan_bendahara' => 'Lunas via Transfer'],
        ]);

        // Isolasi document_type: template Perjis dipakai ke endpoint SPPD harus 404
        $this->get(route('sppd.custom.docx', ['id' => $sppd->id, 'template' => $perjisTemplate->id]))->assertNotFound();

        // Kompilasi SPPD kustom & periksa XML hasilnya
        $compiledSppdPath = $service->compileSingleDocx($sppdTemplate, $sppd, 'reguler');
        $this->tempFilesToClean[] = $compiledSppdPath;
        $sppdXml = $this->readDocxXml($compiledSppdPath);
        $this->assertStringContainsString('800.1.11.1/749/Disdikbud', $sppdXml);
        $this->assertStringContainsString('Pengikut Satu', $sppdXml);
        $this->assertStringContainsString('Pengikut Dua', $sppdXml);
        $this->assertStringContainsString('ST-99/2026', $sppdXml);
        $this->assertStringNotContainsString('${', $sppdXml);

        // Kompilasi Kwitansi Perjis kustom & periksa multi-table cloneRow + custom_variables
        $compiledPerjisPath = $service->compileSingleDocx($perjisTemplate, $perjis, 'reguler');
        $this->tempFilesToClean[] = $compiledPerjisPath;
        $perjisXml = $this->readDocxXml($compiledPerjisPath);
        $this->assertStringContainsString('Non PNS', $perjisXml);
        $this->assertStringContainsString('BPN - BTH', $perjisXml);
        $this->assertStringContainsString('Hotel Batam', $perjisXml);
        $this->assertStringContainsString('5.230.400', $perjisXml);
        $this->assertStringContainsString('Lunas via Transfer', $perjisXml);
        $this->assertStringNotContainsString('${', $perjisXml);

        // Endpoint download DOCX single & bulk
        $this->get(route('sppd.custom.docx', ['id' => $sppd->id, 'template' => $sppdTemplate->id]))->assertOk();
        $this->get(route('kwitansi-perjis.custom.docx', ['id' => $perjis->id, 'template' => $perjisTemplate->id]))->assertOk();
        $this->get(route('sppd.custom.download-all', ['template' => $sppdTemplate->id, 'output' => 'docx']))->assertOk();
        $this->get(route('kwitansi-perjis.custom.download-all', ['template' => $perjisTemplate->id, 'output' => 'docx']))->assertOk();

        // 5. Verifikasi SpjPrintManifestService memuat SPPD & Kwitansi Perjis di BAB IV (bukti_transaksi)
        $manifest = app(SpjPrintManifestService::class)->buildManifest('reguler', 2026, 'tahap_1');
        $babIv = collect($manifest['chapters'])->firstWhere('key', 'bukti_transaksi');
        $this->assertNotNull($babIv);

        $babIvItems = collect($babIv['items']);
        $sppdItem = $babIvItems->firstWhere('key', 'sppd');
        $perjisItem = $babIvItems->firstWhere('key', 'kwitansi_perjis');

        $this->assertNotNull($sppdItem);
        $this->assertSame(1, $sppdItem['count']);
        $this->assertNotNull($perjisItem);
        $this->assertSame(1, $perjisItem['count']);
    }

    private function buildSppdCustomDocx(): string
    {
        $phpWord = new PhpWord;
        $sec = $phpWord->addSection();
        $sec->addText('SPPD: ${nomor_sppd} | Kode Tugas: ${kode_surat_tugas}');
        $tbl = $sec->addTable();
        $tbl->addRow();
        $tbl->addCell(1000)->addText('${pengikut_no}');
        $tbl->addCell(3000)->addText('${pengikut_nama}');
        $tbl->addCell(3000)->addText('${pengikut_keterangan}');

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sppd_test_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');
        $this->tempFilesToClean[] = $path;

        return $path;
    }

    private function buildPerjisCustomDocx(): string
    {
        $phpWord = new PhpWord;
        $sec = $phpWord->addSection();
        $sec->addText('Rincian: ${nomor_rincian} | Total: ${jumlah_biaya_rupiah} | Catatan: ${catatan_bendahara}');

        $tAll = $sec->addTable();
        $tAll->addRow();
        $tAll->addCell(1000)->addText('${item_no}');
        $tAll->addCell(4000)->addText('${item_uraian}');
        $tAll->addCell(2500)->addText('${item_subtotal_rupiah}');

        $tUh = $sec->addTable();
        $tUh->addRow();
        $tUh->addCell(4000)->addText('${uh_uraian}');
        $tUh->addCell(2500)->addText('${uh_subtotal_rupiah}');

        $tTr = $sec->addTable();
        $tTr->addRow();
        $tTr->addCell(4000)->addText('${tr_uraian}');
        $tTr->addCell(2500)->addText('${tr_subtotal_rupiah}');

        $tPg = $sec->addTable();
        $tPg->addRow();
        $tPg->addCell(4000)->addText('${pg_uraian}');
        $tPg->addCell(2500)->addText('${pg_subtotal_rupiah}');

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'perjis_test_'.uniqid('', true).'.docx';
        $phpWord->save($path, 'Word2007');
        $this->tempFilesToClean[] = $path;

        return $path;
    }

    private function readDocxXml(string $docxPath): string
    {
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($docxPath) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return $xml;
    }
}
