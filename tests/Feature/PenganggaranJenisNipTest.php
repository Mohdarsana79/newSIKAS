<?php

namespace Tests\Feature;

use App\Exports\BkpBankExport;
use App\Exports\BkpPajakExport;
use App\Exports\BkpPembantuTunaiExport;
use App\Exports\BkpUmumExport;
use App\Models\BukuKasUmum;
use App\Models\KodeKegiatan;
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
use Tests\TestCase;

class PenganggaranJenisNipTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        $bendahara = User::factory()->create(['role' => 'bendahara']);
        $sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Swasta Jenis NIP',
            'npsn' => '70009755',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Paddumpu',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Pendidikan No. 7',
        ]);

        return compact('bendahara', 'sekolah');
    }

    public function test_store_and_update_penganggaran_persists_separate_jenis_nip_options(): void
    {
        $ctx = $this->seedBase();
        $this->actingAs($ctx['bendahara']);

        // Store dengan KS = NIY dan Bendahara = NUPTK
        $this->post(route('penganggaran.store'), [
            'pagu_anggaran' => '100.000.000',
            'tahun_anggaran' => 2025,
            'komite' => 'H. Komite',
            'kepala_sekolah' => 'Kepala Yayasan',
            'nip_kepala_sekolah' => '19800101001',
            'jenis_nip_kepala_sekolah' => 'NIY',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Bendahara Sekolah',
            'nip_bendahara' => '1234567890123456',
            'jenis_nip_bendahara' => 'NUPTK',
            'sk_bendahara' => 'SK-BEND-01',
            'tanggal_sk_bendahara' => '2025-01-02',
        ])->assertRedirect();

        $penganggaran = Penganggaran::query()->where('tahun_anggaran', 2025)->firstOrFail();
        $this->assertSame('NIY', $penganggaran->jenis_nip_kepala_sekolah);
        $this->assertSame('NUPTK', $penganggaran->jenis_nip_bendahara);
        $this->assertSame('NIY. 19800101001', $penganggaran->formatNipKepalaSekolah());
        $this->assertSame('NUPTK. 1234567890123456', $penganggaran->formatNipBendahara());

        // Update ubah KS = NUPTK dan Bendahara = NIP
        $this->put(route('penganggaran.update', $penganggaran->id), [
            'pagu_anggaran' => '100.000.000',
            'tahun_anggaran' => 2025,
            'komite' => 'H. Komite',
            'kepala_sekolah' => 'Kepala Yayasan',
            'nip_kepala_sekolah' => '9988776655443322',
            'jenis_nip_kepala_sekolah' => 'NUPTK',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Bendahara Sekolah',
            'nip_bendahara' => '198501012010012002',
            'jenis_nip_bendahara' => 'NIP',
            'sk_bendahara' => 'SK-BEND-01',
            'tanggal_sk_bendahara' => '2025-01-02',
        ])->assertRedirect();

        $penganggaran->refresh();
        $this->assertSame('NUPTK', $penganggaran->jenis_nip_kepala_sekolah);
        $this->assertSame('NIP', $penganggaran->jenis_nip_bendahara);

        // Tolak nilai ilegal
        $this->put(route('penganggaran.update', $penganggaran->id), [
            'pagu_anggaran' => '100.000.000',
            'tahun_anggaran' => 2025,
            'komite' => 'H. Komite',
            'kepala_sekolah' => 'Kepala Yayasan',
            'nip_kepala_sekolah' => '9988776655443322',
            'jenis_nip_kepala_sekolah' => 'INVALID',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Bendahara Sekolah',
            'nip_bendahara' => '198501012010012002',
            'jenis_nip_bendahara' => 'NIP',
            'sk_bendahara' => 'SK-BEND-01',
            'tanggal_sk_bendahara' => '2025-01-02',
        ])->assertSessionHasErrors('jenis_nip_kepala_sekolah');
    }

    public function test_pdf_and_excel_blade_views_render_selected_niy_and_nuptk_labels(): void
    {
        $ctx = $this->seedBase();
        $penganggaran = Penganggaran::create([
            'sekolah_id' => $ctx['sekolah']->id,
            'pagu_anggaran' => 80000000,
            'tahun_anggaran' => 2025,
            'kepala_sekolah' => 'Kepala NIY',
            'nip_kepala_sekolah' => '1122334455',
            'jenis_nip_kepala_sekolah' => 'NIY',
            'sk_kepala_sekolah' => 'SK-KS',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Bendahara NUPTK',
            'nip_bendahara' => '9988776655443322',
            'jenis_nip_bendahara' => 'NUPTK',
            'sk_bendahara' => 'SK-BEND',
            'tanggal_sk_bendahara' => '2025-01-02',
            'komite' => 'Komite',
        ]);

        // 1. RKAS PDF/Excel view ($anggaran array)
        $rkasHtml = view('laporan.rka_rincian_exel', [
            'anggaran' => $penganggaran->toArray(),
            'sekolah' => $ctx['sekolah']->toArray(),
            'rincianData' => [],
            'totalAnggaran' => 0,
            'totalTahap1' => 0,
            'totalTahap2' => 0,
            'sumberDana' => 'BOSP Reguler',
        ])->render();
        $this->assertStringContainsString('NIY. 1122334455', $rkasHtml);
        $this->assertStringContainsString('NUPTK. 9988776655443322', $rkasHtml);
        $this->assertStringNotContainsString('NIP. 1122334455', $rkasHtml);
        $this->assertStringNotContainsString('NIP. 9988776655443322', $rkasHtml);

        // 2. BKP Bank / Pembantu Tunai / Umum / Pajak Excel Exports
        $reportSample = [[
            'tahun' => 2025,
            'bulan' => 'januari',
            'bulanAngkaStr' => '01',
            'items' => [],
            'data' => [
                'saldo_awal' => 0,
                'saldoAwalTunai' => 0,
                'total_penerimaan' => 0,
                'totalPenerimaan' => 0,
                'total_pengeluaran' => 0,
                'totalPengeluaran' => 0,
                'saldo_akhir' => 0,
                'saldo_bku' => 0,
                'saldo_bank' => 0,
                'saldo_tunai' => 0,
                'dana_sekolah' => 0,
                'dana_bosp' => 0,
                'currentSaldo' => 0,
                'total_pajak' => ['ppn' => 0, 'pph21' => 0, 'pph22' => 0, 'pph23' => 0, 'pb1' => 0],
            ],
            'sekolah' => [
                'nama_sekolah' => $ctx['sekolah']->nama_sekolah,
                'npsn' => $ctx['sekolah']->npsn,
                'kelurahan_desa' => $ctx['sekolah']->kelurahan_desa,
                'kecamatan' => $ctx['sekolah']->kecamatan,
                'kabupaten' => $ctx['sekolah']->kabupaten_kota,
                'provinsi' => $ctx['sekolah']->provinsi,
            ],
            'kepala_sekolah' => [
                'nama' => $penganggaran->kepala_sekolah,
                'nip' => $penganggaran->nip_kepala_sekolah,
                'jenis_nip' => $penganggaran->resolveJenisNipKepalaSekolah(),
            ],
            'bendahara' => [
                'nama' => $penganggaran->bendahara,
                'nip' => $penganggaran->nip_bendahara,
                'jenis_nip' => $penganggaran->resolveJenisNipBendahara(),
            ],
            'tanggalCetakDOB' => '31 Januari 2025',
            'tanggalCetakFormatted' => 'Jumat, 31 Januari 2025',
            'formatTanggalAkhirBulanLengkap' => '31 Januari 2025',
            'formatAkhirBulanLengkapHari' => '31 Januari 2025',
        ]];

        foreach ([
            new BkpBankExport($reportSample, 'BOSP Reguler'),
            new BkpPembantuTunaiExport($reportSample, 'BOSP Reguler'),
            new BkpUmumExport($reportSample, 'BOSP Reguler'),
            new BkpPajakExport($reportSample, 'BOSP Reguler'),
        ] as $export) {
            $html = $export->view()->render();
            $this->assertStringContainsString('NIY. 1122334455', $html);
            $this->assertStringContainsString('NUPTK. 9988776655443322', $html);
            $this->assertStringNotContainsString('NIP. 1122334455', $html);
            $this->assertStringNotContainsString('NIP. 9988776655443322', $html);
        }

        // 3. Cetak SPJ Manifest Cover LPJ penanggung_jawab
        $manifest = app(SpjPrintManifestService::class)->buildManifest(
            variant: 'reguler',
            tahun: 2025,
            periodeType: 'tahap_1',
        );
        $this->assertSame('NIY', $manifest['penanggung_jawab']['jenis_nip_kepala_sekolah']);
        $this->assertSame('NUPTK', $manifest['penanggung_jawab']['jenis_nip_bendahara']);
    }

    public function test_custom_word_starter_docx_uses_dynamic_niy_and_nuptk_labels(): void
    {
        Storage::fake('local');
        $ctx = $this->seedBase();
        $this->actingAs($ctx['bendahara']);

        $penganggaran = Penganggaran::create([
            'sekolah_id' => $ctx['sekolah']->id,
            'pagu_anggaran' => 50000000,
            'tahun_anggaran' => 2025,
            'kepala_sekolah' => 'Kepala NIY',
            'nip_kepala_sekolah' => '1122334455',
            'jenis_nip_kepala_sekolah' => 'NIY',
            'sk_kepala_sekolah' => 'SK-KS',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Bendahara NUPTK',
            'nip_bendahara' => '9988776655443322',
            'jenis_nip_bendahara' => 'NUPTK',
            'sk_bendahara' => 'SK-BEND',
            'tanggal_sk_bendahara' => '2025-01-02',
            'komite' => 'Komite',
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2025-01-20',
            'jumlah_dana' => 25000000,
        ]);

        $kegiatan = KodeKegiatan::create([
            'tahun' => 2025,
            'sumber_dana' => 'reguler',
            'kode' => '05.05.01',
            'program' => 'Program',
            'sub_program' => 'Sub',
            'uraian' => 'Uraian',
        ]);
        $rekening = RekeningBelanja::create([
            'tahun' => 2025,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'ATK',
            'kategori' => 'Operasi',
        ]);
        BukuKasUmum::create([
            'penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'id_transaksi' => 'BNU-001',
            'tanggal_transaksi' => '2025-01-25',
            'jenis_transaksi' => 'non-tunai',
            'uraian' => 'Belanja ATK',
            'anggaran' => 1000000,
            'dibelanjakan' => 500000,
            'total_transaksi_kotor' => 500000,
            'is_bunga_record' => false,
        ]);

        // Gunakan starter .docx resmi BKP Bank (sudah memakai ${label_nip_kepala_sekolah}. ${nip_kepala_sekolah})
        $service = app(SpjTemplateService::class);
        $starterPath = $service->generateSampleDocx(SpjTemplate::TYPE_BKP_BANK);
        $upload = new UploadedFile(
            $starterPath,
            'starter_bank.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $storeRes = $this->post(route('api.spj-templates.store', ['type' => SpjTemplate::TYPE_BKP_BANK]), [
            'nama' => 'Starter Bank Dinamis',
            'file' => $upload,
        ])->assertCreated();

        $templateId = (int) $storeRes->json('data.id');
        $docxRes = $this->get(route('rekapitulasi.custom.docx', [
            'type' => SpjTemplate::TYPE_BKP_BANK,
            'template' => $templateId,
            'tahun' => 2025,
            'bulan' => 'januari',
        ]))->assertOk();

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($docxRes->baseResponse->getFile()->getPathname()) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertStringContainsString('NIY. 1122334455', $xml);
        $this->assertStringContainsString('NUPTK. 9988776655443322', $xml);
        $this->assertStringNotContainsString('NIP. 1122334455', $xml);
        $this->assertStringNotContainsString('NIP. 9988776655443322', $xml);

        if (is_file($starterPath)) {
            @unlink($starterPath);
        }
    }
}
