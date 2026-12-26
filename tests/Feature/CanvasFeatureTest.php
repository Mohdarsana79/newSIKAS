<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\BosdaPenganggaran;
use App\Models\BosdaRkas;
use App\Models\BukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KinerjaRkas;
use App\Models\KodeKegiatan;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RefPtk;
use App\Models\RekeningBelanja;
use App\Models\Rkas;
use App\Models\RkasPerubahan;
use App\Models\Role;
use App\Models\SarprasBarang;
use App\Models\SarprasRuangan;
use App\Models\SekolahProfile;
use App\Models\Sp2b;
use App\Models\Spmth;
use App\Models\Sptj;
use App\Models\Sts;
use App\Models\User;
use App\Services\Canvas\CanvasDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanvasFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $bendahara;

    private User $kepsek;

    private Penganggaran $pengReguler;

    protected function setUp(): void
    {
        parent::setUp();

        SekolahProfile::create([
            'nama_sekolah' => 'SMP Negeri 1 Canvas',
            'npsn' => '60728888',
            'status_sekolah' => 'Negeri',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Soni',
            'kecamatan' => 'Dampal Selatan',
            'kabupaten_kota' => 'Tolitoli',
            'provinsi' => 'Sulawesi Tengah',
            'alamat' => 'Jl. Merdeka No. 1',
        ]);

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_canvas',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_canvas',
            'role' => 'kepala_sekolah',
        ]);

        $kegOperasi = KodeKegiatan::create([
            'kode' => '03.03.01',
            'program' => 'Pengembangan Standar Proses',
            'sub_program' => 'Pelaksanaan Pembelajaran',
            'uraian' => 'Pembelajaran Kontekstual',
            'tahun' => 2026,
        ]);

        $kegPegawai = KodeKegiatan::create([
            'kode' => '07.12.01',
            'program' => 'Pengembangan Standar Pembiayaan',
            'sub_program' => 'Pembayaran Honor',
            'uraian' => 'Pembayaran Honor Guru',
            'tahun' => 2026,
        ]);

        $rekBarang = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.01.01.0024',
            'rincian_objek' => 'Belanja ATK',
            'kategori' => 'Belanja Barang dan Jasa',
            'tahun' => 2026,
        ]);

        $rekHonor = RekeningBelanja::create([
            'kode_rekening' => '5.1.02.02.01.0013',
            'rincian_objek' => 'Belanja Jasa Tenaga Pendidikan',
            'kategori' => 'Belanja Barang dan Jasa',
            'tahun' => 2026,
        ]);

        $rekModal = RekeningBelanja::create([
            'kode_rekening' => '5.2.02.10.01.0002',
            'rincian_objek' => 'Belanja Modal Laptop',
            'kategori' => 'Belanja Modal',
            'tahun' => 2026,
        ]);

        $this->pengReguler = Penganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 50000000,
            'kepala_sekolah' => 'Kepala Sekolah Canvas',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'nip_kepala_sekolah' => '197001011995011001',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Canvas',
            'sk_bendahara' => 'SK-BD-01',
            'nip_bendahara' => '198001012005012002',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite Canvas',
        ]);

        PenerimaanDana::create([
            'penganggaran_id' => $this->pengReguler->id,
            'sumber_dana' => 'BOSP Reguler Tahap 1',
            'jumlah_dana' => 25000000,
            'tanggal_terima' => '2026-01-15',
            'saldo_awal' => 1000000,
        ]);

        Rkas::create([
            'penganggaran_id' => $this->pengReguler->id,
            'kode_id' => $kegOperasi->id,
            'kode_rekening_id' => $rekBarang->id,
            'uraian' => 'Kertas HVS A4',
            'bulan' => 'Januari',
            'jumlah' => 10,
            'satuan' => 'Rim',
            'harga_satuan' => 60000,
            'nama_penerima' => 'Toko ATK Jaya',
            'nomor_rekening' => '1234567890',
            'bank' => 'BPD',
        ]);

        Rkas::create([
            'penganggaran_id' => $this->pengReguler->id,
            'kode_id' => $kegPegawai->id,
            'kode_rekening_id' => $rekHonor->id,
            'uraian' => 'Honor Guru Honorer',
            'bulan' => 'Januari',
            'jumlah' => 1,
            'satuan' => 'OB',
            'harga_satuan' => 1500000,
            'nama_penerima' => 'Guru Satu',
            'nomor_rekening' => '9876543210',
            'bank' => 'BPD',
            'pot_pph21' => 0,
        ]);

        RkasPerubahan::create([
            'penganggaran_id' => $this->pengReguler->id,
            'kode_id' => $kegOperasi->id,
            'kode_rekening_id' => $rekModal->id,
            'uraian' => 'Laptop Operasional',
            'bulan' => 'Juli',
            'jumlah' => 1,
            'satuan' => 'Unit',
            'harga_satuan' => 10000000,
            'nama_penerima' => 'CV Tech',
            'nomor_rekening' => '555666777',
            'bank' => 'BRI',
        ]);

        BukuKasUmum::create([
            'penganggaran_id' => $this->pengReguler->id,
            'tanggal_transaksi' => '2026-01-20',
            'kode_kegiatan_id' => $kegOperasi->id,
            'rekening_belanja_id' => $rekBarang->id,
            'uraian' => 'Pembelian Kertas HVS A4',
            'jenis_transaksi' => 'non-tunai',
            'dibelanjakan' => 600000,
            'total_transaksi_kotor' => 600000,
            'pajak' => 'PPN',
            'total_pajak' => 66000,
            'nama_toko' => 'Toko ATK Jaya',
            'ntpn' => 'NTPN123456',
            'tanggal_lapor' => '2026-02-10',
        ]);

        // Kinerja & BOSDA data for multi-variant / 'all' checks
        $pengKin = KinerjaPenganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 20000000,
            'kepala_sekolah' => 'Kepala Sekolah Canvas',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'nip_kepala_sekolah' => '197001011995011001',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Canvas',
            'sk_bendahara' => 'SK-BD-01',
            'nip_bendahara' => '198001012005012002',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite Canvas',
        ]);

        KinerjaRkas::create([
            'kinerja_penganggaran_id' => $pengKin->id,
            'kode_id' => $kegOperasi->id,
            'kode_rekening_id' => $rekBarang->id,
            'uraian' => 'Buku Pengayaan',
            'bulan' => 'Februari',
            'jumlah' => 10,
            'satuan' => 'Eksemplar',
            'harga_satuan' => 100000,
        ]);

        $pengBosda = BosdaPenganggaran::create([
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 10000000,
            'kepala_sekolah' => 'Kepala Sekolah Canvas',
            'sk_kepala_sekolah' => 'SK-KS-01',
            'nip_kepala_sekolah' => '197001011995011001',
            'tanggal_sk_kepala_sekolah' => '2026-01-02',
            'bendahara' => 'Bendahara Canvas',
            'sk_bendahara' => 'SK-BD-01',
            'nip_bendahara' => '198001012005012002',
            'tanggal_sk_bendahara' => '2026-01-02',
            'komite' => 'Ketua Komite Canvas',
        ]);

        BosdaRkas::create([
            'bosda_penganggaran_id' => $pengBosda->id,
            'kode_id' => $kegOperasi->id,
            'kode_rekening_id' => $rekBarang->id,
            'uraian' => 'Belanja BOSDA Spidol',
            'bulan' => 'Maret',
            'jumlah' => 5,
            'satuan' => 'Pack',
            'harga_satuan' => 50000,
        ]);
    }

    public function test_rbac_access_for_bendahara_kepsek_and_restricted_role(): void
    {
        $this->actingAs($this->bendahara)->get(route('canvas.index'))->assertOk();
        $this->actingAs($this->kepsek)->get(route('canvas.index'))->assertOk();
        $this->actingAs($this->kepsek)
            ->getJson(route('canvas.block', ['blockKey' => 'ringkasan_eksekutif', 'year' => 2026]))
            ->assertOk()
            ->assertJsonPath('success', true);

        $role = Role::create([
            'slug' => 'operator_tanpa_canvas',
            'name' => 'Operator Tanpa Canvas',
            'is_system' => false,
            'permissions' => [
                'modules' => ['canvas' => PermissionCatalog::LEVEL_NONE, 'dashboard' => PermissionCatalog::LEVEL_READ],
                'abilities' => [],
            ],
        ]);

        $restrictedUser = User::factory()->create([
            'username' => 'restricted_canvas',
            'role' => $role->slug,
        ]);

        $this->actingAs($restrictedUser)->get(route('canvas.index'))->assertForbidden();
        $this->actingAs($restrictedUser)
            ->getJson(route('canvas.block', ['blockKey' => 'ringkasan_eksekutif']))
            ->assertForbidden();
    }

    public function test_unknown_block_returns_404(): void
    {
        $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', ['blockKey' => 'blok_tidak_ada']))
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_all_37_blocks_return_valid_json_across_variants_and_modes(): void
    {
        $this->assertCount(37, CanvasDataService::VALID_BLOCKS);

        foreach (CanvasDataService::VALID_BLOCKS as $blockKey) {
            $res = $this->actingAs($this->bendahara)
                ->getJson(route('canvas.block', [
                    'blockKey' => $blockKey,
                    'year' => 2026,
                    'variant' => 'reguler',
                    'rkas_mode' => 'awal',
                ]))
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('block_key', $blockKey);

            $this->assertIsBool($res->json('empty'));
        }

        // Cross-variant 'all' & 'bosda' & 'kinerja' & 'perubahan'
        foreach (['kinerja', 'bosda', 'all'] as $variant) {
            $this->actingAs($this->bendahara)
                ->getJson(route('canvas.block', [
                    'blockKey' => 'rka_tahapan',
                    'year' => 2026,
                    'variant' => $variant,
                    'rkas_mode' => 'awal',
                ]))
                ->assertOk()
                ->assertJsonPath('empty', false);

            $this->actingAs($this->bendahara)
                ->getJson(route('canvas.block', [
                    'blockKey' => 'detail_pembayaran',
                    'year' => 2026,
                    'variant' => $variant,
                    'rkas_mode' => 'perubahan',
                ]))
                ->assertOk()
                ->assertJsonPath('success', true);
        }

        // Verify per-slide RKA Tahapan options: source, format, program_code filter & uraian_mode
        $tahapanProg03 = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_tahapan',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'awal',
                'tahapan_format' => 'tahapan_v1',
                'program_code' => '03',
                'uraian_mode' => 'arkas',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.tahapan_format', 'tahapan_v1')
            ->assertJsonPath('data.program_code', '03')
            ->assertJsonPath('data.summary.program_count', 1);
        $this->assertGreaterThanOrEqual(2, count($tahapanProg03->json('data.program_options')));

        $tahapanPerubahanCmp = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_tahapan',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'perubahan',
                'tahapan_format' => 'tahapan',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.is_comparison', true)
            ->assertJsonPath('data.rkas_source_used', 'perubahan');
        $this->assertSame(10000000, $tahapanPerubahanCmp->json('data.summary.total_all'));

        // Verify rka_rekap matches official 5.1.01 Pegawai classification + per_tahap summary
        $rekap = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_rekap',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'awal',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false);
        $this->assertSame(1500000, $rekap->json('data.summary.belanja_pegawai'));
        $this->assertSame(600000, $rekap->json('data.summary.belanja_barang_jasa'));
        $this->assertCount(3, $rekap->json('data.per_tahap'));

        // Verify compliance Juknis metrics on grafik_anggaran
        $grafik = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'grafik_anggaran',
                'year' => 2026,
                'variant' => 'reguler',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false);
        $this->assertArrayHasKey('buku', $grafik->json('data.compliance'));
        $this->assertArrayHasKey('honor', $grafik->json('data.compliance'));
        $this->assertArrayHasKey('pemeliharaan', $grafik->json('data.compliance'));
    }

    public function test_graceful_empty_states_and_sarpras_block_with_data(): void
    {
        // BOSDA has no RKAS Perubahan -> graceful 200 empty: true
        $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_tahapan_v2',
                'year' => 2026,
                'variant' => 'bosda',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', true)
            ->assertJsonPath('message', 'Belum tersedia data RKAS Perubahan untuk tahun dan sumber dana ini.');

        // PBD not created -> graceful 200 empty: true
        $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', ['blockKey' => 'ringkasan_pbd', 'year' => 2026]))
            ->assertOk()
            ->assertJsonPath('empty', true);

        // Sarpras with real row -> empty: false
        $ruang = SarprasRuangan::create([
            'kode_ruangan' => 'KLS-01',
            'nama_ruangan' => 'Kelas VII A',
            'jenis_ruangan' => 'kelas',
            'kondisi_ruangan' => 'baik',
        ]);
        SarprasBarang::create([
            'ruangan_id' => $ruang->id,
            'kode_barang' => 'INV-B-001',
            'kategori_kib' => 'kib_b',
            'tracking_mode' => 'batch',
            'nama_barang' => 'Meja Siswa',
            'tahun_perolehan' => 2026,
            'asal_perolehan' => 'bosp_reguler',
            'harga_satuan' => 300000,
            'jumlah_baik' => 10,
            'jumlah_rusak_ringan' => 0,
            'jumlah_rusak_berat' => 2,
        ]);

        $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', ['blockKey' => 'ringkasan_sarpras', 'year' => 2026]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.summary.total_ruangan', 1)
            ->assertJsonPath('data.summary.total_unit', 12);

        // SP2B, SPTJ, SPMTH, STS, dan PTK dengan data riil
        Sp2b::create([
            'penganggaran_id' => $this->pengReguler->id,
            'nomor_sp2b' => 'SP2B/001/2026',
            'tanggal_sp2b' => '2026-06-30',
            'jenis_periode' => 'tahap',
            'tahap' => 1,
            'saldo_awal' => 0,
            'pendapatan' => 25000000,
            'belanja' => 20000000,
            'belanja_pegawai' => 5000000,
            'belanja_barang_jasa' => 12000000,
            'belanja_modal' => 3000000,
            'belanja_modal_peralatan_mesin' => 3000000,
            'belanja_modal_aset_tetap_lainnya' => 0,
            'belanja_modal_tanah_bangunan' => 0,
            'saldo_akhir' => 5000000,
        ]);
        Sptj::create([
            'penganggaran_id' => $this->pengReguler->id,
            'nomor_sptj' => 'SPTJ/001/2026',
            'tanggal_sptj' => '2026-06-30',
            'tahap' => 1,
            'tahap_satu' => 25000000,
            'tahap_dua' => 0,
            'jenis_belanja_pegawai' => 5000000,
            'jenis_belanja_barang_jasa' => 12000000,
            'jenis_belanja_modal' => 3000000,
            'sisa_kas_tunai' => 0,
            'sisa_dana_di_bank' => 5000000,
        ]);
        Spmth::create([
            'penganggaran_id' => $this->pengReguler->id,
            'sekolah_id' => 1,
            'nomor_surat' => 'SPMTH/001/2026',
            'tanggal_spmth' => '2026-06-30',
            'tahap' => 1,
            'realisasi_lalu' => 0,
            'realisasi_ini' => 20000000,
            'sisa' => 5000000,
        ]);
        Sts::create([
            'penganggaran_id' => $this->pengReguler->id,
            'nomor_sts' => 'STS/001/2026',
            'jumlah_sts' => 500000,
            'jumlah_bayar' => 500000,
            'tanggal_bayar' => '2026-07-02',
            'is_bkp' => true,
        ]);
        RefPtk::create([
            'tahun' => 2026,
            'nama' => 'Guru Test Canvas',
            'nuptk' => '1234567890123456',
            'jenis_ptk_arkas' => RefPtk::JENIS_GURU,
            'pernah_sertifikasi' => true,
            'is_active' => true,
        ]);

        foreach (['laporan_sp2b', 'laporan_sptj', 'laporan_spmth', 'status_sts', 'ringkasan_ptk'] as $bk) {
            $this->actingAs($this->bendahara)
                ->getJson(route('canvas.block', ['blockKey' => $bk, 'year' => 2026, 'variant' => 'reguler']))
                ->assertOk()
                ->assertJsonPath('empty', false);
        }
    }

    public function test_rka_bulanan_returns_official_hierarchy_and_handles_modes_and_empty_month(): void
    {
        // RKAS Awal bulan Januari: 2 program (03 & 07), total 600.000 + 1.500.000 = 2.100.000
        $jan = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_bulanan',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'awal',
                'bulan' => 'Januari',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.selected_month', 'Januari')
            ->assertJsonPath('data.penerimaan.kode', '4.3.1.01.')
            ->assertJsonPath('data.rkas_source_used', 'awal')
            ->assertJsonPath('data.month_total', 2100000);

        $this->assertCount(2, $jan->json('data.programs'));
        $this->assertCount(12, $jan->json('data.months'));

        // Filter program_code=03: programs hanya 1, program_options tetap 2
        $janProg03 = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_bulanan',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'awal',
                'bulan' => 'Januari',
                'program_code' => '03',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.month_total', 600000);

        $this->assertCount(1, $janProg03->json('data.programs'));
        $this->assertCount(2, $janProg03->json('data.program_options'));

        // Bulan Agustus kosong di fixture, tetapi tahun memiliki data -> tetap empty: false agar toolbar pemilih bulan tampil
        $aug = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_bulanan',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'awal',
                'bulan' => 'Agustus',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.selected_month', 'Agustus')
            ->assertJsonPath('data.month_total', 0);

        $this->assertSame([], $aug->json('data.programs'));
        $this->assertCount(12, $aug->json('data.months'));

        // RKAS Perubahan bulan Juli: hanya Laptop Operasional (10.000.000), tanpa item murni Januari
        $julPerubahan = $this->actingAs($this->bendahara)
            ->getJson(route('canvas.block', [
                'blockKey' => 'rka_bulanan',
                'year' => 2026,
                'variant' => 'reguler',
                'rkas_mode' => 'perubahan',
                'bulan' => 'Juli',
            ]))
            ->assertOk()
            ->assertJsonPath('empty', false)
            ->assertJsonPath('data.selected_month', 'Juli')
            ->assertJsonPath('data.rkas_source_used', 'perubahan')
            ->assertJsonPath('data.month_total', 10000000);

        $this->assertSame(
            'Laptop Operasional',
            $julPerubahan->json('data.programs.0.sub_programs.0.uraian_programs.0.items.0.uraian'),
        );
    }
}
