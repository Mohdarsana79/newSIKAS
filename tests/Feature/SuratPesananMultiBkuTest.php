<?php

namespace Tests\Feature;

use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BosdaSuratPesanan;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaSuratPesanan;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\SuratPesanan;
use App\Models\User;
use App\Services\SpjTemplateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class SuratPesananMultiBkuTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected Penganggaran $penganggaranLain;

    protected KodeKegiatan $kegiatan;

    protected RekeningBelanja $rekening;

    protected BukuKasUmum $bku1;

    protected BukuKasUmum $bku2;

    protected BukuKasUmum $bku3;

    protected BukuKasUmum $bku4;

    protected BukuKasUmum $bkuYearLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Multi BKU SP',
            'npsn' => '40209977',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 77',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_sp_multi',
            'role' => 'bendahara',
        ]);

        $this->penganggaran = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 25000000,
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

        $this->penganggaranLain = Penganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 15000000,
            'tahun_anggaran' => 2025,
            'kepala_sekolah' => 'Drs. Kepala Sekolah',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/2025',
            'tanggal_sk_kepala_sekolah' => '2025-01-02',
            'bendahara' => 'Ibu Bendahara',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/2025',
            'tanggal_sk_bendahara' => '2025-01-02',
            'komite' => 'Ketua Komite',
            'status_persetujuan' => 'disetujui',
        ]);

        $this->kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '05.02.01',
            'program' => 'Pengembangan Sarpras',
            'sub_program' => 'Perpustakaan',
            'uraian' => 'Pengadaan ATK & Buku',
        ]);

        $this->rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0012',
            'rincian_objek' => 'Belanja Bahan Lainnya',
            'kategori' => 'Barang dan Jasa',
        ]);

        $this->bku1 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-SP-001',
            'nama_toko' => 'CV Sumber Ilmu',
            'alamat_toko' => 'Jl. Ilmu No. 1',
            'uraian' => 'Belanja Kertas HVS',
            'anggaran' => 1000000,
            'dibelanjakan' => 200000,
            'total_transaksi_kotor' => 200000,
        ]);

        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $this->bku1->id,
            'uraian' => 'Kertas HVS A4',
            'volume' => 4,
            'satuan' => 'Rim',
            'harga_satuan' => 50000,
            'jumlah' => 200000,
        ]);

        // Same nota & same toko
        $this->bku2 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-SP-001',
            'nama_toko' => 'CV Sumber Ilmu',
            'alamat_toko' => 'Jl. Ilmu No. 1',
            'uraian' => 'Belanja Tinta Printer',
            'anggaran' => 1000000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        BukuKasUmumUraianDetail::create([
            'buku_kas_umum_id' => $this->bku2->id,
            'uraian' => 'Tinta Epson Hitam',
            'volume' => 3,
            'satuan' => 'Botol',
            'harga_satuan' => 100000,
            'jumlah' => 300000,
        ]);

        // Same toko, different nota, detail-less BKU
        $this->bku3 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-20',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU-SP-002',
            'nama_toko' => 'CV Sumber Ilmu',
            'alamat_toko' => 'Jl. Ilmu No. 1',
            'uraian' => 'Jasa Pengiriman Barang',
            'anggaran' => 500000,
            'dibelanjakan' => 150000,
            'total_transaksi_kotor' => 150000,
        ]);

        // Different nota, different toko (perorangan / penerima pembayaran)
        $this->bku4 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-22',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU-SP-003',
            'nama_penerima_pembayaran' => 'Toko Berkah Mandiri',
            'uraian' => 'Belanja Spidol',
            'anggaran' => 500000,
            'dibelanjakan' => 100000,
            'total_transaksi_kotor' => 100000,
        ]);

        $this->bkuYearLain = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaranLain->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2025-10-10',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-2025',
            'uraian' => 'Belanja Tahun Lalu',
            'anggaran' => 500000,
            'dibelanjakan' => 100000,
            'total_transaksi_kotor' => 100000,
        ]);
    }

    public function test_can_create_and_search_multi_bku_surat_pesanan_and_rejects_conflicts_or_cross_year(): void
    {
        // Reject cross-year combination
        $this->actingAs($this->bendahara)
            ->postJson(route('surat-pesanan.store'), [
                'bku_ids' => [$this->bku1->id, $this->bkuYearLain->id],
                'nomor_sp' => 'SP/ERR/2026',
            ])
            ->assertStatus(422);

        // Create combined SP with same nota + same toko different nota
        $createRes = $this->actingAs($this->bendahara)
            ->postJson(route('surat-pesanan.store'), [
                'bku_ids' => [$this->bku1->id, $this->bku2->id, $this->bku3->id],
                'nomor_sp' => 'SP/GABUNG/001',
                'tanggal_sp' => '2026-03-21',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bku_ids', [$this->bku1->id, $this->bku2->id, $this->bku3->id]);

        $spId = (int) $createRes->json('data.id');
        $sp = SuratPesanan::findOrFail($spId);

        $this->assertSame($this->bku1->id, $sp->buku_kas_umum_id);
        $this->assertSame(
            [$this->bku1->id, $this->bku2->id, $this->bku3->id],
            $sp->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );
        $this->assertSame(
            [0, 1, 2],
            DB::table('surat_pesanan_buku_kas_umums')
                ->where('surat_pesanan_id', $sp->id)
                ->orderBy('urutan')
                ->pluck('urutan')
                ->all()
        );

        // Reject creating another SP using a secondary BKU already linked
        $this->actingAs($this->bendahara)
            ->postJson(route('surat-pesanan.store'), [
                'bku_ids' => [$this->bku2->id],
                'nomor_sp' => 'SP/DUP/002',
            ])
            ->assertStatus(422);

        // Search matches secondary BKU nota and returns combined metadata + toko_penerima
        $searchRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.surat-pesanan.search', ['search' => 'BPU-SP-002']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $sp->id)
            ->assertJsonPath('data.0.bku_count', 3)
            ->assertJsonPath('data.0.nomor_nota_display', 'BPU-SP-001, BPU-SP-002')
            ->assertJsonPath('data.0.bku_items.0.toko_penerima', 'CV Sumber Ilmu')
            ->assertJsonCount(3, 'data.0.combined_items');

        $this->assertEquals(650000, $searchRes->json('data.0.total_nominal'));

        // Search matches toko / nama_toko
        $this->actingAs($this->bendahara)
            ->getJson(route('api.surat-pesanan.search', ['search' => 'CV Sumber Ilmu']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $sp->id);
    }

    public function test_can_edit_multi_bku_surat_pesanan_and_available_bku_includes_metadata(): void
    {
        $sp1 = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_sp' => 'SP/EDIT/001',
            'tanggal_sp' => '2026-03-16',
        ]);
        $sp1->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        $sp2 = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku4->id,
            'nomor_sp' => 'SP/OTHER/002',
            'tanggal_sp' => '2026-03-22',
        ]);
        $sp2->syncBukuKasUmums([$this->bku4->id]);

        // Available BKU for editing sp1 includes bku1, bku2, bku3, but excludes bku4 (owned by sp2)
        $availRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.surat-pesanan.bku-available', [
                'tahun' => '2026',
                'surat_pesanan_id' => $sp1->id,
            ]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $availableIds = collect($availRes->json('data'))->pluck('id')->all();
        $this->assertContains($this->bku1->id, $availableIds);
        $this->assertContains($this->bku2->id, $availableIds);
        $this->assertContains($this->bku3->id, $availableIds);
        $this->assertNotContains($this->bku4->id, $availableIds);

        $bku1Row = collect($availRes->json('data'))->firstWhere('id', $this->bku1->id);
        $this->assertSame('BPU-SP-001', $bku1Row['nomor_nota']);
        $this->assertSame('CV Sumber Ilmu', $bku1Row['toko_penerima']);
        $this->assertSame($this->penganggaran->id, $bku1Row['penganggaran_id']);
        $this->assertSame('2026', $bku1Row['tahun_anggaran']);

        // Reject updating sp1 to grab bku4 owned by sp2
        $this->actingAs($this->bendahara)
            ->putJson(route('surat-pesanan.update', $sp1->id), [
                'bku_ids' => [$this->bku1->id, $this->bku4->id],
            ])
            ->assertStatus(422);

        // Update sp1: reorder and swap bku2 out for bku3
        $this->actingAs($this->bendahara)
            ->putJson(route('surat-pesanan.update', $sp1->id), [
                'bku_ids' => [$this->bku3->id, $this->bku1->id],
                'nomor_sp' => 'SP/EDIT/001-REV',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $sp1->refresh();
        $this->assertSame($this->bku3->id, $sp1->buku_kas_umum_id);
        $this->assertSame('SP/EDIT/001-REV', $sp1->nomor_sp);
        $this->assertSame(
            [$this->bku3->id, $this->bku1->id],
            $sp1->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );
    }

    public function test_pdf_and_spj_template_service_combine_items_and_fallback_package_row(): void
    {
        $sp = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_sp' => 'SP/PDF/001',
            'tanggal_sp' => '2026-03-21',
            'pihak_kesatu_nama' => 'Drs. Kepala Sekolah',
            'pihak_kedua_nama_perusahaan' => 'CV Sumber Ilmu',
        ]);
        $sp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id, $this->bku3->id]);

        $spLoaded = SuratPesanan::with([
            'sekolah',
            'penganggaran.sekolah',
            'bukuKasUmum.uraianDetails',
            'bukuKasUmums.uraianDetails',
        ])->findOrFail($sp->id);

        // Verify SpjTemplateService variables combine all 3 items (including 1 Paket fallback for bku3)
        $variables = app(SpjTemplateService::class)->buildDocumentVariables(
            SpjTemplate::TYPE_SURAT_PESANAN,
            $spLoaded,
            'reguler'
        );

        $this->assertSame('BPU-SP-001, BPU-SP-002', $variables['text']['no_bukti']);
        $this->assertSame('650.000', $variables['text']['jumlah_angka']);
        $this->assertCount(3, $variables['items']);
        $this->assertSame('1', $variables['items'][0]['item_no']);
        $this->assertSame('Kertas HVS A4', $variables['items'][0]['item_nama']);
        $this->assertSame('2', $variables['items'][1]['item_no']);
        $this->assertSame('Tinta Epson Hitam', $variables['items'][1]['item_nama']);
        $this->assertSame('3', $variables['items'][2]['item_no']);
        $this->assertSame('Jasa Pengiriman Barang', $variables['items'][2]['item_nama']);
        $this->assertSame('Paket', $variables['items'][2]['item_satuan']);

        // Verify PDF preview route renders combinedItems, Blade HTML, and totalKeseluruhan accurately
        $captured = null;
        $fakePdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $fakePdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $fakePdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 fake');

        Pdf::shouldReceive('loadView')
            ->once()
            ->andReturnUsing(function (string $view, array $data) use (&$captured, $fakePdf) {
                $captured = [
                    'view' => $view,
                    'data' => $data,
                    'html' => view($view, $data)->render(),
                ];

                return $fakePdf;
            });

        $this->actingAs($this->bendahara)
            ->get(route('surat-pesanan.preview', ['id' => $sp->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertNotNull($captured);
        $this->assertSame('pelengkap.surat_pesanan_pdf', $captured['view']);
        $this->assertCount(3, $captured['data']['combinedItems']);
        $this->assertEquals(650000.0, (float) $captured['data']['totalKeseluruhan']);
        $this->assertStringContainsString('Kertas HVS A4', $captured['html']);
        $this->assertStringContainsString('Tinta Epson Hitam', $captured['html']);
        $this->assertStringContainsString('Jasa Pengiriman Barang', $captured['html']);
        $this->assertStringContainsString('650.000', $captured['html']);
    }

    public function test_multi_variant_kinerja_and_bosda_sync_to_variant_pivots(): void
    {
        // Kinerja variant
        $kinPeng = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. KS',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-K1',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'BD',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-B1',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Komite',
        ]);
        $kinBku1 = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'tanggal_transaksi' => '2026-04-01',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KIN-01',
            'nama_toko' => 'Toko Kinerja',
            'uraian' => 'Belanja Kinerja 1',
            'anggaran' => 500000,
            'dibelanjakan' => 200000,
            'total_transaksi_kotor' => 200000,
        ]);
        $kinBku2 = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'tanggal_transaksi' => '2026-04-01',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KIN-01',
            'nama_toko' => 'Toko Kinerja',
            'uraian' => 'Belanja Kinerja 2',
            'anggaran' => 500000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        $kinRes = $this->actingAs($this->bendahara)
            ->postJson(route('kinerja-surat-pesanan.store'), [
                'bku_ids' => [$kinBku1->id, $kinBku2->id],
                'nomor_sp' => 'SP/KIN/001',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $kinSp = KinerjaSuratPesanan::findOrFail((int) $kinRes->json('data.id'));
        $this->assertSame(
            [$kinBku1->id, $kinBku2->id],
            $kinSp->bukuKasUmums()->pluck('kinerja_buku_kas_umums.id')->all()
        );

        // BOSDA variant
        $bosdaPeng = BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 10000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Drs. KS',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-K2',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'BD',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-B2',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Komite',
        ]);
        $bosdaBku1 = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPeng->id,
            'tanggal_transaksi' => '2026-05-01',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BOSDA-01',
            'nama_toko' => 'Toko BOSDA',
            'uraian' => 'Belanja BOSDA 1',
            'anggaran' => 500000,
            'dibelanjakan' => 250000,
            'total_transaksi_kotor' => 250000,
        ]);
        $bosdaBku2 = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPeng->id,
            'tanggal_transaksi' => '2026-05-01',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BOSDA-01',
            'nama_toko' => 'Toko BOSDA',
            'uraian' => 'Belanja BOSDA 2',
            'anggaran' => 500000,
            'dibelanjakan' => 150000,
            'total_transaksi_kotor' => 150000,
        ]);

        $bosdaRes = $this->actingAs($this->bendahara)
            ->postJson(route('bosda-surat-pesanan.store'), [
                'bku_ids' => [$bosdaBku1->id, $bosdaBku2->id],
                'nomor_sp' => 'SP/BOSDA/001',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bosdaSp = BosdaSuratPesanan::findOrFail((int) $bosdaRes->json('data.id'));
        $this->assertSame(
            [$bosdaBku1->id, $bosdaBku2->id],
            $bosdaSp->bukuKasUmums()->pluck('bosda_buku_kas_umums.id')->all()
        );
    }
}
