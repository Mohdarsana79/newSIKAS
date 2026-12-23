<?php

namespace Tests\Feature;

use App\Models\Bast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaPenganggaran;
use App\Models\BosdaShp;
use App\Models\BukuKasUmum;
use App\Models\BukuKasUmumUraianDetail;
use App\Models\KinerjaBukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaShp;
use App\Models\KodeKegiatan;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\SekolahProfile;
use App\Models\Shp;
use App\Models\SpjTemplate;
use App\Models\SuratPesanan;
use App\Models\User;
use App\Services\SpjTemplateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class ShpFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected User $kepalaSekolah;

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
            'nama_sekolah' => 'SDN Uji SHP Terpadu',
            'npsn' => '40208877',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 77',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_shp',
            'role' => 'bendahara',
        ]);

        $this->kepalaSekolah = User::factory()->create([
            'username' => 'kepsek_shp',
            'role' => 'kepala_sekolah',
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
            'uraian' => 'Pengadaan ATK & Bahan',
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
            'id_transaksi' => 'BPU-SHP-001',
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
            'id_transaksi' => 'BPU-SHP-001',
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

        $this->bku3 = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'kode_kegiatan_id' => $this->kegiatan->id,
            'rekening_belanja_id' => $this->rekening->id,
            'tanggal_transaksi' => '2026-03-20',
            'jenis_transaksi' => 'tunai',
            'id_transaksi' => 'BPU-SHP-002',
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
            'id_transaksi' => 'BPU-SHP-003',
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

    public function test_can_create_search_edit_and_delete_multi_bku_shp_and_reject_conflicts(): void
    {
        $sp = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_sp' => 'SP/SHP/001',
            'tanggal_sp' => '2026-03-14',
            'pihak_kedua_nama_perusahaan' => 'CV Sumber Ilmu',
            'pihak_kedua_penanggung_jawab' => 'Pak Budi',
        ]);
        $sp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        // Reject cross-year combination
        $this->actingAs($this->bendahara)
            ->postJson(route('shp.store'), [
                'bku_ids' => [$this->bku1->id, $this->bkuYearLain->id],
                'nomor_shp' => 'SHP/ERR/2026',
            ])
            ->assertStatus(422);

        // Create multi-BKU SHP without explicit rincian_items -> auto-populated from BKU details
        $createRes = $this->actingAs($this->bendahara)
            ->postJson(route('shp.store'), [
                'bku_ids' => [$this->bku1->id, $this->bku2->id],
                'nomor_shp' => '001/SHP/III/2026',
                'tanggal_shp' => '2026-03-16',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.bku_ids', [$this->bku1->id, $this->bku2->id])
            ->assertJsonPath('data.nomor_sp', 'SP/SHP/001')
            ->assertJsonPath('data.pemeriksa_nama', 'Drs. Kepala Sekolah')
            ->assertJsonPath('data.nama_satuan_pendidikan', 'SDN Uji SHP Terpadu')
            ->assertJsonPath('data.pihak_pertama_nama', 'Pak Budi')
            ->assertJsonPath('data.pihak_pertama_instansi', 'CV Sumber Ilmu');

        $shp = Shp::findOrFail((int) $createRes->json('data.id'));
        $this->assertCount(2, $shp->rincian_items);
        $this->assertSame('Kertas HVS A4', $shp->rincian_items[0]['nama']);
        $this->assertSame('Sesuai', $shp->rincian_items[0]['spesifikasi']);
        $this->assertSame('Baik', $shp->rincian_items[0]['kondisi']);
        $this->assertSame(
            [$this->bku1->id, $this->bku2->id],
            $shp->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );
        $this->assertSame(
            [0, 1],
            DB::table('shp_buku_kas_umums')
                ->where('shp_id', $shp->id)
                ->orderBy('urutan')
                ->pluck('urutan')
                ->all()
        );

        // Reject duplicate assignment of secondary BKU
        $this->actingAs($this->bendahara)
            ->postJson(route('shp.store'), [
                'bku_ids' => [$this->bku2->id],
                'nomor_shp' => '002/SHP/III/2026',
            ])
            ->assertStatus(422);

        // Search finds SHP by secondary BKU nota and toko name
        $this->actingAs($this->bendahara)
            ->getJson(route('api.shp.search', ['search' => 'CV Sumber Ilmu']))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $shp->id)
            ->assertJsonPath('data.0.bku_count', 2)
            ->assertJsonPath('data.0.total_nominal', 500000)
            ->assertJsonPath('data.0.nomor_nota_display', 'BPU-SHP-001');

        // Edit SHP: reorder BKU, add bku3, and customize rincian_items without mutating BKU
        $customItems = [
            [
                'nama' => 'Kertas HVS A4 80gsm',
                'jumlah' => 4,
                'satuan' => 'Rim',
                'spesifikasi' => 'Sesuai Spek',
                'kondisi' => 'Baik & Utuh',
                'bku_id' => $this->bku1->id,
                'bku_nomor_nota' => 'BPU-SHP-001',
            ],
            [
                'nama' => 'Tinta Epson Hitam',
                'jumlah' => 3,
                'satuan' => 'Botol',
                'spesifikasi' => 'Original',
                'kondisi' => 'Baik',
                'bku_id' => $this->bku2->id,
                'bku_nomor_nota' => 'BPU-SHP-001',
            ],
            [
                'nama' => 'Ongkir Ekspedisi',
                'jumlah' => 1,
                'satuan' => 'Paket',
                'spesifikasi' => 'Sesuai',
                'kondisi' => 'Baik',
                'bku_id' => $this->bku3->id,
                'bku_nomor_nota' => 'BPU-SHP-002',
            ],
        ];

        $this->actingAs($this->bendahara)
            ->putJson(route('shp.update', $shp->id), [
                'bku_ids' => [$this->bku3->id, $this->bku1->id],
                'nomor_shp' => '001/SHP/REV/2026',
                'rincian_items' => $customItems,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $shp->refresh();
        $this->assertSame($this->bku3->id, $shp->buku_kas_umum_id);
        $this->assertSame('001/SHP/REV/2026', $shp->nomor_shp);
        $this->assertCount(3, $shp->rincian_items);
        $this->assertSame('Kertas HVS A4 80gsm', $shp->rincian_items[0]['nama']);
        $this->assertSame('Baik & Utuh', $shp->rincian_items[0]['kondisi']);
        $this->assertSame(
            [$this->bku3->id, $this->bku1->id],
            $shp->bukuKasUmums()->pluck('buku_kas_umums.id')->all()
        );

        // Verify original BKU uraian detail was NOT mutated
        $this->assertSame(
            'Kertas HVS A4',
            BukuKasUmumUraianDetail::where('buku_kas_umum_id', $this->bku1->id)->value('uraian')
        );

        // Delete SHP
        $this->actingAs($this->bendahara)
            ->deleteJson(route('shp.destroy', $shp->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('shps', ['id' => $shp->id]);
        $this->assertSame(0, DB::table('shp_buku_kas_umums')->where('shp_id', $shp->id)->count());
    }

    public function test_available_bku_returns_prefill_items_and_respects_exclude_shp_id(): void
    {
        $sp = SuratPesanan::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_sp' => 'SP/AVAIL/01',
            'tanggal_sp' => '2026-03-14',
            'pihak_kedua_nama_perusahaan' => 'CV Sumber Ilmu',
            'pihak_kedua_penanggung_jawab' => 'Pak Budi',
        ]);
        $sp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        $shp1 = Shp::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_shp' => 'SHP/ONE/01',
        ]);
        $shp1->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        $shp2 = Shp::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku4->id,
            'nomor_shp' => 'SHP/TWO/02',
        ]);
        $shp2->syncBukuKasUmums([$this->bku4->id]);

        $availRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.shp.bku-available', [
                'tahun' => '2026',
                'shp_id' => $shp1->id,
            ]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $availableIds = collect($availRes->json('data'))->pluck('id')->all();
        $this->assertContains($this->bku1->id, $availableIds);
        $this->assertContains($this->bku2->id, $availableIds);
        $this->assertContains($this->bku3->id, $availableIds);
        $this->assertNotContains($this->bku4->id, $availableIds);

        $bku2Row = collect($availRes->json('data'))->firstWhere('id', $this->bku2->id);
        $this->assertSame('BPU-SHP-001', $bku2Row['nomor_nota']);
        $this->assertSame('CV Sumber Ilmu', $bku2Row['toko_penerima']);
        $this->assertSame('SP/AVAIL/01', $bku2Row['prefill']['nomor_sp']);
        $this->assertSame('Drs. Kepala Sekolah', $bku2Row['prefill']['pemeriksa_nama']);
        $this->assertSame('SDN Uji SHP Terpadu', $bku2Row['prefill']['nama_satuan_pendidikan']);
        $this->assertSame('Tinta Epson Hitam', $bku2Row['items'][0]['nama']);
        $this->assertSame('Sesuai', $bku2Row['items'][0]['spesifikasi']);
        $this->assertSame('Baik', $bku2Row['items'][0]['kondisi']);
    }

    public function test_pdf_preview_and_spj_template_service_render_clean_official_layout(): void
    {
        $shp = Shp::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_shp' => '005/SHP/III/2026',
            'tanggal_shp' => '2026-03-16',
            'nomor_sp' => 'SP/PDF/001',
            'tanggal_sp' => '2026-03-14',
            'nama_pekerjaan' => 'Pengadaan Kertas & Tinta',
            'alokasi_anggaran' => 'BOSP Reguler',
            'pemeriksa_nama' => 'Drs. Kepala Sekolah',
            'pemeriksa_nip' => '197001012000011001',
            'pemeriksa_jabatan' => 'Kepala Sekolah',
            'nama_satuan_pendidikan' => 'SDN Uji SHP Terpadu',
            'pemeriksa_alamat' => 'Jl. Pendidikan No. 77',
            'pihak_pertama_nama' => 'Pak Budi',
            'pihak_pertama_instansi' => 'CV Sumber Ilmu',
            'rincian_items' => [
                [
                    'nama' => 'Kertas HVS A4',
                    'jumlah' => 4,
                    'satuan' => 'Rim',
                    'spesifikasi' => 'Sesuai',
                    'kondisi' => 'Baik',
                    'bku_id' => $this->bku1->id,
                    'bku_nomor_nota' => 'BPU-SHP-001',
                ],
                [
                    'nama' => 'Tinta Epson Hitam',
                    'jumlah' => 3,
                    'satuan' => 'Botol',
                    'spesifikasi' => 'Original',
                    'kondisi' => 'Baik',
                    'bku_id' => $this->bku2->id,
                    'bku_nomor_nota' => 'BPU-SHP-001',
                ],
            ],
        ]);
        $shp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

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
            ->get(route('shp.preview', $shp->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertNotNull($captured);
        $this->assertSame('pelengkap.shp_pdf', $captured['view']);
        $html = $captured['html'];
        $this->assertStringContainsString('SURAT HASIL PEMERIKSAAN', $html);
        $this->assertStringContainsString('Enam Belas', $html);
        $this->assertStringContainsString('Nama Barang / Jasa', $html);
        $this->assertStringContainsString('Spesifikasi', $html);
        $this->assertStringContainsString('Kondisi', $html);
        $this->assertStringContainsString('PIHAK PERTAMA', $html);
        $this->assertStringContainsString('PIHAK KEDUA', $html);

        // Ensure item table appears BEFORE the signature block
        $tablePos = strpos($html, 'class="item-table"');
        $sigPos = strpos($html, 'class="signature-table"');
        $this->assertNotFalse($tablePos);
        $this->assertNotFalse($sigPos);
        $this->assertLessThan($sigPos, $tablePos);

        // Custom template variables & sample DOCX generation
        $loaded = Shp::with([
            'sekolah',
            'penganggaran.sekolah',
            'bukuKasUmum.uraianDetails',
            'bukuKasUmums.uraianDetails',
        ])->findOrFail($shp->id);

        $templateService = app(SpjTemplateService::class);
        $vars = $templateService->buildDocumentVariables(SpjTemplate::TYPE_SHP, $loaded, 'reguler');
        $this->assertSame('005/SHP/III/2026', $vars['text']['nomor_shp']);
        $this->assertSame('SP/PDF/001', $vars['text']['nomor_sp']);
        $this->assertSame('BPU-SHP-001', $vars['text']['no_bukti']);
        $this->assertCount(2, $vars['items']);
        $this->assertSame('Kertas HVS A4', $vars['items'][0]['item_nama']);
        $this->assertSame('Original', $vars['items'][1]['item_spesifikasi']);

        $samplePath = $templateService->generateSampleDocx(SpjTemplate::TYPE_SHP);
        $this->assertFileExists($samplePath);
        @unlink($samplePath);
    }

    public function test_bap_prioritizes_shp_over_bast_for_pemeriksaan_fields(): void
    {
        $bast = Bast::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_bast' => 'BAST/FALLBACK/01',
            'tanggal_bast' => '2026-03-17',
        ]);
        $bast->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        $shp = Shp::create([
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku1->id,
            'nomor_shp' => 'SHP/PRIO/01',
            'tanggal_shp' => '2026-03-16',
        ]);
        $shp->syncBukuKasUmums([$this->bku1->id, $this->bku2->id]);

        // api.bap.bku-available resolves SHP over BAST even on secondary pivot BKU
        $availRes = $this->actingAs($this->bendahara)
            ->getJson(route('api.bap.bku-available', ['tahun' => '2026']))
            ->assertOk();

        $bku2Row = collect($availRes->json('data'))->firstWhere('id', $this->bku2->id);
        $this->assertSame('SHP/PRIO/01', $bku2Row['prefill']['nomor_pemeriksaan']);
        $this->assertSame('2026-03-16', $bku2Row['prefill']['tanggal_pemeriksaan']);

        // bap.store prioritizes SHP over BAST when nomor_pemeriksaan / tanggal_pemeriksaan omitted
        $this->actingAs($this->bendahara)
            ->postJson(route('bap.store'), [
                'bku_ids' => [$this->bku1->id, $this->bku2->id],
                'nomor_bap' => 'BAP/SHP-PRIO/01',
            ])
            ->assertOk()
            ->assertJsonPath('data.nomor_pemeriksaan', 'SHP/PRIO/01')
            ->assertJsonPath('data.tanggal_pemeriksaan', '2026-03-16');
    }

    public function test_multi_variant_kinerja_bosda_and_rbac_enforcement(): void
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
            'id_transaksi' => 'KIN-SHP-01',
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
            'id_transaksi' => 'KIN-SHP-01',
            'nama_toko' => 'Toko Kinerja',
            'uraian' => 'Belanja Kinerja 2',
            'anggaran' => 500000,
            'dibelanjakan' => 300000,
            'total_transaksi_kotor' => 300000,
        ]);

        $kinRes = $this->actingAs($this->bendahara)
            ->postJson(route('kinerja-shp.store'), [
                'bku_ids' => [$kinBku1->id, $kinBku2->id],
                'nomor_shp' => 'SHP/KIN/001',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $kinShp = KinerjaShp::findOrFail((int) $kinRes->json('data.id'));
        $this->assertSame(
            [$kinBku1->id, $kinBku2->id],
            $kinShp->bukuKasUmums()->pluck('kinerja_buku_kas_umums.id')->all()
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
            'id_transaksi' => 'BOSDA-SHP-01',
            'nama_toko' => 'Toko BOSDA',
            'uraian' => 'Belanja BOSDA 1',
            'anggaran' => 500000,
            'dibelanjakan' => 250000,
            'total_transaksi_kotor' => 250000,
        ]);

        $bosdaRes = $this->actingAs($this->bendahara)
            ->postJson(route('bosda-shp.store'), [
                'bku_ids' => [$bosdaBku1->id],
                'nomor_shp' => 'SHP/BOSDA/001',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bosdaShp = BosdaShp::findOrFail((int) $bosdaRes->json('data.id'));
        $this->assertSame(
            [$bosdaBku1->id],
            $bosdaShp->bukuKasUmums()->pluck('bosda_buku_kas_umums.id')->all()
        );

        // RBAC: kepala_sekolah is read-only on SHP
        $this->actingAs($this->kepalaSekolah)
            ->getJson(route('api.shp.search'))
            ->assertOk();

        $this->actingAs($this->kepalaSekolah)
            ->postJson(route('shp.store'), [
                'bku_ids' => [$this->bku4->id],
                'nomor_shp' => 'SHP/KS/DENY',
            ])
            ->assertStatus(403);

        $this->actingAs($this->kepalaSekolah)
            ->putJson(route('kinerja-shp.update', $kinShp->id), [
                'nomor_shp' => 'SHP/KS/DENY-PUT',
            ])
            ->assertStatus(403);

        $this->actingAs($this->kepalaSekolah)
            ->deleteJson(route('kinerja-shp.destroy', $kinShp->id))
            ->assertStatus(403);
    }
}
