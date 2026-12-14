<?php

namespace Tests\Feature;

use App\Models\Bast;
use App\Models\BosdaBast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\KinerjaBast;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\SpjTemplateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class BastPdfDateModeTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KodeKegiatan $kegiatan;

    protected RekeningBelanja $rekening;

    protected BukuKasUmum $bku;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Tanggal BAST',
            'npsn' => '40209933',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 33',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bast_date',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 15000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Ibu Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/2026',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite',
            'status_persetujuan' => 'disetujui',
        ]);

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '05.02.01',
            'program' => 'Pengembangan Sarpras',
            'sub_program' => 'Perpustakaan',
            'uraian' => 'Pengadaan Buku',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0012',
            'rincian_objek' => 'Belanja Bahan Lainnya',
            'kategori' => 'Barang dan Jasa',
        ]);

        $this->bku = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-001',
            'nama_toko' => 'CV Sumber Ilmu',
            'alamat_toko' => 'Jl. Ilmu No. 1',
            'uraian' => 'Belanja Buku',
            'anggaran' => 1000000,
            'dibelanjakan' => 500000,
            'total_transaksi_kotor' => 500000,
        ]);
    }

    public function test_store_update_and_search_persist_kosongkan_tanggal_and_ttd_flags(): void
    {
        $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.bku-available'))
            ->assertOk()
            ->assertJsonPath('data.0.pihak_kedua_nip', '197001012000011001');

        $this->actingAs($this->bendahara)
            ->postJson(route('bast.store'), [
                'buku_kas_umum_id' => $this->bku->id,
                'nomor_bast' => 'BAST/001/2026',
                'tanggal_bast' => '2026-12-10',
                'kosongkan_tanggal_pdf' => true,
                'kosongkan_ttd_pdf' => true,
                'pihak_kedua_nip' => '197001012000011999',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.kosongkan_tanggal_pdf', true)
            ->assertJsonPath('data.kosongkan_ttd_pdf', true)
            ->assertJsonPath('data.pihak_kedua_nip', '197001012000011999');

        $bast = Bast::firstOrFail();
        $this->assertTrue($bast->kosongkan_tanggal_pdf);
        $this->assertTrue($bast->kosongkan_ttd_pdf);
        $this->assertSame('197001012000011999', $bast->pihak_kedua_nip);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.search'))
            ->assertOk()
            ->assertJsonPath('data.0.kosongkan_tanggal_pdf', true)
            ->assertJsonPath('data.0.kosongkan_ttd_pdf', true)
            ->assertJsonPath('data.0.pihak_kedua_nip', '197001012000011999');

        $this->actingAs($this->bendahara)
            ->putJson(route('bast.update', $bast->id), [
                'kosongkan_tanggal_pdf' => false,
                'kosongkan_ttd_pdf' => false,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bast->refresh();
        $this->assertFalse($bast->kosongkan_tanggal_pdf);
        $this->assertFalse($bast->kosongkan_ttd_pdf);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.search'))
            ->assertOk()
            ->assertJsonPath('data.0.kosongkan_tanggal_pdf', false)
            ->assertJsonPath('data.0.kosongkan_ttd_pdf', false);
    }

    public function test_preview_and_pdf_render_real_dompdf_and_handle_auto_vs_handwritten_modes_and_overrides(): void
    {
        $bast = Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_bast' => 'BAST/002/2026',
            'tanggal_bast' => '2026-12-10',
            'kosongkan_tanggal_pdf' => false,
            'pihak_pertama_nama' => 'CV Sumber Ilmu',
            'pihak_kedua_nama' => 'Drs. Kepala Sekolah',
        ]);

        // 1. Real DomPDF preview & stream sanity check
        $this->actingAs($this->bendahara)
            ->get(route('bast.preview', $bast->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->bendahara)
            ->get(route('bast.pdf', $bast->id))
            ->assertOk();

        // 2. Capture view data + rendered Blade HTML across auto, query override, and saved blank mode
        $capturedViews = [];
        Pdf::shouldReceive('loadView')
            ->times(4)
            ->andReturnUsing(function (string $viewName, array $viewData) use (&$capturedViews) {
                $capturedViews[] = [
                    'view' => $viewName,
                    'data' => $viewData,
                    'html' => view($viewName, $viewData)->render(),
                ];
                $fakePdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
                $fakePdf->shouldReceive('setPaper')->andReturnSelf();
                $fakePdf->shouldReceive('output')->andReturn('%PDF-1.4 fake');
                $fakePdf->shouldReceive('stream')->andReturn(response('%PDF-1.4 fake', 200, [
                    'Content-Type' => 'application/pdf',
                ]));

                return $fakePdf;
            });

        // Case A: Saved false -> auto terbilang date AND auto signature (Pihak Pertama = nama saja, Pihak Kedua = nama + NIP)
        $this->actingAs($this->bendahara)->get(route('bast.preview', $bast->id))->assertOk();
        $this->assertSame('pelengkap.bast_pdf', $capturedViews[0]['view']);
        $this->assertFalse($capturedViews[0]['data']['kosongkanTanggal']);
        $this->assertFalse($capturedViews[0]['data']['kosongkanTtd']);
        $this->assertStringContainsString(
            'Pada hari ini, <strong>Kamis</strong> tanggal <strong>Sepuluh</strong> bulan <strong>Desember</strong> tahun <strong>Dua Ribu Dua Puluh Enam</strong>, yang bertanda tangan di bawah ini:',
            $capturedViews[0]['html']
        );
        $this->assertStringContainsString('CV Sumber Ilmu', $capturedViews[0]['html']);
        $this->assertStringContainsString('Drs. Kepala Sekolah', $capturedViews[0]['html']);
        $this->assertStringContainsString('NIP. 197001012000011001', $capturedViews[0]['html']);

        // Case B: Override ?kosongkanTanggal=1&kosongkanTtd=1 on PDF route -> blank underlines on both date and TTD
        $this->actingAs($this->bendahara)->get(route('bast.pdf', ['id' => $bast->id, 'kosongkanTanggal' => '1', 'kosongkanTtd' => '1']))->assertOk();
        $this->assertTrue($capturedViews[1]['data']['kosongkanTanggal']);
        $this->assertTrue($capturedViews[1]['data']['kosongkanTtd']);
        $this->assertStringContainsString(
            'Pada hari ini, ________________ tanggal ________________ bulan ________________ tahun ________________, yang bertanda tangan di bawah ini:',
            $capturedViews[1]['html']
        );
        $this->assertStringContainsString('_________________________', $capturedViews[1]['html']);
        $this->assertStringNotContainsString('NIP. 197001012000011001', $capturedViews[1]['html']);

        // Case C: Saved true & null tanggal_bast -> blank underlines on Preview for both date and TTD, then ?kosongkanTanggal=0&kosongkanTtd=0 restores BKU date + custom NIP
        $bast->update([
            'tanggal_bast' => null,
            'kosongkan_tanggal_pdf' => true,
            'kosongkan_ttd_pdf' => true,
            'pihak_kedua_nip' => '198501012010011005',
        ]);

        $this->actingAs($this->bendahara)->get(route('bast.preview', $bast->id))->assertOk();
        $this->assertTrue($capturedViews[2]['data']['kosongkanTanggal']);
        $this->assertTrue($capturedViews[2]['data']['kosongkanTtd']);
        $this->assertStringContainsString(
            'Pada hari ini, ________________ tanggal ________________ bulan ________________ tahun ________________, yang bertanda tangan di bawah ini:',
            $capturedViews[2]['html']
        );
        $this->assertStringNotContainsString('NIP. 198501012010011005', $capturedViews[2]['html']);

        $this->actingAs($this->bendahara)->get(route('bast.pdf', ['id' => $bast->id, 'kosongkanTanggal' => '0', 'kosongkanTtd' => '0']))->assertOk();
        $this->assertFalse($capturedViews[3]['data']['kosongkanTanggal']);
        $this->assertFalse($capturedViews[3]['data']['kosongkanTtd']);
        $this->assertStringContainsString(
            'Pada hari ini, <strong>Minggu</strong> tanggal <strong>Lima Belas</strong> bulan <strong>Maret</strong> tahun <strong>Dua Ribu Dua Puluh Enam</strong>, yang bertanda tangan di bawah ini:',
            $capturedViews[3]['html']
        );
        $this->assertStringContainsString('NIP. 198501012010011005', $capturedViews[3]['html']);
    }

    public function test_spj_template_service_and_other_variants_respect_kosongkan_tanggal_pdf(): void
    {
        $bast = Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_bast' => 'BAST/003/2026',
            'tanggal_bast' => '2026-12-10',
            'kosongkan_tanggal_pdf' => false,
        ]);

        /** @var SpjTemplateService $service */
        $service = app(SpjTemplateService::class);

        $autoVars = $service->buildDocumentVariables(SpjTemplate::TYPE_BAST, $bast->fresh(['sekolah', 'penganggaran.sekolah', 'bukuKasUmum.uraianDetails']), 'reguler');
        $this->assertSame('Kamis', $autoVars['text']['hari_bast']);
        $this->assertSame('Desember', $autoVars['text']['bulan_bast']);
        $this->assertStringContainsString('Kamis tanggal sepuluh bulan Desember tahun dua ribu dua puluh enam', $autoVars['text']['tanggal_bast_lengkap']);

        $bast->update(['kosongkan_tanggal_pdf' => true]);
        $blankVars = $service->buildDocumentVariables(SpjTemplate::TYPE_BAST, $bast->fresh(['sekolah', 'penganggaran.sekolah', 'bukuKasUmum.uraianDetails']), 'reguler');
        $this->assertSame('________________', $blankVars['text']['hari_bast']);
        $this->assertSame('________________', $blankVars['text']['bulan_bast']);
        $this->assertSame('________________ tanggal ________________ bulan ________________ tahun ________________', $blankVars['text']['tanggal_bast_lengkap']);

        // Multi-variant: kinerja & bosda
        $kinerjaPenganggaran = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 5000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Kepala Kinerja',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-02',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Kinerja',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-02',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Komite',
            'status_persetujuan' => 'disetujui',
        ]);

        $kinerjaBku = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinerjaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-01',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KNR-001',
            'uraian' => 'Belanja Kinerja',
            'anggaran' => 1000000,
            'dibelanjakan' => 200000,
            'total_transaksi_kotor' => 200000,
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('kinerja-bast.store'), [
                'kinerja_buku_kas_umum_id' => $kinerjaBku->id,
                'nomor_bast' => 'BAST-KNR-01',
                'tanggal_bast' => '2026-04-01',
                'kosongkan_tanggal_pdf' => true,
                'kosongkan_ttd_pdf' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.kosongkan_tanggal_pdf', true)
            ->assertJsonPath('data.kosongkan_ttd_pdf', true);

        $kinerjaBast = KinerjaBast::firstOrFail();
        $this->assertTrue((bool) $kinerjaBast->kosongkan_tanggal_pdf);
        $this->assertTrue((bool) $kinerjaBast->kosongkan_ttd_pdf);

        $bosdaPenganggaran = BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 5000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Kepala Bosda',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-03',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Bosda',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-03',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Komite',
            'status_persetujuan' => 'disetujui',
        ]);

        $bosdaBku = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPenganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-05-05',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BSD-001',
            'uraian' => 'Belanja Bosda',
            'anggaran' => 1000000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-bast.store'), [
                'bosda_buku_kas_umum_id' => $bosdaBku->id,
                'nomor_bast' => 'BAST-BSD-01',
                'tanggal_bast' => '2026-05-05',
                'kosongkan_tanggal_pdf' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.kosongkan_tanggal_pdf', false);

        $this->assertFalse((bool) BosdaBast::firstOrFail()->kosongkan_tanggal_pdf);
    }
}
