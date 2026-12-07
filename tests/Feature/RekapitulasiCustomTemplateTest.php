<?php

namespace Tests\Feature;

use App\Config\VariantConfig;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KodeKegiatan;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\SpjPrintManifestService;
use App\Services\SpjTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class RekapitulasiCustomTemplateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{bendahara: User, kepsek: User, sekolah: SekolahProfile, penganggaran: Penganggaran}
     */
    private function seedScenario(): array
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $kepsek = User::factory()->create(['role' => 'kepala_sekolah']);

        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Negeri 1 Rekap Kustom',
            'npsn' => '70009799',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 11',
        ]);

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $sekolah->id,
            'pagu_anggaran' => 120000000,
            'tahun_anggaran' => 2025,
            'kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '196909172007012017',
            'sk_kepala_sekolah' => 'SK-KS-2025',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Ibu Bendahara, S.Pd',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BEND-2025',
            'tanggal_sk_bendahara' => '2025-01-02',
            'komite' => 'H. Ketua Komite',
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2025-01-20',
            'jumlah_dana' => 60000000,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2025-02-05',
            'jumlah_penarikan' => 5000000,
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2025,
            'sumber_dana' => 'reguler',
            'kode' => '05.05.01',
            'program' => 'Pengembangan Sarana',
            'sub_program' => 'Pemeliharaan',
            'uraian' => 'Belanja ATK & Modal',
        ]);

        $rekBhp = RekeningBelanja::create([
            'tahun' => 2025,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat Tulis Kantor',
            'kategori' => 'Operasi',
        ]);

        $rekBhm = RekeningBelanja::create([
            'tahun' => 2025,
            'kode_rekening' => '5.2.02.05.01.0005',
            'rincian_objek' => 'Belanja Modal Peralatan Komputer',
            'kategori' => 'Modal',
        ]);

        $bkuTunai = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekBhp->id,
            'id_transaksi' => 'BPU-001',
            'tanggal_transaksi' => '2025-02-10',
            'jenis_transaksi' => 'tunai',
            'uraian' => 'Pembelian Kertas HVS A4',
            'anggaran' => 1500000,
            'dibelanjakan' => 1100000,
            'total_transaksi_kotor' => 1100000,
            'pajak' => 'PPN',
            'persen_pajak' => 11,
            'total_pajak' => 110000,
            'ntpn' => '000000025045XR91',
            'tanggal_lapor' => '2025-02-12',
            'is_bunga_record' => false,
        ]);

        BukuKasUmumUraianDetail::create([
            'penganggaran_id' => $penganggaran->id,
            'buku_kas_umum_id' => $bkuTunai->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekBhp->id,
            'uraian' => 'Kertas HVS A4 70gr',
            'satuan' => 'Rim',
            'volume' => 20,
            'harga_satuan' => 55000,
            'subtotal' => 1100000,
            'jumlah' => 1100000,
        ]);

        $bkuModal = BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekBhm->id,
            'id_transaksi' => 'BNU-001',
            'tanggal_transaksi' => '2025-02-15',
            'jenis_transaksi' => 'non-tunai',
            'uraian' => 'Pembelian Printer Sekolah',
            'anggaran' => 4000000,
            'dibelanjakan' => 3500000,
            'total_transaksi_kotor' => 3500000,
            'pajak' => 'PPN',
            'persen_pajak' => 11,
            'total_pajak' => 350000,
            'ntpn' => '111111125045XR91',
            'tanggal_lapor' => '2025-02-15',
            'is_bunga_record' => false,
        ]);

        BukuKasUmumUraianDetail::create([
            'penganggaran_id' => $penganggaran->id,
            'buku_kas_umum_id' => $bkuModal->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekBhm->id,
            'uraian' => 'Printer InkTank Epson',
            'satuan' => 'Unit',
            'volume' => 1,
            'harga_satuan' => 3500000,
            'subtotal' => 3500000,
            'jumlah' => 3500000,
        ]);

        return compact('bendahara', 'kepsek', 'sekolah', 'penganggaran');
    }

    private function extractDocumentXml(string $docxPath): string
    {
        $zip = new \ZipArchive;
        $opened = $zip->open($docxPath);
        $this->assertTrue($opened === true, 'Compiled DOCX must be a valid zip archive');
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return $xml;
    }

    private function createCustomDocxWithExtraTag(string $type): string
    {
        $service = app(SpjTemplateService::class);
        $starterPath = $service->generateSampleDocx($type);

        // Create a compact custom docx containing recognized tags + custom tag ${nama_pengawas}
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();
        $section->addText('Dokumen: '.SpjTemplate::labelForType($type));
        $section->addText('Sekolah: ${nama_sekolah} (${npsn}) - ${periode_label}');
        $section->addText('Pengawas: ${nama_pengawas} | Catatan Kosong: ${catatan_kosong}');

        $table = $section->addTable();
        $row = $table->addRow();
        $itemKeys = $service->itemTableKeysForType($type);
        $firstKey = $itemKeys[0] ?? 'item_no';
        $secondKey = $itemKeys[1] ?? $firstKey;
        $row->addCell(2000)->addText('${'.$firstKey.'}');
        $row->addCell(4000)->addText('${'.$secondKey.'}');

        $customPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_custom_'.$type.'_'.uniqid().'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($customPath);

        if (is_file($starterPath)) {
            @unlink($starterPath);
        }

        return $customPath;
    }

    public function test_all_11_rekapitulasi_types_support_catalog_starter_upload_custom_values_and_docx_compilation(): void
    {
        Storage::fake('local');
        $ctx = $this->seedScenario();
        $this->actingAs($ctx['bendahara']);

        $this->assertCount(12, SpjTemplate::REKAPITULASI_TYPES);

        foreach (SpjTemplate::REKAPITULASI_TYPES as $type) {
            // 1. Katalog tag tersedia via API
            $indexRes = $this->getJson(route('api.spj-templates.index', ['type' => $type]));
            $indexRes->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('document_type', $type);
            $this->assertNotEmpty($indexRes->json('variable_catalog'), "Catalog for {$type} should not be empty");

            // 2. Starter .docx berhasil diunduh
            $sampleRes = $this->get(route('api.spj-templates.sample', ['type' => $type]));
            $sampleRes->assertOk();

            // 3. Upload template .docx kustom dengan tag kustom ${nama_pengawas} & ${catatan_kosong}
            $tmpDocx = $this->createCustomDocxWithExtraTag($type);
            $upload = new UploadedFile(
                $tmpDocx,
                "template_{$type}.docx",
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true
            );

            $storeRes = $this->post(route('api.spj-templates.store', ['type' => $type]), [
                'nama' => 'Format Dinas '.strtoupper($type),
                'deskripsi' => 'Template uji '.$type,
                'file' => $upload,
            ]);

            $storeRes->assertCreated()
                ->assertJsonPath('success', true);

            $templateId = (int) $storeRes->json('data.id');
            $this->assertGreaterThan(0, $templateId);
            $this->assertContains('nama_pengawas', $storeRes->json('data.detected_variables.unrecognized'));

            // 4. Simpan nilai default tag kustom
            $patchRes = $this->patchJson(
                route('api.spj-templates.custom-values', ['type' => $type, 'template' => $templateId]),
                ['default_custom_values' => ['nama_pengawas' => 'Drs. Pengawas Pembina']]
            );
            $patchRes->assertOk()
                ->assertJsonPath('data.default_custom_values.nama_pengawas', 'Drs. Pengawas Pembina');

            // 5. Kompilasi & unduh hasil Word (.docx)
            $query = [
                'tahun' => 2025,
                'bulan' => 'februari',
                'periode' => 'februari',
                'jenis_laporan' => 'bulanan',
                'fase' => 'Tahunan',
                'bku_mode' => 'sikas',
            ];

            $docxRes = $this->get(route('rekapitulasi.custom.docx', array_merge(
                ['type' => $type, 'template' => $templateId],
                $query
            )));
            $docxRes->assertOk();

            $compiledFile = $docxRes->baseResponse->getFile()->getPathname();
            $xml = $this->extractDocumentXml($compiledFile);

            $this->assertStringContainsString('SMP Negeri 1 Rekap Kustom', $xml, "School name missing in {$type}");
            $this->assertStringContainsString('Drs. Pengawas Pembina', $xml, "Default custom value missing in {$type}");
            $this->assertStringNotContainsString('${nama_sekolah}', $xml, "Unreplaced system tag in {$type}");
            $this->assertStringNotContainsString('${nama_pengawas}', $xml, "Unreplaced custom tag in {$type}");
            $this->assertStringNotContainsString('${catatan_kosong}', $xml, "Unfilled custom tag leaked in {$type}");

            if (is_file($tmpDocx)) {
                @unlink($tmpDocx);
            }
        }
    }

    public function test_multi_month_compilation_merges_months_into_single_docx(): void
    {
        Storage::fake('local');
        $ctx = $this->seedScenario();
        $this->actingAs($ctx['bendahara']);

        $tmpDocx = $this->createCustomDocxWithExtraTag(SpjTemplate::TYPE_BKP_BANK);
        $upload = new UploadedFile(
            $tmpDocx,
            'bkp_bank_multi.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $storeRes = $this->post(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_BKP_BANK]), [
            'nama' => 'BKP Bank Multi Bulan',
            'file' => $upload,
        ])->assertCreated();

        $templateId = (int) $storeRes->json('data.id');

        $docxRes = $this->get(route('rekapitulasi.custom.docx', [
            'type' => SpjTemplate::TYPE_BKP_BANK,
            'template' => $templateId,
            'tahun' => 2025,
            'bulan' => 'Tahap 1',
        ]));
        $docxRes->assertOk();

        $xml = $this->extractDocumentXml($docxRes->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('Bulan Januari Tahun Anggaran 2025', $xml);
        $this->assertStringContainsString('Bulan Juni Tahun Anggaran 2025', $xml);

        if (is_file($tmpDocx)) {
            @unlink($tmpDocx);
        }
    }

    public function test_cetak_spj_manifest_includes_all_11_rekapitulasi_custom_templates(): void
    {
        $this->seedScenario();

        $created = [];
        foreach (SpjTemplate::REKAPITULASI_TYPES as $type) {
            $created[$type] = SpjTemplate::create([
                'document_type' => $type,
                'nama' => 'Kustom '.strtoupper($type),
                'file_path' => "spj_templates/{$type}/dummy.docx",
                'original_filename' => 'dummy.docx',
                'file_size' => 1024,
                'has_item_table' => true,
            ]);
        }

        $manifest = app(SpjPrintManifestService::class)->buildManifest(
            variant: VariantConfig::REGULER,
            tahun: 2025,
            periodeType: 'tahap_1',
            groupingMode: 'per_jenis',
        );

        $penatausahaanChapter = collect($manifest['chapters'])->firstWhere('key', 'penatausahaan');
        $this->assertNotNull($penatausahaanChapter);

        $expectedMap = [
            'bku' => SpjTemplate::TYPE_BKP_UMUM,
            'bkp_tunai' => SpjTemplate::TYPE_BKP_PEMBANTU,
            'bkp_bank' => SpjTemplate::TYPE_BKP_BANK,
            'bkp_pajak' => SpjTemplate::TYPE_BKP_PAJAK,
            'bkp_rob' => SpjTemplate::TYPE_ROB,
            'bkp_reg' => SpjTemplate::TYPE_REG,
            'ba_kas' => SpjTemplate::TYPE_BA,
            'rekap_realisasi' => SpjTemplate::TYPE_REALISASI,
            'rekap_realisasi_rekening' => SpjTemplate::TYPE_REK_REALISASI,
            'daftar_bhp' => SpjTemplate::TYPE_BHP,
            'daftar_bhm' => SpjTemplate::TYPE_BHM,
        ];

        $itemsByKey = collect($penatausahaanChapter['items'])->keyBy('key');
        foreach ($expectedMap as $itemKey => $docType) {
            $item = $itemsByKey->get($itemKey);
            $this->assertNotNull($item, "Penatausahaan item {$itemKey} missing from manifest");

            $tplId = 'custom:'.$created[$docType]->id;
            $availableIds = array_column($item['available_templates'], 'id');
            $this->assertContains($tplId, $availableIds, "Custom template {$tplId} missing in available_templates for {$itemKey}");

            $this->assertNotEmpty($item['chunks'], "Item {$itemKey} should have at least 1 chunk");
            $firstChunk = $item['chunks'][0];
            $this->assertArrayHasKey($tplId, $firstChunk['urls_by_template']);
            $this->assertStringContainsString("/rekapitulasi/custom/{$docType}/{$created[$docType]->id}/pdf", $firstChunk['urls_by_template'][$tplId]);
        }
    }

    public function test_rbac_kepala_sekolah_can_read_but_cannot_mutate_rekapitulasi_templates(): void
    {
        Storage::fake('local');
        $ctx = $this->seedScenario();

        $tpl = SpjTemplate::create([
            'document_type' => SpjTemplate::TYPE_BKP_BANK,
            'nama' => 'Template Bank RBAC',
            'file_path' => 'spj_templates/bkp_bank/rbac.docx',
            'original_filename' => 'rbac.docx',
            'file_size' => 1024,
            'has_item_table' => true,
        ]);

        $this->actingAs($ctx['kepsek']);

        $this->getJson(route('api.spj-templates.index', ['type' => SpjTemplate::TYPE_BKP_BANK]))
            ->assertOk();

        $this->patchJson(
            route('api.spj-templates.custom-values', ['type' => SpjTemplate::TYPE_BKP_BANK, 'template' => $tpl->id]),
            ['default_custom_values' => ['nama_pengawas' => 'Blocked']]
        )->assertForbidden();
    }
}
