<?php

namespace Tests\Feature;

use App\Models\Bap;
use App\Models\Bast;
use App\Models\BosdaBap;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KinerjaBap;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class BapMultiBkuTest extends TestCase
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

        Storage::fake('local');
        Storage::fake('public');

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji Multi BKU BAP',
            'npsn' => '40209966',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 66',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bap_multi',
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
            'id_transaksi' => 'BPU-BAP-001',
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

        $this->bku2 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-15',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-BAP-001',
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

        // Detail-less BKU with same toko, different nota
        $this->bku3 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-20',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU-BAP-002',
            'nama_toko' => 'CV Sumber Ilmu',
            'alamat_toko' => 'Jl. Ilmu No. 1',
            'uraian' => 'Jasa Pengiriman Barang',
            'anggaran' => 500000,
            'dibelanjakan' => 150000,
            'total_transaksi_kotor' => 150000,
        ]);

        $this->bku4 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-22',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU-BAP-003',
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

    protected function buildMinimalPngBytes(int $width = 16, int $height = 16): string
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

    public function test_can_create_and_search_multi_bku_bap_with_auto_sum_and_photo_and_reject_conflicts(): void
    {
        // Attach multi-BKU Surat Pesanan & BAST referencing bku1 as primary (bku2 via pivot)
        $sp = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_sp' => 'SP/LINK/01',
            'tanggal_sp' => '2026-03-14',
            'pihak_kedua_nama_perusahaan' => 'CV Sumber Ilmu',
            'pihak_kedua_penanggung_jawab' => 'Pak Budi',
        ]);
        $sp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        $bast = Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_bast' => 'BAST/LINK/01',
            'tanggal_bast' => '2026-03-16',
            'pihak_pertama_nama' => 'Pak Budi',
        ]);
        $bast->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        // Reject cross-year combination
        $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'bku_ids' => [$this->bku1->id, $this->bkuYearLain->id],
                'nomor_bap' => 'BAP/ERR/2026',
            ])
            ->assertStatus(422);

        $foto = UploadedFile::fake()->createWithContent('bukti.png', $this->buildMinimalPngBytes());

        // Create multi-BKU BAP omitting nominal & uraian_pekerjaan -> auto-summed & combined
        $createRes = $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'bku_ids' => [$this->bku1->id, $this->bku2->id, $this->bku3->id],
                'nomor_bap' => 'BAP/GABUNG/001',
                'tanggal_bap' => '2026-03-21',
                'foto_files' => [$foto],
                'foto_captions' => ['Bukti bayar gabungan'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bku_ids', [$this->bku1->id, $this->bku2->id, $this->bku3->id])
            ->assertJsonPath('data.nomor_sp', 'SP/LINK/01')
            ->assertJsonPath('data.nomor_pemeriksaan', 'BAST/LINK/01');

        $bap = Bap::findOrFail((int) $createRes->json('data.id'));
        $this->assertEquals(650000.0, (float) $bap->nominal);
        $this->assertSame('Belanja Kertas HVS, Belanja Tinta Printer, Jasa Pengiriman Barang', $bap->uraian_pekerjaan);
        $this->assertCount(1, $bap->foto_dokumentasi);
        $this->assertSame(
            [$this->bku1->id, $this->bku2->id, $this->bku3->id],
            $bap->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );
        $this->assertSame(
            [0, 1, 2],
            DB::table('bap_buku_kas_umums')
                ->where('bap_id', $bap->id)
                ->orderBy('urutan')
                ->pluck('urutan')
                ->all()
        );

        // Reject creating another BAP using a secondary BKU already attached
        $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'bku_ids' => [$this->bku2->id],
                'nomor_bap' => 'BAP/DUP/002',
            ])
            ->assertStatus(422);

        // Ensure no orphan photo was stored on failed validation
        $this->assertCount(1, Storage::disk('public')->files('bap_dokumentasi'));

        // Search matches secondary BKU nota and returns combined metadata
        $this->actingAs($this->bendahara)
            ->getJson(route('api.bap.search', ['search' => 'BPU-BAP-002']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $bap->id)
            ->assertJsonPath('data.0.bku_count', 3)
            ->assertJsonPath('data.0.nomor_nota_display', 'BPU-BAP-001, BPU-BAP-002')
            ->assertJsonPath('data.0.bku_items.0.toko_penerima', 'CV Sumber Ilmu')
            ->assertJsonCount(3, 'data.0.combined_items');

        // Search matches toko name
        $this->actingAs($this->bendahara)
            ->getJson(route('api.bap.search', ['search' => 'CV Sumber Ilmu']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $bap->id);
    }

    public function test_can_edit_multi_bku_bap_preserving_photos_and_available_bku_resolves_pivot_sp(): void
    {
        // Attach SP via pivot so bku2 only links through suratPesananLinks
        $sp = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_sp' => 'SP/PIVOT/01',
            'tanggal_sp' => '2026-03-14',
        ]);
        $sp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        $foto = UploadedFile::fake()->createWithContent('keep.png', $this->buildMinimalPngBytes());
        $storeRes = $this->actingAs($this->bendahara)
            ->post(route('bap.store'), [
                'bku_ids' => [$this->bku1->id, $this->bku2->id],
                'nomor_bap' => 'BAP/EDIT/001',
                'foto_files' => [$foto],
                'foto_captions' => ['Foto awal'],
            ])
            ->assertOk();

        $bap1 = Bap::findOrFail((int) $storeRes->json('data.id'));
        $keptPhoto = $bap1->foto_dokumentasi[0];

        $bap2 = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku4->id,
            'nomor_bap' => 'BAP/OTHER/002',
            'nominal' => 100000,
        ]);
        $bap2->syncBukuKasUmums([$this->bku4->id]);

        // Available BKU for editing bap1 includes bku1, bku2, bku3, excludes bku4
        $availRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.bap.bku-available', [
                'tahun' => '2026',
                'bap_id' => $bap1->id,
            ]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $availableIds = collect($availRes->json('data'))->pluck('id')->all();
        $this->assertContains($this->bku1->id, $availableIds);
        $this->assertContains($this->bku2->id, $availableIds);
        $this->assertContains($this->bku3->id, $availableIds);
        $this->assertNotContains($this->bku4->id, $availableIds);

        // bku2 prefill resolves SP via pivot (suratPesananLinks)
        $bku2Row = collect($availRes->json('data'))->firstWhere('id', $this->bku2->id);
        $this->assertSame('BPU-BAP-001', $bku2Row['nomor_nota']);
        $this->assertSame('CV Sumber Ilmu', $bku2Row['toko_penerima']);
        $this->assertSame($this->penganggaran->id, $bku2Row['penganggaran_id']);
        $this->assertSame('2026', $bku2Row['tahun_anggaran']);
        $this->assertSame('SP/PIVOT/01', $bku2Row['prefill']['nomor_sp']);

        // Reject updating bap1 to grab bku4 owned by bap2
        $this->actingAs($this->bendahara)
            ->post(route('bap.update', $bap1->id), [
                '_method' => 'PUT',
                'bku_ids' => [$this->bku1->id, $this->bku4->id],
                'existing_fotos' => json_encode([$keptPhoto]),
            ])
            ->assertStatus(422);

        // Update bap1: reorder & replace bku2 with bku3 while keeping photo
        $this->actingAs($this->bendahara)
            ->post(route('bap.update', $bap1->id), [
                '_method' => 'PUT',
                'bku_ids' => [$this->bku3->id, $this->bku1->id],
                'nomor_bap' => 'BAP/EDIT/001-REV',
                'existing_fotos' => json_encode([$keptPhoto]),
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bap1->refresh();
        $this->assertSame($this->bku3->id, $bap1->buku_kas_umum_id);
        $this->assertSame('BAP/EDIT/001-REV', $bap1->nomor_bap);
        $this->assertCount(1, $bap1->foto_dokumentasi);
        Storage::disk('public')->assertExists($keptPhoto['path']);
        $this->assertSame(
            [$this->bku3->id, $this->bku1->id],
            $bap1->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );
    }

    public function test_pdf_and_spj_template_service_combine_items_and_totals(): void
    {
        $bap = Bap::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_bap' => 'BAP/PDF/001',
            'tanggal_bap' => '2026-03-21',
            'pihak_pertama_nama' => 'Drs. Kepala Sekolah',
            'pihak_kedua_nama' => 'Pak Budi',
            'pihak_kedua_instansi' => 'CV Sumber Ilmu',
        ]);
        $bap->syncBukuKasUmums([$this->bku1->id, $this->bku2->id, $this->bku3->id]);

        $loaded = Bap::with([
            'sekolah',
            'penganggaran.sekolah',
            'bukuKasUmum.uraianDetails',
            'bukuKasUmums.uraianDetails',
        ])->findOrFail($bap->id);

        $vars = app(SpjTemplateService::class)->buildDocumentVariables(
            SpjTemplate::TYPE_BAP,
            $loaded,
            'reguler'
        );

        $this->assertSame('BPU-BAP-001, BPU-BAP-002', $vars['text']['no_bukti']);
        $this->assertSame('650.000', $vars['text']['nominal']);
        $this->assertCount(3, $vars['items']);
        $this->assertSame('Kertas HVS A4', $vars['items'][0]['item_nama']);
        $this->assertSame('Tinta Epson Hitam', $vars['items'][1]['item_nama']);
        $this->assertSame('Jasa Pengiriman Barang', $vars['items'][2]['item_nama']);
        $this->assertSame('Paket', $vars['items'][2]['item_satuan']);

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
            ->get(route('bap.preview', ['id' => $bap->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertNotNull($captured);
        $this->assertSame('pelengkap.bap_pdf', $captured['view']);
        $this->assertEquals(650000.0, (float) $captured['data']['nominal']);
        $this->assertStringContainsString('650.000', $captured['html']);
    }

    public function test_multi_variant_kinerja_and_bosda_sync_to_variant_pivots(): void
    {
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
            'id_transaksi' => 'KIN-BAP-01',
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
            'id_transaksi' => 'KIN-BAP-01',
            'nama_toko' => 'Toko Kinerja',
            'uraian' => 'Belanja Kinerja 2',
            'anggaran' => 500000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        $kinRes = $this->actingAs($this->bendahara)
            ->post(route('kinerja-bap.store'), [
                'bku_ids' => [$kinBku1->id, $kinBku2->id],
                'nomor_bap' => 'BAP/KIN/001',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $kinBap = KinerjaBap::findOrFail((int) $kinRes->json('data.id'));
        $this->assertEquals(500000.0, (float) $kinBap->nominal);
        $this->assertSame(
            [$kinBku1->id, $kinBku2->id],
            $kinBap->bukuKasUmums()->pluck('kinerja_buku_kas_umums.id')->all()
        );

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
            'id_transaksi' => 'BOSDA-BAP-01',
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
            'id_transaksi' => 'BOSDA-BAP-01',
            'nama_toko' => 'Toko BOSDA',
            'uraian' => 'Belanja BOSDA 2',
            'anggaran' => 500000,
            'dibelanjakan' => 150000,
            'total_transaksi_kotor' => 150000,
        ]);

        $bosdaRes = $this->actingAs($this->bendahara)
            ->post(route('bosda-bap.store'), [
                'bku_ids' => [$bosdaBku1->id, $bosdaBku2->id],
                'nomor_bap' => 'BAP/BOSDA/001',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bosdaBap = BosdaBap::findOrFail((int) $bosdaRes->json('data.id'));
        $this->assertEquals(400000.0, (float) $bosdaBap->nominal);
        $this->assertSame(
            [$bosdaBku1->id, $bosdaBku2->id],
            $bosdaBap->bukuKasUmums()->pluck('bosda_buku_kas_umums.id')->all()
        );
    }
}
