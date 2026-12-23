<?php

namespace Tests\Feature;

use App\Models\Bast;
use App\Models\BosdaBast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KinerjaBast;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\SpjTemplate;
use App\Models\User;
use App\Services\BastBkuService;
use App\Services\SpjTemplateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class BastMultiBkuTest extends TestCase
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

    protected BukuKasUmum $bkuYearLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Multi BKU BAST',
            'npsn' => '40209988',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 88',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bast_multi',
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
            'id_transaksi' => 'BPU-001',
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
            'kondisi' => 'Baik',
        ]);

        $this->bku2 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-001',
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
            'kondisi' => 'Sangat Baik',
        ]);

        // Detail-less BKU with a different nota in the same penganggaran
        $this->bku3 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-20',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU-002',
            'nama_toko' => 'CV Sumber Ilmu',
            'alamat_toko' => 'Jl. Ilmu No. 1',
            'uraian' => 'Jasa Pengiriman Barang',
            'anggaran' => 500000,
            'dibelanjakan' => 150000,
            'total_transaksi_kotor' => 150000,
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

    public function test_can_create_and_search_multi_bku_bast_and_rejects_conflicts_or_cross_year(): void
    {
        // Reject cross-year combination
        $this->actingAs($this->bendahara)
            ->postJson(route('bast.store'), [
                'bku_ids' => [$this->bku1->id, $this->bkuYearLain->id],
                'nomor_bast' => 'BAST/ERR/2026',
            ])
            ->assertStatus(422);

        // Create combined BAST with same nota + flexible different nota in same penganggaran
        $createRes = $this->actingAs($this->bendahara)
            ->postJson(route('bast.store'), [
                'bku_ids' => [$this->bku1->id, $this->bku2->id, $this->bku3->id],
                'nomor_bast' => 'BAST/GABUNG/001',
                'tanggal_bast' => '2026-03-21',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bku_ids', [$this->bku1->id, $this->bku2->id, $this->bku3->id]);

        $bastId = (int) $createRes->json('data.id');
        $bast = Bast::findOrFail($bastId);

        $this->assertSame($this->bku1->id, $bast->buku_kas_umum_id);
        $this->assertSame(
            [$this->bku1->id, $this->bku2->id, $this->bku3->id],
            $bast->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );
        $this->assertSame(
            [0, 1, 2],
            DB::table('bast_buku_kas_umums')
                ->where('bast_id', $bast->id)
                ->orderBy('urutan')
                ->pluck('urutan')
                ->all()
        );

        // Reject creating another BAST using a secondary BKU already linked
        $this->actingAs($this->bendahara)
            ->postJson(route('bast.store'), [
                'bku_ids' => [$this->bku2->id],
                'nomor_bast' => 'BAST/DUP/002',
            ])
            ->assertStatus(422);

        // Search returns combined metadata and matches secondary BKU nota or uraian
        $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.search', ['search' => 'BPU-002']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.nomor_nota_display', 'BPU-001, BPU-002')
            ->assertJsonPath('data.0.bku_count', 3)
            ->assertJsonPath('data.0.bku_ids', [$this->bku1->id, $this->bku2->id, $this->bku3->id])
            ->assertJsonPath('data.0.total_nominal', 650000);

        $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.search', ['search' => 'Tinta Printer']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $bast->id);

        // BastBkuService::existingBastBkuIds recognizes both primary and secondary BKUs
        $existingIds = app(BastBkuService::class)->existingBastBkuIds('reguler', [
            $this->bku1->id,
            $this->bku2->id,
            $this->bku3->id,
            $this->bkuYearLain->id,
        ]);
        sort($existingIds);
        $this->assertSame([$this->bku1->id, $this->bku2->id, $this->bku3->id], $existingIds);
    }

    public function test_bku_available_and_edit_mode_add_remove_reorder_and_preserve_on_partial_update(): void
    {
        $bast = Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_bast' => 'BAST/EDIT/001',
            'tanggal_bast' => '2026-03-16',
        ]);
        $bast->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        // Without bast_id: bku1 (primary) and bku2 (secondary) are hidden; bku3 is available with nomor_nota
        $availCreate = $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.bku-available', ['tahun' => '2026']))
            ->assertOk()
            ->json('data');

        $this->assertSame([$this->bku3->id], array_column($availCreate, 'id'));
        $this->assertSame('BPU-002', $availCreate[0]['nomor_nota']);

        // With bast_id: bku1, bku2 (owned by this BAST), and bku3 (free) are all available
        $availEdit = $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.bku-available', ['tahun' => '2026', 'bast_id' => $bast->id]))
            ->assertOk()
            ->json('data');

        $editAvailIds = array_column($availEdit, 'id');
        sort($editAvailIds);
        $expectedIds = [$this->bku1->id, $this->bku2->id, $this->bku3->id];
        sort($expectedIds);
        $this->assertSame($expectedIds, $editAvailIds);

        // Partial update without bku_ids preserves existing pivot links
        $this->actingAs($this->bendahara)
            ->putJson(route('bast.update', $bast->id), [
                'nomor_bast' => 'BAST/EDIT/001-REV',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bast->refresh();
        $this->assertSame('BAST/EDIT/001-REV', $bast->nomor_bast);
        $this->assertSame([$this->bku1->id, $this->bku2->id], $bast->bukuKasUmums()->pluck('buku_kas_umums.id')->all());

        // Full update with reordered/swapped bku_ids replaces primary and pivot rows
        $this->actingAs($this->bendahara)
            ->putJson(route('bast.update', $bast->id), [
                'bku_ids' => [$this->bku3->id, $this->bku1->id],
                'nomor_bast' => 'BAST/EDIT/002',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bast->refresh();
        $this->assertSame($this->bku3->id, $bast->buku_kas_umum_id);
        $this->assertSame([$this->bku3->id, $this->bku1->id], $bast->bukuKasUmums()->pluck('buku_kas_umums.id')->all());

        // bku2 is now free again!
        $availAfter = $this->actingAs($this->bendahara)
            ->getJson(route('api.bast.bku-available', ['tahun' => '2026']))
            ->assertOk()
            ->json('data');
        $this->assertSame([$this->bku2->id], array_column($availAfter, 'id'));
    }

    public function test_pdf_and_spj_template_service_combine_items_and_fallback_rows(): void
    {
        $bast = Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_bast' => 'BAST/PDF/001',
            'tanggal_bast' => '2026-03-21',
            'pihak_pertama_nama' => 'CV Sumber Ilmu',
            'pihak_kedua_nama' => 'Drs. Kepala Sekolah',
        ]);
        $bast->syncBukuKasUmums([$this->bku1->id, $this->bku2->id, $this->bku3->id]);

        $captured = null;
        Pdf::shouldReceive('loadView')
            ->once()
            ->andReturnUsing(function (string $viewName, array $viewData) use (&$captured) {
                $captured = [
                    'view' => $viewName,
                    'data' => $viewData,
                    'html' => view($viewName, $viewData)->render(),
                ];
                $fakePdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
                $fakePdf->shouldReceive('setPaper')->andReturnSelf();
                $fakePdf->shouldReceive('output')->andReturn('%PDF-1.4 fake');

                return $fakePdf;
            });

        $this->actingAs($this->bendahara)
            ->get(route('bast.preview', $bast->id))
            ->assertOk();

        $this->assertNotNull($captured);
        $this->assertCount(3, $captured['data']['combinedItems']);
        $this->assertEquals(650000.0, $captured['data']['totalKeseluruhan']);
        $this->assertStringContainsString('Kertas HVS A4', $captured['html']);
        $this->assertStringContainsString('Tinta Epson Hitam', $captured['html']);
        $this->assertStringContainsString('Jasa Pengiriman Barang', $captured['html']);
        $this->assertStringContainsString('650.000', $captured['html']);

        /** @var SpjTemplateService $templateService */
        $templateService = app(SpjTemplateService::class);
        $vars = $templateService->buildDocumentVariables(
            SpjTemplate::TYPE_BAST,
            $bast->fresh(['sekolah', 'penganggaran.sekolah', 'bukuKasUmum.uraianDetails', 'bukuKasUmums.uraianDetails']),
            'reguler'
        );

        $this->assertSame('BPU-001, BPU-002', $vars['text']['no_bukti']);
        $this->assertSame('650.000', $vars['text']['jumlah_angka']);
        $this->assertCount(3, $vars['items']);
        $this->assertSame('Kertas HVS A4', $vars['items'][0]['item_nama']);
        $this->assertSame('Tinta Epson Hitam', $vars['items'][1]['item_nama']);
        $this->assertSame('Jasa Pengiriman Barang', $vars['items'][2]['item_nama']);
        $this->assertSame('Paket', $vars['items'][2]['item_satuan']);
    }

    public function test_multi_bku_bast_works_for_kinerja_and_bosda_variants(): void
    {
        $kinPeng = KinerjaPenganggaran::create([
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

        $kinBku1 = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-01',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KNR-001',
            'uraian' => 'Belanja Kinerja 1',
            'anggaran' => 1000000,
            'dibelanjakan' => 200000,
            'total_transaksi_kotor' => 200000,
        ]);

        $kinBku2 = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-02',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KNR-001',
            'uraian' => 'Belanja Kinerja 2',
            'anggaran' => 1000000,
            'dibelanjakan' => 250000,
            'total_transaksi_kotor' => 250000,
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('kinerja-bast.store'), [
                'bku_ids' => [$kinBku1->id, $kinBku2->id],
                'nomor_bast' => 'BAST-KNR-MULTI',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $kinBast = KinerjaBast::firstOrFail();
        $this->assertSame([$kinBku1->id, $kinBku2->id], $kinBast->bukuKasUmums()->pluck('kinerja_buku_kas_umums.id')->all());
        $this->assertSame($kinBast->id, $kinBku2->fresh()->resolvedBast()?->id);

        $bosdaPeng = BosdaPenganggaran::create([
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

        $bosdaBku1 = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-05-05',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BSD-001',
            'uraian' => 'Belanja Bosda 1',
            'anggaran' => 1000000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        $bosdaBku2 = BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $bosdaPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-05-06',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BSD-001',
            'uraian' => 'Belanja Bosda 2',
            'anggaran' => 1000000,
            'dibelanjakan' => 100000,
            'total_transaksi_kotor' => 100000,
        ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-bast.store'), [
                'bku_ids' => [$bosdaBku1->id, $bosdaBku2->id],
                'nomor_bast' => 'BAST-BSD-MULTI',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bosdaBast = BosdaBast::firstOrFail();
        $this->assertSame([$bosdaBku1->id, $bosdaBku2->id], $bosdaBast->bukuKasUmums()->pluck('bosda_buku_kas_umums.id')->all());
        $this->assertSame($bosdaBast->id, $bosdaBku2->fresh()->resolvedBast()?->id);
    }

    public function test_get_available_bku_strictly_filters_by_tahap_year_and_excludes_bunga_records(): void
    {
        $bkuTahap1Bunga = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-04-30',
            'jenis_transaksi' => 'non-tunai',
            'uraian' => 'Bunga Bank April',
            'is_bunga_record' => true,
            'anggaran' => 0,
            'dibelanjakan' => 0,
            'total_transaksi_kotor' => 0,
        ]);

        $bkuTahap2 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-09-10',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => '023/THP-I/BOSP/2026',
            'uraian' => 'Belanja Bulan September',
            'anggaran' => 1000000,
            'dibelanjakan' => 450000,
            'total_transaksi_kotor' => 450000,
        ]);

        $bkuTahap2Bunga = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-09-30',
            'jenis_transaksi' => 'non-tunai',
            'uraian' => 'Bunga Bank September',
            'is_bunga_record' => true,
            'anggaran' => 0,
            'dibelanjakan' => 0,
            'total_transaksi_kotor' => 0,
        ]);

        // Tahap 1 -> hanya Jan-Jun, tidak termasuk bunga & tidak termasuk Sep
        $resT1 = $this->actingAs($this->bendahara)->getJson(route('api.bast.bku-available', [
            'tahun' => '2026',
            'tahap' => 'Tahap 1',
        ]))->assertOk()->assertJsonPath('success', true);

        $t1Data = collect($resT1->json('data'));
        $t1Ids = $t1Data->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->bku1->id, $this->bku2->id, $this->bku3->id], $t1Ids);
        $this->assertNotContains($bkuTahap1Bunga->id, $t1Ids);
        $this->assertNotContains($bkuTahap2->id, $t1Ids);
        $this->assertTrue($t1Data->every(fn (array $row): bool => $row['tahap'] === 'Tahap 1'));

        // Tahap 2 -> hanya Jul-Des (termasuk 023/THP-I/BOSP/2026 yg bertanggal September), tidak termasuk bunga
        $resT2 = $this->actingAs($this->bendahara)->getJson(route('api.bast.bku-available', [
            'tahun' => '2026',
            'tahap' => 'Tahap 2',
        ]))->assertOk()->assertJsonPath('success', true);

        $t2Data = collect($resT2->json('data'));
        $this->assertSame([$bkuTahap2->id], $t2Data->pluck('id')->all());
        $this->assertSame('Tahap 2', $t2Data->first()['tahap']);
        $this->assertNotContains($bkuTahap2Bunga->id, $t2Data->pluck('id')->all());

        // Format normalisasi tahap ('1' & 'tahap 2') bekerja identik
        $this->actingAs($this->bendahara)->getJson(route('api.bast.bku-available', [
            'tahun' => '2026',
            'tahap' => '1',
        ]))->assertOk()->assertJsonCount(3, 'data');

        $this->actingAs($this->bendahara)->getJson(route('api.bast.bku-available', [
            'tahun' => '2026',
            'tahap' => 'tahap 2',
        ]))->assertOk()->assertJsonPath('data.0.id', $bkuTahap2->id);

        // Tahun tidak dikenal (mis. 2099) harus kosong, tidak membocorkan tahun lain
        $this->actingAs($this->bendahara)->getJson(route('api.bast.bku-available', [
            'tahun' => '2099',
            'tahap' => 'Tahap 1',
        ]))->assertOk()->assertJsonPath('data', []);

        // Varian non-reguler (kinerja) juga memfilter tahap & mengabaikan bunga bank
        $kinPeng = KinerjaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 10000000,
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

        $kinT1 = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-06-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KIN-T1',
            'uraian' => 'Belanja Kinerja Tahap 1',
            'anggaran' => 1000000,
            'dibelanjakan' => 200000,
            'total_transaksi_kotor' => 200000,
        ]);

        $kinT2 = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-07-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'KIN-T2',
            'uraian' => 'Belanja Kinerja Tahap 2',
            'anggaran' => 1000000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        $kinBunga = KinerjaBukuKasUmum::create([
            'kinerja_penganggaran_id' => $kinPeng->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-06-30',
            'jenis_transaksi' => 'non-tunai',
            'uraian' => 'Bunga Kinerja',
            'is_bunga_record' => true,
            'anggaran' => 0,
            'dibelanjakan' => 0,
            'total_transaksi_kotor' => 0,
        ]);

        $resKinT1 = $this->actingAs($this->bendahara)->getJson(route('kinerja-api.bast.bku-available', [
            'tahun' => '2026',
            'tahap' => 'Tahap 1',
        ]))->assertOk();

        $kinIds = collect($resKinT1->json('data'))->pluck('id')->all();
        $this->assertSame([$kinT1->id], $kinIds);
        $this->assertNotContains($kinT2->id, $kinIds);
        $this->assertNotContains($kinBunga->id, $kinIds);
    }
}
