<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Config\VariantConfig;
use App\Models\BosdaBast;
use App\Models\BosdaBukuKasUmum;
use App\Models\BosdaBukuKasUmumUraianDetail;
use App\Models\BosdaKwitansi;
use App\Models\BosdaPenerimaanDana;
use App\Models\BosdaPenganggaran;
use App\Models\BosdaRkas;
use App\Models\BosdaSp2b;
use App\Models\BosdaSpmth;
use App\Models\BosdaSptj;
use App\Models\BosdaSuratPesanan;
use App\Models\KodeKegiatan;
use App\Models\NotificationDismissal;
use App\Models\RekeningBelanja;
use App\Models\Role;
use App\Models\SekolahProfile;
use App\Models\User;
use App\Services\BukuKasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BosdaVariantTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected SekolahProfile $sekolah;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SDN Uji BOSDA',
            'npsn' => '40209999',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SD',
            'kelurahan_desa' => 'Kota Baru',
            'kecamatan' => 'Tengah',
            'kabupaten_kota' => 'Palangka Raya',
            'provinsi' => 'Kalimantan Tengah',
            'alamat' => 'Jl. Pendidikan No. 1',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_bosda',
            'role' => 'bendahara',
        ]);
    }

    private function createBosdaPenganggaran(int $tahun = 2026): BosdaPenganggaran
    {
        return BosdaPenganggaran::create([
            'sekolah_id' => $this->sekolah->id,
            'pagu_anggaran' => 100000000,
            'tahun_anggaran' => $tahun,
            'kepala_sekolah' => 'Drs. Kepala Uji',
            'nip_kepala_sekolah' => '197001012000011001',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'tanggal_sk_kepala_sekolah' => "{$tahun}-01-02",
            'bendahara' => 'Ibu Bendahara Uji',
            'nip_bendahara' => '198001012005012001',
            'sk_bendahara' => 'SK-BD-01/2026',
            'tanggal_sk_bendahara' => "{$tahun}-01-02",
            'komite' => 'Ketua Komite Uji',
            'status_persetujuan' => 'disetujui',
        ]);
    }

    private function createMasterRefs(): array
    {
        $kegiatan = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_BOSDA,
            'kode' => '01.01.01',
            'program' => 'Pengembangan Standar Isi',
            'sub_program' => 'Pelaksanaan Kegiatan',
            'uraian' => 'Kegiatan Uji BOSDA',
        ]);

        $rekening = RekeningBelanja::create([
            'tahun' => 2026,
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja Alat/Bahan Kantor',
            'kategori' => 'Barang dan Jasa',
        ]);

        return [$kegiatan, $rekening];
    }

    public function test_bosda_schema_and_variant_config_registered(): void
    {
        $expectedTables = [
            'bosda_penganggarans',
            'bosda_rkas',
            'bosda_rkas_perubahans',
            'bosda_rekaman_perubahans',
            'bosda_penerimaan_danas',
            'bosda_penarikan_tunais',
            'bosda_setor_tunais',
            'bosda_status_sts_giros',
            'bosda_buku_kas_umums',
            'bosda_buku_kas_umum_uraian_details',
            'bosda_kwitansis',
            'bosda_tanda_terimas',
            'bosda_dokumens',
            'bosda_basts',
            'bosda_surat_pesanans',
            'bosda_spmths',
            'bosda_sptjs',
            'bosda_sp2bs',
            'bosda_lphs',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing expected table: {$table}");
        }

        $this->assertFalse(Schema::hasColumn('bosda_penganggarans', 'skema_pencairan'));
        $this->assertContains(VariantConfig::BOSDA, VariantConfig::VARIANTS);
        $this->assertFalse(VariantConfig::supportsArkas(VariantConfig::BOSDA));
        $this->assertNull(VariantConfig::arkasSumberDanaId(VariantConfig::BOSDA));
        $this->assertSame(['BOS Daerah Tahap 1', 'BOS Daerah Tahap 2'], VariantConfig::sumberDanaOptions(VariantConfig::BOSDA));
        $this->assertNull(VariantConfig::sumberDanaTahap1(VariantConfig::BOSDA));
        $this->assertSame('BOS Daerah Tahap 2', VariantConfig::sumberDanaTahap2(VariantConfig::BOSDA));
        $this->assertFalse(VariantConfig::isInitialCarryoverStage(VariantConfig::BOSDA, 'BOS Daerah Tahap 1'));
        $this->assertSame('bosda_rkas_id', VariantConfig::uraianDetailRkasFk(VariantConfig::BOSDA, true));
        $this->assertNull(VariantConfig::getModelClass('rkas_perubahan', VariantConfig::BOSDA));
        $this->assertNull(VariantConfig::getModelClass('rekaman_perubahan', VariantConfig::BOSDA));
        $this->assertFalse(VariantConfig::supportsRkasPerubahan(VariantConfig::BOSDA));
        $this->assertFalse(VariantConfig::requiresTahap2ForSemester2(VariantConfig::BOSDA));
        $this->assertFalse(VariantConfig::enforcesHalfYearSplit(VariantConfig::BOSDA));
        $this->assertTrue(VariantConfig::usesDynamicTahapDateCutoff(VariantConfig::BOSDA));
    }

    public function test_rbac_protects_bosda_prefixed_routes(): void
    {
        Role::create([
            'slug' => 'staf_terbatas',
            'name' => 'Staf Terbatas',
            'is_system' => false,
            'permissions' => [
                'modules' => [
                    'penganggaran' => PermissionCatalog::LEVEL_NONE,
                    'penatausahaan' => PermissionCatalog::LEVEL_NONE,
                ],
                'abilities' => [],
            ],
        ]);
        $restrictedUser = User::factory()->create([
            'role' => 'staf_terbatas',
        ]);

        $this->actingAs($restrictedUser)->get(route('bosda-penganggaran.index'))->assertForbidden();
        $this->actingAs($restrictedUser)->get(route('bosda-penatausahaan.index'))->assertForbidden();

        $this->actingAs($this->bendahara)->get(route('bosda-penganggaran.index'))->assertOk();
        $this->actingAs($this->bendahara)->get(route('bosda-penatausahaan.index'))->assertOk();
    }

    public function test_all_arkas_endpoints_return_422_for_bosda_variant(): void
    {
        $penganggaran = $this->createBosdaPenganggaran(2026);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-penganggaran.check-arkas', ['tahun' => 2026]))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-rkas.check-arkas', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-rkas.pull-arkas', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-rkas-perubahan.check-arkas', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-rkas-perubahan.pull-arkas', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-penerimaan-dana.check-arkas', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-penatausahaan.check-arkas-bku', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-penatausahaan.pull-arkas-bku', $penganggaran->id))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-bku.check-arkas', [$penganggaran->id, 'januari']))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-bku.pull-arkas', [$penganggaran->id, 'januari']))
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-arkas-tools.ai-diagnose'), ['tahun' => 2026])
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-arkas-tools.ai-diagnose-context'), ['tahun' => 2026])
            ->assertStatus(422);
    }

    public function test_dua_tahap_workflow_saldo_awal_lock_bku_pelengkap_and_laporan(): void
    {
        $penganggaran = $this->createBosdaPenganggaran(2026);
        [$kegiatan, $rekening] = $this->createMasterRefs();

        // 1. Tahap 1 BOSDA tidak membawa Saldo Awal / SiLPA carryover (nilai saldo_awal diabaikan / null)
        $this->actingAs($this->bendahara)
            ->from(route('bosda-penatausahaan.index'))
            ->post(route('bosda-penerimaan-dana.store'), [
                'penganggaran_id' => $penganggaran->id,
                'sumber_dana' => 'BOS Daerah Tahap 1',
                'tanggal_terima' => '2026-01-15',
                'jumlah_dana' => 50000000,
                'saldo_awal' => 2500000,
                'tanggal_saldo_awal' => '2026-01-02',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bosda_penerimaan_danas', [
            'bosda_penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 1',
            'saldo_awal' => null,
            'tanggal_saldo_awal' => null,
        ]);

        $this->assertSame(
            50000000.0,
            (float) (new BukuKasService(VariantConfig::BOSDA))->hitungTotalDanaTersedia($penganggaran->id)
        );

        // 2. Opsi Triwulan ditolak pada Penerimaan Dana BOSDA
        $this->actingAs($this->bendahara)
            ->from(route('bosda-penatausahaan.index'))
            ->post(route('bosda-penerimaan-dana.store'), [
                'penganggaran_id' => $penganggaran->id,
                'sumber_dana' => 'BOS Daerah Triwulan 1',
                'tanggal_terima' => '2026-02-01',
                'jumlah_dana' => 25000000,
            ])
            ->assertSessionHasErrors('sumber_dana');

        // 3. Saldo Awal pada Tahap 2 diabaikan / dikosongkan (carryover hanya Tahap 1)
        $this->actingAs($this->bendahara)
            ->from(route('bosda-penatausahaan.index'))
            ->post(route('bosda-penerimaan-dana.store'), [
                'penganggaran_id' => $penganggaran->id,
                'sumber_dana' => 'BOS Daerah Tahap 2',
                'tanggal_terima' => '2026-07-15',
                'jumlah_dana' => 50000000,
                'saldo_awal' => 1000000,
                'tanggal_saldo_awal' => '2026-07-01',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bosda_penerimaan_danas', [
            'bosda_penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 2',
            'saldo_awal' => null,
        ]);

        // 4. RKAS + BKU Januari
        $rkas = BosdaRkas::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Pembelian Kertas A4',
            'bulan' => 'Januari',
            'jumlah' => 10,
            'satuan' => 'Rim',
            'harga_satuan' => 60000,
        ]);

        $this->actingAs($this->bendahara)
            ->from(route('bosda-penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'januari']))
            ->post(route('bosda-bku.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'kode_kegiatan_id' => [$kegiatan->id],
                'kode_rekening_id' => [$rekening->id],
                'tanggal_nota' => '2026-01-20',
                'jenis_transaksi' => 'non-tunai',
                'nomor_nota' => 'BPU-001',
                'nama_toko' => 'Toko ATK Sejahtera',
                'nama_penerima_pembayaran' => null,
                'alamat_toko' => 'Jl. Ahmad Yani No. 10',
                'npwp' => '01.234.567.8-901.000',
                'uraian_opsional' => null,
                'bulan' => 'Januari',
                'uraian_items' => [[
                    'id' => $rkas->id,
                    'uraian_text' => 'Pembelian Kertas A4',
                    'satuan' => 'Rim',
                    'jumlah_belanja' => 300000,
                    'volume' => 5,
                    'harga_satuan' => 60000,
                    'kegiatan_id' => $kegiatan->id,
                    'rekening_id' => $rekening->id,
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $bku = BosdaBukuKasUmum::where('bosda_penganggaran_id', $penganggaran->id)->firstOrFail();
        $detail = BosdaBukuKasUmumUraianDetail::where('bosda_buku_kas_umum_id', $bku->id)->firstOrFail();

        // 5. Kwitansi, BAST, Surat Pesanan
        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-kwitansi.store'), [
                'bosda_buku_kas_umum_id' => $bku->id,
                'bosda_bku_uraian_detail_id' => $detail->id,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertEquals(1, BosdaKwitansi::where('bosda_buku_kas_umum_id', $bku->id)->count());

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-bast.store'), [
                'bosda_buku_kas_umum_id' => $bku->id,
                'nomor_bast' => 'BAST-BOSDA-01/2026',
                'tanggal_bast' => '2026-01-21',
                'pihak_pertama_nama' => 'Ibu Bendahara Uji',
                'pihak_kedua_nama' => 'Toko ATK Sejahtera',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertEquals(1, BosdaBast::where('bosda_buku_kas_umum_id', $bku->id)->count());

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-surat-pesanan.store'), [
                'bosda_buku_kas_umum_id' => $bku->id,
                'nomor_sp' => 'SP-BOSDA-01/2026',
                'tanggal_sp' => '2026-01-19',
                'pihak_kesatu_nama' => 'Drs. Kepala Uji',
                'pihak_kedua_nama_perusahaan' => 'Toko ATK Sejahtera',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
        $sp = BosdaSuratPesanan::where('bosda_buku_kas_umum_id', $bku->id)->firstOrFail();
        $this->assertStringContainsString('BOS Daerah', (string) $sp->sumber_dana);

        // 6. Laporan Tahap 1 (SPMTH, SPTJ, SP2B)
        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.spmth.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'nomor_surat' => 'SPMTH-BOSDA-T1/2026',
                'tahap' => '1',
                'realisasi_lalu' => 0,
                'realisasi_ini' => 300000,
                'sisa' => 99700000,
                'tanggal_spmth' => '2026-06-30',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertEquals(1, BosdaSpmth::where('bosda_penganggaran_id', $penganggaran->id)->count());

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.sptj.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'nomor_sptj' => 'SPTJ-BOSDA-T1/2026',
                'tanggal_sptj' => '2026-06-30',
                'tahap' => '1',
                'tahap_satu' => 50000000,
                'tahap_dua' => 0,
                'jenis_belanja_pegawai' => 0,
                'jenis_belanja_barang_jasa' => 300000,
                'jenis_belanja_modal' => 0,
                'sisa_kas_tunai' => 0,
                'sisa_dana_di_bank' => 49700000,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertEquals(1, BosdaSptj::where('bosda_penganggaran_id', $penganggaran->id)->count());

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.sp2b.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'nomor_sp2b' => 'SP2B-BOSDA-T1/2026',
                'tanggal_sp2b' => '2026-06-30',
                'jenis_periode' => 'tahap',
                'tahap' => '1',
                'saldo_awal' => 0,
                'pendapatan' => 50000000,
                'belanja' => 300000,
                'belanja_pegawai' => 0,
                'belanja_barang_jasa' => 300000,
                'belanja_modal' => 0,
                'belanja_modal_peralatan_mesin' => 0,
                'belanja_modal_aset_tetap_lainnya' => 0,
                'belanja_modal_tanah_bangunan' => 0,
                'saldo_akhir' => 49700000,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertEquals(1, BosdaSp2b::where('bosda_penganggaran_id', $penganggaran->id)->count());

        // 7. Nilai Triwulan ('tw1') ditolak dengan HTTP 422 pada Laporan BOSDA
        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.spmth.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'nomor_surat' => 'SPMTH-TW1-INVALID',
                'tahap' => 'tw1',
                'realisasi_lalu' => 0,
                'realisasi_ini' => 0,
                'sisa' => 100000000,
                'tanggal_spmth' => '2026-03-31',
            ])
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.sptj.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'nomor_sptj' => 'SPTJ-TW1-INVALID',
                'tanggal_sptj' => '2026-03-31',
                'tahap' => 'tw1',
                'tahap_satu' => 0,
                'tahap_dua' => 0,
                'jenis_belanja_pegawai' => 0,
                'jenis_belanja_barang_jasa' => 0,
                'jenis_belanja_modal' => 0,
                'sisa_kas_tunai' => 0,
                'sisa_dana_di_bank' => 0,
            ])
            ->assertStatus(422);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-api.sp2b.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'nomor_sp2b' => 'SP2B-TW1-INVALID',
                'tanggal_sp2b' => '2026-03-31',
                'jenis_periode' => 'tahap',
                'tahap' => 'tw1',
                'saldo_awal' => 0,
                'pendapatan' => 0,
                'belanja' => 0,
                'belanja_pegawai' => 0,
                'belanja_barang_jasa' => 0,
                'belanja_modal' => 0,
                'belanja_modal_peralatan_mesin' => 0,
                'belanja_modal_aset_tetap_lainnya' => 0,
                'belanja_modal_tanah_bangunan' => 0,
                'saldo_akhir' => 0,
            ])
            ->assertStatus(422);
    }

    public function test_shared_kode_kegiatan_notification_dismissal_and_public_transparansi(): void
    {
        $reg = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_REGULER,
            'kode' => '01.01.01',
            'program' => 'Prog A',
            'sub_program' => 'Sub A',
            'uraian' => 'Reguler Item',
        ]);
        $kin = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_KINERJA,
            'kode' => '01.01.02',
            'program' => 'Prog B',
            'sub_program' => 'Sub B',
            'uraian' => 'Kinerja Only Item',
        ]);
        $bosda = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_BOSDA,
            'kode' => '01.01.03',
            'program' => 'Prog C',
            'sub_program' => 'Sub C',
            'uraian' => 'BOSDA Item',
        ]);
        $semua = KodeKegiatan::create([
            'tahun' => 2026,
            'sumber_dana' => KodeKegiatan::SUMBER_SEMUA,
            'kode' => '01.01.04',
            'program' => 'Prog D',
            'sub_program' => 'Sub D',
            'uraian' => 'Semua Item',
        ]);

        $bosdaIds = KodeKegiatan::forVariant(VariantConfig::BOSDA)->pluck('id')->all();
        $this->assertContains($reg->id, $bosdaIds);
        $this->assertContains($bosda->id, $bosdaIds);
        $this->assertContains($semua->id, $bosdaIds);
        $this->assertNotContains($kin->id, $bosdaIds);

        // Smart notification dismissal menerima format bosda
        $this->actingAs($this->bendahara)
            ->postJson(route('api.notifications.read'), [
                'notification_key' => 'setor_pajak:bosda:2026:1',
            ])
            ->assertOk()
            ->assertJson(['updated' => true]);

        $this->assertTrue(
            NotificationDismissal::query()
                ->where('user_id', $this->bendahara->id)
                ->where('notification_key', 'setor_pajak:bosda:2026:1')
                ->exists()
        );

        // Public Transparansi mendukung bosda
        $this->createBosdaPenganggaran(2026);
        $this->withoutVite();

        $this->get(route('transparansi.index'))
            ->assertOk();

        $this->getJson(route('api.public.transparansi.data', ['variant' => VariantConfig::BOSDA]))
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    public function test_bosda_disables_rkas_perubahan_and_copies_previous_year_rkas_awal(): void
    {
        $prevPenganggaran = $this->createBosdaPenganggaran(2025);
        $currPenganggaran = $this->createBosdaPenganggaran(2026);
        [$kegiatan, $rekening] = $this->createMasterRefs();

        BosdaRkas::create([
            'bosda_penganggaran_id' => $prevPenganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas HVS BOSDA 2025',
            'bulan' => 'Agustus',
            'jumlah' => 4,
            'satuan' => 'Rim',
            'harga_satuan' => 65000,
        ]);

        $this->withoutVite();

        // Akses halaman RKAS Perubahan diblokir (404)
        $this->actingAs($this->bendahara)
            ->get(route('bosda-rkas-perubahan.index', $currPenganggaran->id))
            ->assertNotFound();

        // Penganggaran index mengirim supports_rkas_perubahan = false
        $this->actingAs($this->bendahara)
            ->get(route('bosda-penganggaran.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('supports_rkas_perubahan', false)
            );

        // RKAS index mengirim supports_rkas_perubahan = false & enforces_half_year_split = false
        $this->actingAs($this->bendahara)
            ->get(route('bosda-rkas.index', $currPenganggaran->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('anggaran.supports_rkas_perubahan', false)
                ->where('anggaran.enforces_half_year_split', false)
            );

        // Salin dari tahun lalu memakai bosda_rkas tahun sebelumnya
        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-rkas.check-previous-perubahan'), ['tahun' => 2026])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'has_previous_perubahan' => true,
                'source_type' => 'rkas_awal',
            ]);

        $this->actingAs($this->bendahara)
            ->postJson(route('bosda-rkas.copy-previous-perubahan'), ['tahun_anggaran' => 2026])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'source_type' => 'rkas_awal',
                'copied_count' => 1,
            ]);

        $this->assertDatabaseHas('bosda_rkas', [
            'bosda_penganggaran_id' => $currPenganggaran->id,
            'uraian' => 'Kertas HVS BOSDA 2025',
            'bulan' => 'Agustus',
        ]);
    }

    public function test_bosda_tahap1_cair_agustus_allows_sequential_bku_and_jul_des_without_tahap2(): void
    {
        $penganggaran = $this->createBosdaPenganggaran(2026);
        [$kegiatan, $rekening] = $this->createMasterRefs();

        BosdaPenerimaanDana::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 1',
            'tanggal_terima' => '2026-08-10',
            'jumlah_dana' => 50000000,
        ]);

        // Status bulan tetap berurutan mulai Januari; has_tahap_2 = true meski Tahap 2 belum cair
        $this->withoutVite();
        $this->actingAs($this->bendahara)
            ->get(route('bosda-penatausahaan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('requiresTahap2ForSemester2', false)
                ->where('penganggaranList.0.has_tahap_2', true)
                ->where('penganggaranList.0.has_tahap_2_record', false)
                ->where('statusPerTahun.2026.Januari', 'empty')
                ->where('statusPerTahun.2026.Agustus', 'disabled')
            );

        // Tutup BKU nihil Januari..Juli
        foreach (range(1, 7) as $monthNum) {
            BosdaBukuKasUmum::create([
                'bosda_penganggaran_id' => $penganggaran->id,
                'tanggal_transaksi' => sprintf('2026-%02d-28', $monthNum),
                'jenis_transaksi' => 'non-tunai',
                'uraian' => 'Bunga Bank Nihil',
                'is_bunga_record' => true,
                'bunga_bank' => 0,
                'pajak_bunga_bank' => 0,
                'tanggal_tutup' => sprintf('2026-%02d-28', $monthNum),
            ]);
        }

        // Anggarkan 1 item di Februari (Semester 1) dan 1 item di Agustus (Semester 2)
        $rkasFeb = BosdaRkas::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Kertas Rencana Februari',
            'bulan' => 'Februari',
            'jumlah' => 5,
            'satuan' => 'Rim',
            'harga_satuan' => 100000,
        ]);

        $rkasAgu = BosdaRkas::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Tinta Rencana Agustus',
            'bulan' => 'Agustus',
            'jumlah' => 4,
            'satuan' => 'Botol',
            'harga_satuan' => 125000,
        ]);

        // Dropdown BKU Agustus memuat item Februari sekaligus Agustus
        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.bku.uraian', [
                'kegiatan_id' => $kegiatan->id,
                'rekeningId' => $rekening->id,
                'bulan' => 'Agustus',
                'tahun' => 2026,
            ]))
            ->assertOk()
            ->assertJsonFragment(['id' => $rkasFeb->id])
            ->assertJsonFragment(['id' => $rkasAgu->id]);

        // Belanja di Agustus tetap terhubung ke bosda_rkas_id (bukan bosda_rkas_perubahan_id)
        $this->actingAs($this->bendahara)
            ->from(route('bosda-penatausahaan.bku', ['tahun' => 2026, 'bulan' => 'agustus']))
            ->post(route('bosda-bku.store'), [
                'bosda_penganggaran_id' => $penganggaran->id,
                'kode_kegiatan_id' => [$kegiatan->id],
                'kode_rekening_id' => [$rekening->id],
                'tanggal_nota' => '2026-08-20',
                'jenis_transaksi' => 'non-tunai',
                'nomor_nota' => 'BPU-AGU-001',
                'nama_toko' => 'Toko Agustus',
                'nama_penerima_pembayaran' => null,
                'alamat_toko' => 'Jl. Merdeka',
                'npwp' => '01.234.567.8-901.000',
                'uraian_opsional' => null,
                'bulan' => 'Agustus',
                'uraian_items' => [[
                    'id' => $rkasFeb->id,
                    'uraian_text' => 'Kertas Rencana Februari',
                    'satuan' => 'Rim',
                    'jumlah_belanja' => 500000,
                    'volume' => 5,
                    'harga_satuan' => 100000,
                    'kegiatan_id' => $kegiatan->id,
                    'rekening_id' => $rekening->id,
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bosda_buku_kas_umum_uraian_details', [
            'bosda_rkas_id' => $rkasFeb->id,
            'bosda_rkas_perubahan_id' => null,
            'volume' => 5,
        ]);
    }

    public function test_bosda_laporan_calculate_uses_dynamic_tahap2_date_cutoff(): void
    {
        $penganggaran = $this->createBosdaPenganggaran(2026);
        [$kegiatan, $rekening] = $this->createMasterRefs();

        BosdaRkas::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'kode_id' => $kegiatan->id,
            'kode_rekening_id' => $rekening->id,
            'uraian' => 'Operasional BOSDA',
            'bulan' => 'Agustus',
            'jumlah' => 20,
            'satuan' => 'Paket',
            'harga_satuan' => 100000,
        ]);

        // Skenario A: Tahap 1 cair 10 Agustus, belanja 20 Agustus Rp 1.000.000, Tahap 2 belum cair
        BosdaPenerimaanDana::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 1',
            'tanggal_terima' => '2026-08-10',
            'jumlah_dana' => 50000000,
        ]);

        BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'tanggal_transaksi' => '2026-08-20',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-01',
            'uraian' => 'Belanja Tahap 1 di Agustus',
            'total_transaksi_kotor' => 1000000,
            'dibelanjakan' => 1000000,
            'is_bunga_record' => false,
        ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.spmth.calculate', ['tahun_anggaran' => 2026, 'tahap' => '1']))
            ->assertOk()
            ->assertJson(['realisasi_lalu' => 0, 'realisasi_ini' => 1000000]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.spmth.calculate', ['tahun_anggaran' => 2026, 'tahap' => '2']))
            ->assertOk()
            ->assertJson(['realisasi_lalu' => 1000000, 'realisasi_ini' => 0]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.sptj.calculate', ['tahun_anggaran' => 2026, 'tahap' => '1']))
            ->assertOk()
            ->assertJson([
                'tahap_satu' => 50000000,
                'tahap_dua' => 0,
                'jenis_belanja_barang_jasa' => 1000000,
                'sisa_dana_di_bank' => 49000000,
            ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'tahap',
                'tahap' => '1',
            ]))
            ->assertOk()
            ->assertJson([
                'saldo_awal' => 0,
                'pendapatan' => 50000000,
                'belanja' => 1000000,
                'saldo_akhir' => 49000000,
            ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.lph.calculate', ['tahun_anggaran' => 2026, 'semester' => '1']))
            ->assertOk()
            ->assertJson([
                'penerimaan_anggaran' => 50000000,
                'penerimaan_realisasi' => 1000000,
                'belanja_operasi_anggaran' => 2000000,
                'belanja_operasi_realisasi' => 1000000,
            ]);

        // Skenario B: Tahap 2 cair 10 November Rp 30.000.000, belanja kedua 20 November Rp 500.000
        BosdaPenerimaanDana::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'sumber_dana' => 'BOS Daerah Tahap 2',
            'tanggal_terima' => '2026-11-10',
            'jumlah_dana' => 30000000,
        ]);

        BosdaBukuKasUmum::create([
            'bosda_penganggaran_id' => $penganggaran->id,
            'kode_kegiatan_id' => $kegiatan->id,
            'rekening_belanja_id' => $rekening->id,
            'tanggal_transaksi' => '2026-11-20',
            'jenis_transaksi' => 'non-tunai',
            'id_transaksi' => 'BPU-02',
            'uraian' => 'Belanja Tahap 2 di November',
            'total_transaksi_kotor' => 500000,
            'dibelanjakan' => 500000,
            'is_bunga_record' => false,
        ]);

        // SPTJ Tahap 1 tetap hanya sampai 9 November (tidak bocor penerimaan 10 Nov)
        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.sptj.calculate', ['tahun_anggaran' => 2026, 'tahap' => '1']))
            ->assertOk()
            ->assertJson([
                'jenis_belanja_barang_jasa' => 1000000,
                'sisa_dana_di_bank' => 49000000,
            ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.spmth.calculate', ['tahun_anggaran' => 2026, 'tahap' => '2']))
            ->assertOk()
            ->assertJson([
                'realisasi_lalu' => 1000000,
                'realisasi_ini' => 500000,
            ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.sp2b.calculate', [
                'tahun_anggaran' => 2026,
                'jenis_periode' => 'tahap',
                'tahap' => '2',
            ]))
            ->assertOk()
            ->assertJson([
                'saldo_awal' => 49000000,
                'pendapatan' => 30000000,
                'belanja' => 500000,
                'saldo_akhir' => 78500000,
            ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('bosda-api.lph.calculate', ['tahun_anggaran' => 2026, 'semester' => '2']))
            ->assertOk()
            ->assertJson([
                'penerimaan_anggaran' => 79000000,
                'penerimaan_realisasi' => 500000,
                'belanja_operasi_realisasi' => 500000,
            ]);
    }
}
