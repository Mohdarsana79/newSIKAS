<?php

namespace Tests\Feature;

use App\Models\Bast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BosdaSpk;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\Spk;
use App\Models\SuratPesanan;
use App\Models\User;
use App\Services\SpjPrintManifestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class SpkFeatureTest extends TestCase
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

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_spk',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_spk',
            'role' => 'kepala_sekolah',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Ibnu Hajar Comprehensive',
            'npsn' => config('app.npsn_code') ?: '70009721',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Damai',
            'kecamatan' => 'Balikpapan Selatan',
            'kabupaten_kota' => 'Kota Balikpapan',
            'provinsi' => 'Kalimantan Timur',
            'alamat' => 'Komp. Kartini Residence Perum Balikpapan Dua Blok A1 No. 16A',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'pagu_anggaran' => 250000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'sk_kepala_sekolah' => 'SK-KS-11/2026',
            'bendahara' => 'Siti Aminah, S.Pd',
            'sk_bendahara' => 'SK-BD-11/2026',
            'komite' => 'H. Ahmad Yani',
            'nip_kepala_sekolah' => 'IHB-14012',
            'jenis_nip_kepala_sekolah' => 'NIY',
            'nip_bendahara' => '198505052010012005',
            'jenis_nip_bendahara' => 'NIY',
            'tanggal_sk_kepala_sekolah' => '2026-01-03',
            'tanggal_sk_bendahara' => '2026-01-03',
            'sekolah_id' => $this->sekolah->id,
        ]);

        $this->kodeKegiatan = KodeKegiatan::create([
            'kode' => '05.08.01',
            'program' => 'Pengelolaan Pendidikan Sekolah Menengah',
            'sub_program' => 'Operasional Perkantoran',
            'uraian' => 'Belanja Materai & Alat Tulis',
        ]);

        $this->rekeningBelanja = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan untuk Kegiatan Kantor',
            'kategori' => 'Operasional',
        ]);

        $this->penerimaanDana = PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'jumlah_dana' => 100000000,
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

    protected function createBkuWithMateraiDetail(
        string $idTransaksi = 'BKU-SPK-001',
        string $uraian = 'Materai 10.000',
        string $tanggal = '2026-10-12',
        float $qty = 80,
        float $hargaSatuan = 10000
    ): BukuKasUmum {
        $total = $qty * $hargaSatuan;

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
            'nama_penerima_pembayaran' => 'Efendi',
            'nama_toko' => 'CV. Mitra Edusarana Utama',
        ]);

        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $bku->id,
            'kode_kegiatan_id' => $this->kodeKegiatan->id,
            'rekening_belanja_id' => $this->rekeningBelanja->id,
            'uraian' => 'Materai',
            'volume' => $qty,
            'satuan' => 'Buah',
            'harga_satuan' => $hargaSatuan,
            'jumlah' => $total,
            'kondisi' => 'Baik',
        ]);

        return $bku;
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
                $table->addCell(2000)->addText($col);
            }
        }

        $baseTmp = tempnam(sys_get_temp_dir(), 'spk_tpl_');
        if ($baseTmp !== false && is_file($baseTmp)) {
            @unlink($baseTmp);
        }
        $path = ($baseTmp ?: sys_get_temp_dir().DIRECTORY_SEPARATOR.'spk_tpl_'.uniqid('', true)).'.docx';
        $phpWord->save($path, 'Word2007');
        $this->tempFilesToClean[] = $path;

        return $path;
    }

    public function test_bku_available_endpoint_prefills_pmk_tax_items_and_excludes_existing_spk(): void
    {
        $bku = $this->createBkuWithMateraiDetail('BKU-SPK-PREFILL', 'Materai 10.000', '2026-10-12', 80, 10000);

        SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_sp' => '007.SP/MEU/IX/2026',
            'tanggal_sp' => '2026-10-10',
            'pihak_kedua_nama_perusahaan' => 'CV. Mitra Edusarana Utama',
            'pihak_kedua_penanggung_jawab' => 'Efendi',
        ]);

        Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_bast' => '007.SHP/MEU/IX/2026',
            'tanggal_bast' => '2026-10-12',
            'pihak_pertama_nama' => 'Efendi',
            'pihak_pertama_jabatan' => 'Direktur',
            'pihak_pertama_instansi' => 'CV. Mitra Edusarana Utama',
        ]);

        $resp = $this->actingAs($this->bendahara)
            ->getJson(route('api.spk.bku-available', ['tahun' => 2026]));

        $resp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bku->id)
            ->assertJsonPath('data.0.prefill.nama_satuan_pendidikan', 'SMP Ibnu Hajar Comprehensive')
            ->assertJsonPath('data.0.prefill.nama_paket', 'Pengelolaan Pendidikan Sekolah Menengah')
            ->assertJsonPath('data.0.prefill.pihak_pertama_nama', 'Rizky Adhitya Akbar, S.E')
            ->assertJsonPath('data.0.prefill.pihak_kedua_nama', 'Efendi')
            ->assertJsonPath('data.0.prefill.pihak_kedua_instansi', 'CV. Mitra Edusarana Utama')
            ->assertJsonPath('data.0.prefill.sub_total', 800000)
            ->assertJsonPath('data.0.prefill.dpp_nilai_lain', 660661)
            ->assertJsonPath('data.0.prefill.ppn_12', 79279)
            ->assertJsonPath('data.0.prefill.dpp_pph', 720721)
            ->assertJsonPath('data.0.prefill.total_harga', 800000);

        Spk::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_spk' => '007.SPK/IHCS/X/2026',
            'sub_total' => 800000,
            'total_harga' => 800000,
        ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.spk.bku-available', ['tahun' => 2026]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_spk_crud_with_rincian_items_and_manual_tax_override(): void
    {
        $bku = $this->createBkuWithMateraiDetail('BKU-SPK-CRUD', 'Materai 10.000', '2026-10-12', 80, 10000);

        $storeResp = $this->actingAs($this->bendahara)
            ->postJson(route('spk.store'), [
                'buku_kas_umum_id' => $bku->id,
                'nomor_spk' => '007.SPK/IHCS-BOSDA/IX/2026',
                'tanggal_spk' => '2026-10-12',
                'nama_satuan_pendidikan' => 'SMP Ibnu Hajar Comprehensive',
                'nama_paket' => 'Pengelolaan Pendidikan Sekolah Menengah',
                'uraian_paket' => 'Materai 10.000',
                'sumber_dana' => 'BOS Daerah',
                'waktu_pelaksana' => '2026-10-12',
                'waktu_penyelesaian' => '2026-10-12',
                'auto_hitung_pajak' => true,
                'tampilkan_pajak' => true,
                'rincian_items' => [
                    [
                        'uraian' => 'Materai',
                        'spesifikasi' => '10000',
                        'qty' => 80,
                        'satuan' => 'Buah',
                        'harga_satuan' => 10000,
                    ],
                ],
                'pihak_pertama_nama' => 'Rizky Adhitya Akbar, S.E',
                'pihak_pertama_jabatan' => 'Kepala Sekolah',
                'pihak_pertama_instansi' => 'SMP Ibnu Hajar Comprehensive',
                'pihak_kedua_nama' => 'Efendi',
                'pihak_kedua_jabatan' => 'Direktur',
                'pihak_kedua_instansi' => 'CV. Mitra Edusarana Utama',
            ]);

        $storeResp->assertOk()->assertJsonPath('success', true);

        $spk = Spk::where('buku_kas_umum_id', $bku->id)->firstOrFail();
        $this->assertSame(800000.0, $spk->sub_total);
        $this->assertSame(660661.0, $spk->dpp_nilai_lain);
        $this->assertSame(79279.0, $spk->ppn_12);
        $this->assertSame(720721.0, $spk->dpp_pph);
        $this->assertSame('10000', $spk->rincian_items[0]['spesifikasi']);

        // Update with manual tax override & hide tax rows toggle
        $updateResp = $this->actingAs($this->bendahara)
            ->putJson(route('spk.update', $spk->id), [
                'nomor_spk' => '007.SPK/IHCS-BOSDA/IX/2026-REV',
                'auto_hitung_pajak' => false,
                'tampilkan_pajak' => false,
                'dpp_nilai_lain' => 500000,
                'ppn_12' => 60000,
                'dpp_pph' => 600000,
                'total_harga' => 950000,
                'rincian_items' => [
                    [
                        'uraian' => 'Materai',
                        'spesifikasi' => '10000 Original Pos',
                        'qty' => 95,
                        'satuan' => 'Buah',
                        'harga_satuan' => 10000,
                    ],
                ],
            ]);

        $updateResp->assertOk()->assertJsonPath('success', true);
        $spk->refresh();
        $this->assertFalse($spk->auto_hitung_pajak);
        $this->assertFalse($spk->tampilkan_pajak);
        $this->assertSame(950000.0, $spk->sub_total);
        $this->assertSame(500000.0, $spk->dpp_nilai_lain);
        $this->assertSame('10000 Original Pos', $spk->rincian_items[0]['spesifikasi']);

        // Destroy
        $this->actingAs($this->bendahara)
            ->deleteJson(route('spk.destroy', $spk->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('spks', ['id' => $spk->id]);
    }

    public function test_default_pdf_renders_indonesian_dates_specifications_and_conditional_tax_rows(): void
    {
        $bku = $this->createBkuWithMateraiDetail('BKU-SPK-PDF', 'Materai 10.000', '2026-10-12', 80, 10000);

        $spk = Spk::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_spk' => '007.SPK/IHCS-BOSDA/IX/2026',
            'tanggal_spk' => '2026-10-12',
            'nama_satuan_pendidikan' => 'SMP Ibnu Hajar Comprehensive',
            'nama_paket' => 'Pengelolaan Pendidikan Sekolah Menengah',
            'uraian_paket' => 'Materai 10.000',
            'sumber_dana' => 'BOS Daerah',
            'waktu_pelaksana' => '2026-10-12',
            'waktu_penyelesaian' => '2026-10-12',
            'rincian_items' => [
                [
                    'uraian' => 'Materai',
                    'spesifikasi' => '10000',
                    'qty' => 80,
                    'satuan' => 'Buah',
                    'harga_satuan' => 10000,
                    'subtotal' => 800000,
                ],
            ],
            'sub_total' => 800000,
            'dpp_nilai_lain' => 660661,
            'ppn_12' => 79279,
            'dpp_pph' => 720721,
            'total_harga' => 800000,
            'tampilkan_pajak' => true,
            'pihak_pertama_nama' => 'Rizky Adhitya Akbar, S.E',
            'pihak_pertama_nip' => 'IHB-14012',
            'pihak_pertama_jabatan' => 'Kepala Sekolah',
            'pihak_pertama_instansi' => 'SMP Ibnu Hajar Comprehensive',
            'pihak_kedua_nama' => 'Efendi',
            'pihak_kedua_jabatan' => 'Direktur',
            'pihak_kedua_instansi' => 'CV. Mitra Edusarana Utama',
        ]);

        // Hit preview endpoint
        $previewResp = $this->actingAs($this->bendahara)
            ->get(route('spk.preview', $spk->id));
        $previewResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewResp->headers->get('Content-Type'));

        $viewBaseData = [
            'spk' => $spk,
            'bku' => $bku,
            'sekolah' => $this->sekolah,
            'rincianItems' => $spk->rincian_items,
            'subTotal' => 800000,
            'dppNilaiLain' => 660661,
            'ppn12' => 79279,
            'dppPph' => 720721,
            'totalHarga' => 800000,
            'terbilangText' => 'Delapan Ratus Ribu Rupiah',
            'tanggalSpkFormatted' => '12 Oktober 2026',
            'waktuPelaksanaFormatted' => 'Senin, 12 Oktober 2026',
            'waktuPenyelesaianFormatted' => 'Senin, 12 Oktober 2026',
            'defaultKeteranganBerlaku' => 'SPK ini mulai berlaku efektif...',
            'defaultInstruksiPenyedia' => 'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan...',
            'fontSize' => '10.5pt',
        ];

        $htmlWithTax = view('pelengkap.spk_pdf', array_merge($viewBaseData, ['tampilkanPajak' => true]))->render();

        $this->assertStringContainsString('SURAT PERINTAH KERJA ( SPK )', $htmlWithTax);
        $this->assertStringContainsString('Senin, 12 Oktober 2026', $htmlWithTax);
        $this->assertStringContainsString('Rp660.661', $htmlWithTax);
        $this->assertStringContainsString('Rp79.279', $htmlWithTax);
        $this->assertStringContainsString('Rp720.721', $htmlWithTax);
        $this->assertStringContainsString('Delapan Ratus Ribu Rupiah', $htmlWithTax);
        $this->assertStringContainsString('INSTRUKSI KEPADA PENYEDIA :', $htmlWithTax);
        $this->assertStringNotContainsString('IHB-14012', $htmlWithTax);

        $htmlWithoutTax = view('pelengkap.spk_pdf', array_merge($viewBaseData, ['tampilkanPajak' => false]))->render();
        $this->assertStringNotContainsString('DPP Nilai Lain', $htmlWithoutTax);
        $this->assertStringNotContainsString('PPN12%', $htmlWithoutTax);
        $this->assertStringContainsString('Total Harga', $htmlWithoutTax);
    }

    public function test_custom_word_template_sample_upload_and_compile_for_spk(): void
    {
        // Sample DOCX download
        $sampleResp = $this->actingAs($this->bendahara)
            ->get(route('api.spj-templates.sample', ['type' => SpjTemplate::TYPE_SPK]));
        $sampleResp->assertOk();
        $samplePath = $sampleResp->getFile()->getPathname();
        $this->tempFilesToClean[] = $samplePath;
        $this->assertGreaterThan(1000, filesize($samplePath));

        $docxPath = $this->createDocxFile([
            'Nomor SPK: ${nomor_spk} | Paket: ${nama_paket}',
            'DPP Lain: ${dpp_nilai_lain_rupiah} | PPN12%: ${ppn_12_rupiah} | DPP PPH: ${dpp_pph_rupiah}',
        ], itemColumns: ['${item_no}', '${item_nama}', '${item_spesifikasi}', '${item_qty}', '${item_subtotal_rupiah}']);

        $uploadedDocx = new UploadedFile(
            $docxPath,
            'template_spk_custom.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $storeTplResp = $this->actingAs($this->bendahara)
            ->post(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_SPK]), [
                'nama' => 'SPK Custom Sekolah',
                'deskripsi' => 'Template Word SPK',
                'file' => $uploadedDocx,
            ]);

        $storeTplResp->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.document_type', 'spk')
            ->assertJsonPath('data.has_item_table', true);

        $this->assertContains('item_spesifikasi', $storeTplResp->json('data.detected_variables.item_table_vars'));

        $templateId = (int) $storeTplResp->json('data.id');
        $bku = $this->createBkuWithMateraiDetail('BKU-SPK-WORD', 'Materai 10.000', '2026-10-12', 80, 10000);

        $spk = Spk::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $bku->id,
            'nomor_spk' => '099.SPK/WORD/X/2026',
            'tanggal_spk' => '2026-10-12',
            'nama_paket' => 'Pengelolaan Pendidikan Sekolah Menengah',
            'rincian_items' => [
                [
                    'uraian' => 'Materai',
                    'spesifikasi' => 'Pos Indonesia 10000',
                    'qty' => 80,
                    'satuan' => 'Buah',
                    'harga_satuan' => 10000,
                    'subtotal' => 800000,
                ],
            ],
            'sub_total' => 800000,
            'dpp_nilai_lain' => 660661,
            'ppn_12' => 79279,
            'dpp_pph' => 720721,
            'total_harga' => 800000,
            'tampilkan_pajak' => true,
        ]);

        $compileResp = $this->actingAs($this->bendahara)
            ->get(route('spk.custom.docx', [$spk->id, $templateId]));
        $compileResp->assertOk();

        $outDocxPath = $compileResp->getFile()->getPathname();
        $this->tempFilesToClean[] = $outDocxPath;

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($outDocxPath) === true);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertIsString($xml);
        $this->assertStringContainsString('099.SPK/WORD/X/2026', $xml);
        $this->assertStringContainsString('Pos Indonesia 10000', $xml);
        $this->assertStringContainsString('Rp 660.661', $xml);
        $this->assertStringContainsString('Rp 79.279', $xml);
        $this->assertStringContainsString('Rp 720.721', $xml);
    }

    public function test_bosda_variant_bab_iv_manifest_and_rbac_enforcement(): void
    {
        $bosdaPenganggaran = BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 75000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'nip_kepala_sekolah' => 'IHB-14012',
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
            'id_transaksi' => 'BOSDA-SPK-01',
            'tanggal_transaksi' => '2026-09-20',
            'uraian' => 'Belanja Materai BOSDA',
            'jenis_transaksi' => 'non-tunai',
            'anggaran' => 800000,
            'dibelanjakan' => 800000,
            'total_transaksi_kotor' => 800000,
            'nama_penerima_pembayaran' => 'Efendi',
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-spk.store'), [
                'bosda_buku_kas_umum_id' => $bosdaBku->id,
                'nomor_spk' => '007.SPK/IHCS-BOSDA/IX/2026',
                'tanggal_spk' => '2026-09-20',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('bosda_spks', [
            'bosda_buku_kas_umum_id' => $bosdaBku->id,
            'nomor_spk' => '007.SPK/IHCS-BOSDA/IX/2026',
        ]);

        // Verify BOSDA relationship lookup
        $bosdaSpk = BosdaSpk::where('bosda_buku_kas_umum_id', $bosdaBku->id)->firstOrFail();
        $this->assertSame(800000.0, $bosdaSpk->total_harga);

        // Reguler SPK for BAB IV Manifest & RBAC checks
        $regulerBku = $this->createBkuWithMateraiDetail('BKU-SPK-RBAC', 'Materai RBAC', '2026-02-10', 10, 10000);
        $regulerSpk = Spk::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $regulerBku->id,
            'nomor_spk' => '010.SPK/REG/II/2026',
            'tanggal_spk' => '2026-02-10',
            'sub_total' => 100000,
            'total_harga' => 100000,
        ]);

        $manifest = app(SpjPrintManifestService::class)->buildManifest('reguler', 2026, 'tahap_1');
        $babIv = collect($manifest['chapters'] ?? [])->firstWhere('key', 'bukti_transaksi');
        $this->assertNotNull($babIv);
        $spkItem = collect($babIv['items'] ?? [])->firstWhere('key', 'spk');
        $this->assertNotNull($spkItem);
        $this->assertGreaterThanOrEqual(1, (int) ($spkItem['count'] ?? 0));

        // RBAC: kepala_sekolah is read-only
        $this->actingAs($this->kepsek)
            ->get(route('spk.index'))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->get(route('spk.preview', $regulerSpk->id))
            ->assertOk();

        $this->actingAs($this->kepsek)
            ->postJson(route('spk.store'), [
                'buku_kas_umum_id' => $regulerBku->id,
                'nomor_spk' => 'FORBIDDEN',
            ])
            ->assertForbidden();

        $this->actingAs($this->kepsek)
            ->deleteJson(route('spk.destroy', $regulerSpk->id))
            ->assertForbidden();
    }
}
