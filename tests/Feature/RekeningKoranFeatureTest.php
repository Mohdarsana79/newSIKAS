<?php

namespace Tests\Feature;

use App\Models\BosdaPenganggaran;
use App\Models\Penganggaran;
use App\Models\RekeningKoran;
use App\Models\RekeningKoranArsip;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\SpjPrintManifestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class RekeningKoranFeatureTest extends TestCase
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
        Storage::fake('public');

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_rk',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_rk',
            'role' => 'kepala_sekolah',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN INPRES GELENGNGE',
            'npsn' => config('app.npsn_code') ?: '40200315',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Gelengnge',
            'kecamatan' => 'Bangkurung',
            'kabupaten_kota' => 'Kabupaten Banggai Laut',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'DESA GELENGNGE KECAMATAN BANGKURUNG',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'pagu_anggaran' => 150000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Hasanuddin, S.Pd',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Siti Aminah, S.Pd',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'Ahmad Yani',
            'nip_kepala_sekolah' => '197501012000031001',
            'jenis_nip_kepala_sekolah' => 'NIP',
            'nip_bendahara' => '198505052010012005',
            'jenis_nip_bendahara' => 'NIP',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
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

    /**
     * @param  array<int, string>  $lines
     * @param  array<int, string>  $itemColumns
     */
    protected function createDocxFile(array $lines, array $itemColumns = []): string
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        foreach ($lines as $line) {
            $section->addText($line);
        }

        if ($itemColumns !== []) {
            $table = $section->addTable();
            $table->addRow();
            foreach ($itemColumns as $col) {
                $table->addCell(1800)->addText($col);
            }
        }

        $baseTmp = tempnam(sys_get_temp_dir(), 'rk_tpl_');
        if ($baseTmp !== false && is_file($baseTmp)) {
            @unlink($baseTmp);
        }
        $path = ($baseTmp ?: sys_get_temp_dir().DIRECTORY_SEPARATOR.'rk_tpl_'.uniqid('', true)).'.docx';
        $phpWord->save($path, 'Word2007');
        $this->tempFilesToClean[] = $path;

        return $path;
    }

    public function test_catatan_rekening_koran_crud_logo_upload_replace_remove_and_bank_sulteng_ledger(): void
    {
        $logoFile = UploadedFile::fake()->image('bank_sulteng_logo.png', 160, 80);

        $mutasiItems = [
            [
                'no_arsip' => 'OBD1',
                'tanggal' => '2026-01-21',
                'kode' => 'P411',
                'uraian' => 'PENCAIRAN DANA BOS REGULER TAHAP I',
                'mutasi_debet' => 0,
                'mutasi_kredit' => 53200000,
            ],
            [
                'no_arsip' => 'C223',
                'tanggal' => '2026-02-04',
                'kode' => 'C223',
                'uraian' => 'TARIK TUNAI BOSP',
                'mutasi_debet' => 50000000,
                'mutasi_kredit' => 0,
            ],
            [
                'no_arsip' => 'OBD2',
                'tanggal' => '2026-08-08',
                'kode' => 'P411',
                'uraian' => 'PENCAIRAN DANA BOS REGULER TAHAP II',
                'mutasi_debet' => 0,
                'mutasi_kredit' => 53077461,
            ],
            [
                'no_arsip' => 'B161',
                'tanggal' => '2026-08-15',
                'kode' => 'B161',
                'uraian' => 'PB KE REK PENYEDIA BELANJA SIPLAH',
                'mutasi_debet' => 51400000,
                'mutasi_kredit' => 0,
            ],
            [
                'no_arsip' => 'B301',
                'tanggal' => '2026-09-30',
                'kode' => 'B301',
                'uraian' => 'BIAYA ADM / PAJAK BUNGA BANK',
                'mutasi_debet' => 46160,
                'mutasi_kredit' => 0,
            ],
        ];

        $storeResp = $this->actingAs($this->bendahara)
            ->post(route('rekening-koran.store'), [
                'tahun_anggaran' => 2026,
                'nama_bank' => 'BANK SULTENG',
                'kantor_cabang' => 'CAPEM BANGKURUNG',
                'alamat_bank' => 'Desa Lantibung, Kec. Bangkurung',
                'logo_bank' => $logoFile,
                'nama_nasabah' => 'SDN INPRES GELENGNGE',
                'alamat_nasabah' => 'DESA GELENGNGE KECAMATAN BANGKURUNG',
                'nomor_rekening' => '2020102000162',
                'mata_uang' => 'IDR - INDONESIAN RUPIAH',
                'periode_awal' => '2026-01-01',
                'periode_akhir' => '2026-11-28',
                'saldo_awal' => 0,
                'mutasi_items' => json_encode($mutasiItems),
                'kota_cetak' => 'Bangkurung',
                'tanggal_cetak' => '2026-11-28',
                'nama_penandatangan' => 'Siti Aminah, S.Pd',
                'jabatan_penandatangan' => 'Bendahara Sekolah',
            ]);

        $storeResp->assertOk()->assertJsonPath('success', true);

        $rk = RekeningKoran::firstOrFail();
        $this->assertSame('reguler', $rk->variant);
        $this->assertSame(101446160.0, (float) $rk->total_mutasi_debet);
        $this->assertSame(106277461.0, (float) $rk->total_mutasi_kredit);
        $this->assertSame(4831301.0, (float) $rk->saldo_akhir);
        $this->assertSame('K', $rk->saldo_akhir_dk);
        $this->assertNotNull($rk->logo_bank_path);
        Storage::disk('public')->assertExists((string) $rk->logo_bank_path);

        // Verify logo media endpoint
        $this->actingAs($this->bendahara)
            ->get(route('rekening-koran-media.show', ['filename' => basename((string) $rk->logo_bank_path)]))
            ->assertOk();

        // Verify search endpoint (both PostgreSQL & SQLite LIKE compatibility)
        $searchResp = $this->actingAs($this->bendahara)
            ->getJson(route('api.rekening-koran.search', ['search' => 'GELENGNGE', 'tahun' => '2026']));
        $searchResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.mutasi_count', 5)
            ->assertJsonPath('data.0.saldo_akhir_dk', 'K');

        // Replace and then remove logo via update endpoint
        $oldLogoPath = (string) $rk->logo_bank_path;
        $newLogo = UploadedFile::fake()->image('bank_logo_new.png', 180, 90);
        $this->actingAs($this->bendahara)
            ->post(route('rekening-koran.update', ['id' => $rk->id]), [
                '_method' => 'PUT',
                'tahun_anggaran' => 2026,
                'nama_bank' => 'BANK SULTENG SYARIAH',
                'nomor_rekening' => '2020102000162',
                'logo_bank' => $newLogo,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $rk->refresh();
        Storage::disk('public')->assertMissing($oldLogoPath);
        Storage::disk('public')->assertExists((string) $rk->logo_bank_path);

        $replacedLogoPath = (string) $rk->logo_bank_path;
        $this->actingAs($this->bendahara)
            ->post(route('rekening-koran.update', ['id' => $rk->id]), [
                '_method' => 'PUT',
                'tahun_anggaran' => 2026,
                'nama_bank' => 'BANK SULTENG',
                'nomor_rekening' => '2020102000162',
                'remove_logo_bank' => '1',
            ])
            ->assertOk();

        $rk->refresh();
        $this->assertNull($rk->logo_bank_path);
        Storage::disk('public')->assertMissing($replacedLogoPath);

        // Delete
        $this->actingAs($this->bendahara)
            ->deleteJson(route('rekening-koran.destroy', ['id' => $rk->id]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('rekening_korans', ['id' => $rk->id]);
    }

    public function test_default_pdf_preview_and_blade_rendering(): void
    {
        $rk = RekeningKoran::create([
            'variant' => 'reguler',
            'sekolah_id' => $this->sekolah->id,
            'tahun_anggaran' => 2026,
            'nama_bank' => 'BANK SULTENG',
            'kantor_cabang' => 'CAPEM BANGKURUNG',
            'alamat_bank' => 'Jl. Pelabuhan Lantibung',
            'nama_nasabah' => 'SDN INPRES GELENGNGE',
            'alamat_nasabah' => 'DESA GELENGNGE KECAMATAN BANGKURUNG',
            'nomor_rekening' => '2020102000162',
            'mata_uang' => 'IDR - INDONESIAN RUPIAH',
            'periode_awal' => '2026-01-01',
            'periode_akhir' => '2026-11-28',
            'saldo_awal' => 0,
            'total_mutasi_debet' => 50000000,
            'total_mutasi_kredit' => 53200000,
            'saldo_akhir' => 3200000,
            'saldo_akhir_dk' => 'K',
            'mutasi_items' => [
                [
                    'no_arsip' => 'OBD1',
                    'tanggal' => '2026-01-21',
                    'valuta' => '',
                    'kode' => 'P411',
                    'uraian' => 'PENCAIRAN DANA BOS',
                    'mutasi_debet' => 0,
                    'mutasi_kredit' => 53200000,
                    'saldo' => 53200000,
                    'dk' => 'K',
                ],
                [
                    'no_arsip' => 'C223',
                    'tanggal' => '2026-02-04',
                    'valuta' => '',
                    'kode' => 'C223',
                    'uraian' => 'TARIK TUNAI BOSP',
                    'mutasi_debet' => 50000000,
                    'mutasi_kredit' => 0,
                    'saldo' => 3200000,
                    'dk' => 'K',
                ],
            ],
            'kota_cetak' => 'Bangkurung',
            'tanggal_cetak' => '2026-11-28',
            'nama_penandatangan' => 'Siti Aminah, S.Pd',
            'jabatan_penandatangan' => 'Bendahara Sekolah',
        ]);

        $previewResp = $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.preview', ['id' => $rk->id]));
        $previewResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewResp->headers->get('Content-Type'));

        $pdfResp = $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.pdf', ['id' => $rk->id]));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));

        $html = view('pelengkap.rekening_koran_pdf', [
            'rk' => $rk,
            'items' => $rk->mutasi_items,
            'logoDataUri' => null,
            'periodeLabel' => '01/01/2026 s.d 28/11/2026',
            'tanggalCetakFormatted' => '28 November 2026',
            'fontSize' => '8.5pt',
        ])->render();

        $this->assertStringContainsString('REKENING KORAN', $html);
        $this->assertStringContainsString('BANK SULTENG', $html);
        $this->assertStringContainsString('2020102000162', $html);
        $this->assertStringContainsString('SALDO AWAL', $html);
        $this->assertStringContainsString('MUTASI DB', $html);
        $this->assertStringContainsString('MUTASI KR', $html);
        $this->assertStringContainsString('SALDO AKHIR', $html);
    }

    public function test_arsip_rekening_koran_pdf_and_image_upload_filter_preview_download_pdf_and_delete(): void
    {
        $validPdf = UploadedFile::fake()->createWithContent(
            'rekening_koran_sulteng.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF"
        );
        $validImage = UploadedFile::fake()->image('scan_rek_koran.png', 500, 700);
        $invalidSpoofedPdf = UploadedFile::fake()->createWithContent('spoofed.pdf', 'not-a-valid-pdf-header');

        // Reject invalid magic bytes PDF
        $this->actingAs($this->bendahara)
            ->post(route('api.rekening-koran.arsip.store'), [
                'tahun_anggaran' => 2026,
                'judul' => 'Arsip Palsu',
                'file' => $invalidSpoofedPdf,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Store valid PDF archive
        $pdfStoreResp = $this->actingAs($this->bendahara)
            ->post(route('api.rekening-koran.arsip.store'), [
                'tahun_anggaran' => 2026,
                'judul' => 'Arsip RK PDF Bank Sulteng',
                'nama_bank' => 'BANK SULTENG',
                'nomor_rekening' => '2020102000162',
                'periode_awal' => '2026-01-01',
                'periode_akhir' => '2026-06-30',
                'file' => $validPdf,
            ]);
        $pdfStoreResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.file_kind', 'pdf');

        // Store valid PNG archive
        $imgStoreResp = $this->actingAs($this->bendahara)
            ->post(route('api.rekening-koran.arsip.store'), [
                'tahun_anggaran' => 2026,
                'judul' => 'Scan Foto RK Halaman 1',
                'nama_bank' => 'BANK SULTENG',
                'nomor_rekening' => '2020102000162',
                'periode_awal' => '2026-07-01',
                'periode_akhir' => '2026-11-28',
                'file' => $validImage,
            ]);
        $imgStoreResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.file_kind', 'image');

        $pdfArsip = RekeningKoranArsip::where('file_kind', 'pdf')->firstOrFail();
        $imgArsip = RekeningKoranArsip::where('file_kind', 'image')->firstOrFail();

        Storage::disk('local')->assertExists($pdfArsip->file_path);
        Storage::disk('local')->assertExists($imgArsip->file_path);

        // Filter & search
        $this->actingAs($this->bendahara)
            ->getJson(route('api.rekening-koran.arsip.index', ['file_kind' => 'pdf', 'tahun' => '2026']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $pdfArsip->id);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.rekening-koran.arsip.index', ['file_kind' => 'image', 'search' => 'Halaman']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $imgArsip->id);

        // Preview / download & export PDF endpoints
        $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.arsip.file', ['id' => $pdfArsip->id]))
            ->assertOk();

        $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.arsip.file', ['id' => $imgArsip->id, 'download' => '1']))
            ->assertOk();

        $pdfExportPdf = $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.arsip.pdf', ['id' => $pdfArsip->id]));
        $pdfExportPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfExportPdf->headers->get('Content-Type'));

        $imgExportPdf = $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.arsip.pdf', ['id' => $imgArsip->id]));
        $imgExportPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $imgExportPdf->headers->get('Content-Type'));

        // Delete both archives and verify files deleted
        $pdfPath = $pdfArsip->file_path;
        $imgPath = $imgArsip->file_path;

        $this->actingAs($this->bendahara)
            ->deleteJson(route('api.rekening-koran.arsip.destroy', ['id' => $pdfArsip->id]))
            ->assertOk();
        $this->actingAs($this->bendahara)
            ->deleteJson(route('api.rekening-koran.arsip.destroy', ['id' => $imgArsip->id]))
            ->assertOk();

        Storage::disk('local')->assertMissing($pdfPath);
        Storage::disk('local')->assertMissing($imgPath);
    }

    public function test_custom_word_template_sample_upload_and_compile_for_rekening_koran(): void
    {
        $sampleResp = $this->actingAs($this->bendahara)
            ->get(route('api.spj-templates.sample', ['type' => SpjTemplate::TYPE_REKENING_KORAN]));
        $sampleResp->assertOk();
        $samplePath = $sampleResp->getFile()->getPathname();
        $this->tempFilesToClean[] = $samplePath;
        $this->assertGreaterThan(1000, filesize($samplePath));

        $docxPath = $this->createDocxFile([
            'Bank: ${nama_bank} | Rekening: ${nomor_rekening}',
            'Saldo Akhir: ${saldo_akhir} (${saldo_akhir_dk})',
            'Logo: ${logo_bank}',
        ], [
            '${item_no_arsip}',
            '${item_tanggal}',
            '${item_keterangan}',
            '${item_debet}',
            '${item_kredit}',
            '${item_saldo}',
        ]);

        $uploadedDocx = new UploadedFile(
            $docxPath,
            'template_rk_custom.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $storeTplResp = $this->actingAs($this->bendahara)
            ->post(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_REKENING_KORAN]), [
                'nama' => 'Rekening Koran Custom Bank Sulteng',
                'deskripsi' => 'Template Word Rekening Koran',
                'file' => $uploadedDocx,
            ]);

        $storeTplResp->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.document_type', 'rekening_koran')
            ->assertJsonPath('data.has_item_table', true);

        $templateId = (int) $storeTplResp->json('data.id');

        $logoPath = UploadedFile::fake()->image('rk_logo.png', 140, 60)->store('rekening_koran_logos', 'public');

        $rk = RekeningKoran::create([
            'variant' => 'reguler',
            'sekolah_id' => $this->sekolah->id,
            'tahun_anggaran' => 2026,
            'nama_bank' => 'BANK SULTENG CUSTOM',
            'kantor_cabang' => 'CAPEM BANGKURUNG',
            'logo_bank_path' => is_string($logoPath) ? $logoPath : null,
            'nama_nasabah' => 'SDN INPRES GELENGNGE',
            'nomor_rekening' => '2020102000999',
            'periode_awal' => '2026-01-01',
            'periode_akhir' => '2026-06-30',
            'saldo_awal' => 0,
            'total_mutasi_debet' => 1000000,
            'total_mutasi_kredit' => 5831301,
            'saldo_akhir' => 4831301,
            'saldo_akhir_dk' => 'K',
            'mutasi_items' => [
                [
                    'no_arsip' => 'OBD99',
                    'tanggal_transaksi' => '21/01/2026',
                    'kode' => 'P411',
                    'keterangan' => 'PENCAIRAN TAHAP 1',
                    'mutasi_debet' => 0,
                    'mutasi_kredit' => 5831301,
                    'saldo' => 5831301,
                    'dk' => 'K',
                ],
                [
                    'no_arsip' => 'C224',
                    'tanggal_transaksi' => '10/02/2026',
                    'kode' => 'C224',
                    'keterangan' => 'BELANJA ATK',
                    'mutasi_debet' => 1000000,
                    'mutasi_kredit' => 0,
                    'saldo' => 4831301,
                    'dk' => 'K',
                ],
            ],
        ]);

        $compileResp = $this->actingAs($this->bendahara)
            ->get(route('rekening-koran.custom.docx', ['id' => $rk->id, 'template' => $templateId]));
        $compileResp->assertOk();

        $outDocxPath = $compileResp->getFile()->getPathname();
        $this->tempFilesToClean[] = $outDocxPath;

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($outDocxPath) === true);
        $xml = $zip->getFromName('word/document.xml');

        $hasMediaImage = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (is_string($entryName) && str_starts_with($entryName, 'word/media/')) {
                $hasMediaImage = true;
                break;
            }
        }
        $zip->close();

        $this->assertIsString($xml);
        $this->assertStringContainsString('BANK SULTENG CUSTOM', $xml);
        $this->assertStringContainsString('2020102000999', $xml);
        $this->assertStringContainsString('4,831,301.00', $xml);
        $this->assertStringContainsString('PENCAIRAN TAHAP 1', $xml);
        $this->assertTrue($hasMediaImage, 'Embedded bank logo image must exist under word/media/');
    }

    public function test_multi_variant_isolation_bab_v_manifest_and_rbac_enforcement(): void
    {
        BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Hasanuddin, S.Pd',
            'nip_kepala_sekolah' => '197501012000031001',
            'sk_kepala_sekolah' => 'SK-KS-BOSDA/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Siti Aminah, S.Pd',
            'nip_bendahara' => '198505052010012005',
            'sk_bendahara' => 'SK-BD-BOSDA/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ahmad Yani',
            'status_persetujuan' => 'disetujui',
        ]);

        // Store Catatan & Arsip on BOSDA variant
        $this->actingAs($this->bendahara)
            ->post(route('bosda-rekening-koran.store'), [
                'tahun_anggaran' => 2026,
                'nama_bank' => 'BANK SULTENG BOSDA',
                'nomor_rekening' => '999000111',
                'nama_nasabah' => 'SDN INPRES GELENGNGE',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bosdaPdf = UploadedFile::fake()->createWithContent('bosda_rk.pdf', "%PDF-1.4\n%%EOF");
        $this->actingAs($this->bendahara)
            ->post(route('bosda-api.rekening-koran.arsip.store'), [
                'tahun_anggaran' => 2026,
                'judul' => 'Arsip BOSDA Saja',
                'file' => $bosdaPdf,
            ])
            ->assertOk();

        // Reguler search & arsip must NOT return BOSDA records
        $this->actingAs($this->bendahara)
            ->getJson(route('api.rekening-koran.search'))
            ->assertOk()
            ->assertJsonPath('total', 0);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.rekening-koran.arsip.index'))
            ->assertOk()
            ->assertJsonPath('total', 0);

        // Create Reguler records for BAB V Manifest & RBAC checks
        $regulerRk = RekeningKoran::create([
            'variant' => 'reguler',
            'sekolah_id' => $this->sekolah->id,
            'tahun_anggaran' => 2026,
            'nama_bank' => 'BANK SULTENG REGULER',
            'nama_nasabah' => 'SDN INPRES GELENGNGE',
            'nomor_rekening' => '2020102000162',
            'periode_awal' => '2026-01-01',
            'periode_akhir' => '2026-06-30',
            'saldo_awal' => 0,
            'total_mutasi_debet' => 1000000,
            'total_mutasi_kredit' => 2500000,
            'saldo_akhir' => 1500000,
            'saldo_akhir_dk' => 'K',
            'mutasi_items' => [],
        ]);

        $regulerPdfPath = UploadedFile::fake()
            ->createWithContent('reguler_arsip.pdf', "%PDF-1.4\n%%EOF")
            ->store('rekening_koran_arsip/reguler', 'local');

        $regulerArsip = RekeningKoranArsip::create([
            'variant' => 'reguler',
            'sekolah_id' => $this->sekolah->id,
            'tahun_anggaran' => 2026,
            'judul' => 'Arsip Reguler Tahap 1',
            'periode_awal' => '2026-01-01',
            'periode_akhir' => '2026-06-30',
            'file_path' => (string) $regulerPdfPath,
            'original_filename' => 'reguler_arsip.pdf',
            'mime_type' => 'application/pdf',
            'file_kind' => 'pdf',
            'file_size' => 16,
            'uploaded_by' => $this->bendahara->id,
        ]);

        $manifest = app(SpjPrintManifestService::class)->buildManifest('reguler', 2026, 'tahap_1');
        $babV = collect($manifest['chapters'] ?? [])->firstWhere('key', 'lampiran_eksternal');
        $this->assertNotNull($babV);

        $rkItem = collect($babV['items'] ?? [])->firstWhere('key', 'rekening_koran');
        $arsipItem = collect($babV['items'] ?? [])->firstWhere('key', 'rekening_koran_arsip');
        $this->assertNotNull($rkItem);
        $this->assertNotNull($arsipItem);
        $this->assertGreaterThanOrEqual(1, (int) ($rkItem['count'] ?? 0));
        $this->assertGreaterThanOrEqual(1, (int) ($arsipItem['count'] ?? 0));

        // RBAC: kepala_sekolah read-only
        $this->actingAs($this->kepsek)
            ->get(route('rekening-koran.index'))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->get(route('rekening-koran.preview', ['id' => $regulerRk->id]))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->get(route('rekening-koran.arsip.file', ['id' => $regulerArsip->id]))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->postJson(route('rekening-koran.store'), [
                'tahun_anggaran' => 2026,
                'nama_bank' => 'FORBIDDEN BANK',
                'nomor_rekening' => '123456',
            ])
            ->assertForbidden();

        $this->actingAs($this->kepsek)
            ->deleteJson(route('rekening-koran.destroy', ['id' => $regulerRk->id]))
            ->assertForbidden();

        $this->actingAs($this->kepsek)
            ->post(route('api.rekening-koran.arsip.store'), [
                'tahun_anggaran' => 2026,
                'judul' => 'FORBIDDEN ARSIP',
                'file' => UploadedFile::fake()->createWithContent('forbidden.pdf', "%PDF-1.4\n%%EOF"),
            ])
            ->assertForbidden();

        $this->actingAs($this->kepsek)
            ->deleteJson(route('api.rekening-koran.arsip.destroy', ['id' => $regulerArsip->id]))
            ->assertForbidden();
    }
}
