<?php

namespace Tests\Feature;

use App\Config\VariantConfig;
use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
use App\Models\LaporanPenutupanKasSetting;
use App\Models\PenarikanTunai;
use App\Models\PenerimaanDana;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\SpjTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class LaporanPenutupanKasTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected User $kepalaSekolah;

    protected SekolahProfile $sekolah;

    protected KodeKegiatan $kegiatan;

    protected RekeningBelanja $rekening;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bendahara = User::factory()->create(['role' => 'bendahara']);
        $this->kepalaSekolah = User::factory()->create(['role' => 'kepala_sekolah']);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Ibnu Hajar Comprehensive',
            'npsn' => '40209922',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Damai',
            'kecamatan' => 'Balikpapan Selatan',
            'kabupaten_kota' => 'Balikpapan',
            'provinsi' => 'Kalimantan Timur',
            'alamat' => 'Jl. Pendidikan No. 22',
        ]);

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Pelaksanaan Kegiatan',
            'uraian' => 'Kegiatan Uji LPKB',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja ATK',
            'kategori' => 'Operasi',
        ]);
    }

    private function createPenganggaranForVariant(string $variant, int $tahun = 2026): object
    {
        $penganggaranClass = VariantConfig::getModelClass('penganggaran', $variant);

        return $penganggaranClass::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'nip_kepala_sekolah' => '198001012010011001',
            'sk_kepala_sekolah' => 'SK-KS-2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Figa Galu Mujianto, S.Hum',
            'nip_bendahara' => '198501012012012002',
            'sk_bendahara' => 'SK-BD-2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite',
        ]);
    }

    public function test_lpkb_calculation_balances_section_a_and_b_with_paid_and_unpaid_taxes(): void
    {
        $penganggaran = $this->createPenganggaranForVariant(VariantConfig::REGULER);

        // Januari: Terima dana 10.000.000, tarik tunai 3.000.000
        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-10',
            'jumlah_dana' => 10000000,
        ]);

        PenarikanTunai::create([
            'penganggaran_id' => $penganggaran->id,
            'tanggal_penarikan' => '2026-01-15',
            'jumlah_penarikan' => 3000000,
        ]);

        // Belanja tunai 2.000.000 dengan PPN 200.000 BELUM disetor (ntpn null)
        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-01-20',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU01',
            'uraian' => 'Belanja ATK Tunai',
            'uraian_opsional' => 'Belanja ATK Tunai',
            'total_transaksi_kotor' => 2000000,
            'pajak' => 'PPN',
            'persen_pajak' => 10,
            'total_pajak' => 200000,
            'ntpn' => null,
        ]);

        // Belanja non-tunai 1.500.000 dengan PPh 23 100.000 BELUM disetor (ntpn null)
        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'kode_rekening_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-01-22',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BNU01',
            'uraian' => 'Belanja Jasa Non Tunai',
            'uraian_opsional' => 'Belanja Jasa Non Tunai',
            'total_transaksi_kotor' => 1500000,
            'pajak' => 'PPh 23',
            'persen_pajak' => 2,
            'total_pajak' => 100000,
            'ntpn' => null,
        ]);

        $res = $this->actingAs($this->bendahara)
            ->getJson(route('api.lpkb.data', ['tahun' => 2026, 'bulan' => 'Januari']))
            ->assertOk()
            ->assertJsonPath('success', true);

        $data = $res->json('data');

        // A.1 + A.2 - A.3 === A.4
        $expectedSaldoAkhir = $data['saldo_awal'] + $data['jumlah_penerimaan'] - $data['jumlah_pengeluaran'];
        $this->assertEquals($expectedSaldoAkhir, $data['saldo_akhir']);

        // B.3 = 200.000 + 100.000 = 300.000
        $this->assertEquals(300000.0, (float) $data['pajak_belum_disetor']);
        // B.1 = 3.000.000 - 2.000.000 = 1.000.000 (kas tunai murni, pajak tunai 200.000 dipindah ke B.3)
        $this->assertEquals(1000000.0, (float) $data['saldo_kas_tunai']);
        // B.2 = 10.000.000 - 3.000.000 - 1.500.000 = 5.500.000 (bank murni, pajak non-tunai 100.000 dipindah ke B.3)
        $this->assertEquals(5500000.0, (float) $data['saldo_bank']);
        // B.4 = B.1 + B.2 + B.3 === A.4 (6.800.000)
        $this->assertEquals(6800000.0, (float) $data['saldo_total']);
        $this->assertEquals((float) $data['saldo_akhir'], (float) $data['saldo_total']);

        // Setelah kedua pajak disetorkan di Januari, B.3 menjadi 0 dan A.4 === B.4 === 6.500.000
        BukuKasUmum::query()->update([
            'tanggal_lapor' => '2026-01-28',
            'kode_masa_pajak' => '012026',
            'ntpn' => '1234567890ABCDEF',
        ]);

        $resPaid = $this->actingAs($this->bendahara)
            ->getJson(route('api.lpkb.data', ['tahun' => 2026, 'bulan' => 'Januari']))
            ->assertOk();

        $paid = $resPaid->json('data');
        $this->assertEquals(0.0, (float) $paid['pajak_belum_disetor']);
        $this->assertEquals(1000000.0, (float) $paid['saldo_kas_tunai']);
        $this->assertEquals(5500000.0, (float) $paid['saldo_bank']);
        $this->assertEquals(6500000.0, (float) $paid['saldo_total']);
        $this->assertEquals((float) $paid['saldo_akhir'], (float) $paid['saldo_total']);
    }

    public function test_nomor_surat_persists_per_variant_and_blocks_kepala_sekolah(): void
    {
        $penganggaran = $this->createPenganggaranForVariant(VariantConfig::REGULER);
        $this->actingAs($this->bendahara);

        // Default nomor surat otomatis untuk September 2026 -> 421.2/009/LPKB/IX/2026
        $this->getJson(route('api.lpkb.data', ['tahun' => 2026, 'bulan' => 'September']))
            ->assertOk()
            ->assertJsonPath('data.nomor_surat', '421.2/009/LPKB/IX/2026')
            ->assertJsonPath('data.nomor_surat_is_custom', false);

        // Simpan nomor surat kustom
        $this->postJson(route('api.lpkb.save-nomor'), [
            'tahun' => 2026,
            'bulan' => 'September',
            'nomor_surat' => '421.2/009/LPKB.SMP-IHCS/IX/2026',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('nomor_surat', '421.2/009/LPKB.SMP-IHCS/IX/2026')
            ->assertJsonPath('is_custom', true);

        $this->assertDatabaseHas('laporan_penutupan_kas_settings', [
            'variant' => 'reguler',
            'penganggaran_id' => $penganggaran->id,
            'bulan' => 'september',
            'nomor_surat' => '421.2/009/LPKB.SMP-IHCS/IX/2026',
        ]);

        // GET ulang mengembalikan nomor surat tersimpan
        $this->getJson(route('api.lpkb.data', ['tahun' => 2026, 'bulan' => 'September']))
            ->assertOk()
            ->assertJsonPath('data.nomor_surat', '421.2/009/LPKB.SMP-IHCS/IX/2026')
            ->assertJsonPath('data.nomor_surat_is_custom', true);

        // Kosongkan nomor surat -> reset ke default
        $this->postJson(route('api.lpkb.save-nomor'), [
            'tahun' => 2026,
            'bulan' => 'September',
            'nomor_surat' => '',
        ])->assertOk()
            ->assertJsonPath('nomor_surat', '421.2/009/LPKB/IX/2026')
            ->assertJsonPath('is_custom', false);

        $this->assertSame(0, LaporanPenutupanKasSetting::count());

        // Kepala Sekolah (read-only) ditolak 403
        $this->actingAs($this->kepalaSekolah)
            ->postJson(route('api.lpkb.save-nomor'), [
                'tahun' => 2026,
                'bulan' => 'September',
                'nomor_surat' => '999/BLOCKED',
            ])->assertForbidden();
    }

    public function test_lpkb_works_across_all_5_variants_and_generates_single_and_multimonth_pdf(): void
    {
        $expectedDana = [
            VariantConfig::REGULER => 'Dana BOSP Reguler',
            VariantConfig::KINERJA => 'Dana BOSP Kinerja',
            VariantConfig::SILPA => 'Dana SiLPA BOSP Reguler',
            VariantConfig::KINERJA_SILPA => 'Dana SiLPA BOSP Kinerja',
            VariantConfig::BOSDA => 'Dana BOS Daerah',
        ];

        $this->actingAs($this->bendahara);

        foreach (VariantConfig::VARIANTS as $variant) {
            $this->createPenganggaranForVariant($variant);

            // Uji data bulan September (Tahap Dua) di setiap varian
            $dataRoute = VariantConfig::routeName($variant, 'api.lpkb.data');
            $this->getJson(route($dataRoute, ['tahun' => 2026, 'bulan' => 'September']))
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.variant', $variant)
                ->assertJsonPath('data.nama_dana_bendahara', $expectedDana[$variant])
                ->assertJsonPath('data.tahap_teks', 'Tahap Dua');

            // Uji PDF single bulan & multi-bulan Tahap 1
            $pdfRoute = VariantConfig::routeName($variant, 'lpkb.cetak');
            $this->get(route($pdfRoute, ['tahun' => 2026, 'bulan' => 'September']))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf');
        }

        // Uji cetak multi-bulan (Tahap 1) pada reguler
        $this->get(route('lpkb.cetak', ['tahun' => 2026, 'bulan' => 'Tahap 1']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_lpkb_supports_custom_word_template_starter_upload_and_docx_compilation(): void
    {
        Storage::fake('local');
        $penganggaran = $this->createPenganggaranForVariant(VariantConfig::BOSDA);

        // Simpan nomor surat khusus untuk varian bosda
        LaporanPenutupanKasSetting::create([
            'variant' => VariantConfig::BOSDA,
            'penganggaran_id' => $penganggaran->id,
            'bulan' => 'september',
            'nomor_surat' => '421.2/009/LPKB.SMP-IHCS/IX/2026',
        ]);

        // Pastikan TYPE_LPKB terdaftar pada SpjTemplate & katalog variabel tersedia
        $this->assertContains(SpjTemplate::TYPE_LPKB, SpjTemplate::REKAPITULASI_TYPES);
        $service = app(SpjTemplateService::class);
        $catalog = $service->variableCatalog(SpjTemplate::TYPE_LPKB);
        $keys = $service->recognizedVariableKeys(SpjTemplate::TYPE_LPKB);
        $this->assertNotEmpty($catalog);
        $this->assertContains('nomor_surat', $keys);
        $this->assertContains('teks_pembuka', $keys);
        $this->assertContains('saldo_awal', $keys);
        $this->assertContains('pajak_belum_disetor', $keys);
        $this->assertContains('saldo_total', $keys);

        // Generate Starter .docx untuk LPKB
        $starterPath = $service->generateSampleDocx(SpjTemplate::TYPE_LPKB);
        $this->assertFileExists($starterPath);

        try {
            // Upload Starter .docx sebagai template kustom LPKB
            $uploaded = new UploadedFile(
                $starterPath,
                'template_lpkb_custom.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true,
            );

            $this->actingAs($this->bendahara)
                ->postJson(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_LPKB]), [
                    'nama' => 'Template LPKB Dinas Balikpapan',
                    'deskripsi' => 'Format resmi penutupan kas bulanan',
                    'file' => $uploaded,
                ])
                ->assertStatus(201)
                ->assertJsonPath('success', true);

            $template = SpjTemplate::forType(SpjTemplate::TYPE_LPKB)->firstOrFail();

            // Kompilasi DOCX via route varian BOSDA
            $docxResponse = $this->actingAs($this->bendahara)
                ->get(route('bosda-rekapitulasi.custom.docx', [
                    'type' => SpjTemplate::TYPE_LPKB,
                    'template' => $template->id,
                    'tahun' => 2026,
                    'bulan' => 'September',
                ]))
                ->assertOk();

            $compiledPath = $docxResponse->getFile()->getPathname();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($compiledPath) === true);
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();

            $this->assertStringContainsString('421.2/009/LPKB.SMP-IHCS/IX/2026', $xml);
            $this->assertStringContainsString('Dana BOS Daerah', $xml);
            $this->assertStringContainsString('SMP Ibnu Hajar Comprehensive', $xml);
            $this->assertStringContainsString('Rizky Adhitya Akbar, S.E', $xml);
            $this->assertStringContainsString('Figa Galu Mujianto, S.Hum', $xml);
            $this->assertDoesNotMatchRegularExpression('/\$\{[a-z0-9_]+\}/', $xml);
        } finally {
            if (is_file($starterPath)) {
                @unlink($starterPath);
            }
        }
    }
}
