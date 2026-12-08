<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\BosdaPenganggaran;
use App\Models\BukuKasUmum;
use App\Models\KinerjaPenganggaran;
use App\Models\KodeKegiatan;
use App\Models\KwitansiPerjis;
use App\Models\PenerimaanDana;
use App\Models\Penganggaran;
use App\Models\RekeningBelanja;
use App\Models\Role;
use App\Models\SekolahProfile;
use App\Models\Sppd;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SppdPerjisCrudAndCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected User $bendahara;

    protected User $kepsek;

    protected SekolahProfile $sekolah;

    protected Penganggaran $penganggaran;

    protected KinerjaPenganggaran $kinerjaPenganggaran;

    protected BosdaPenganggaran $bosdaPenganggaran;

    protected BukuKasUmum $bku;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bendahara = User::factory()->create([
            'username' => 'bendahara_sppd',
            'role' => 'bendahara',
        ]);

        $this->kepsek = User::factory()->create([
            'username' => 'kepsek_sppd',
            'role' => 'kepala_sekolah',
        ]);

        $this->sekolah = SekolahProfile::create([
            'nama_sekolah' => 'SMP Ibnu Hajar Comprehensive',
            'npsn' => config('app.npsn_code') ?: '20254321',
            'status_sekolah' => 'Swasta',
            'jenjang_sekolah' => 'SMP',
            'kelurahan_desa' => 'Sepinggan',
            'kecamatan' => 'Balikpapan Selatan',
            'kabupaten_kota' => 'Kota Balikpapan',
            'provinsi' => 'Kalimantan Timur',
            'alamat' => 'Jl. Pendidikan No. 1',
            'kop_border' => 'double',
        ]);

        $this->penganggaran = Penganggaran::create([
            'pagu_anggaran' => 250000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Figa Galu M',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'H. Agus Salim',
            'nip_kepala_sekolah' => '197001011995011001',
            'nip_bendahara' => '198501012010012002',
            'tanggal_sk_kepala_sekolah' => '2026-01-05',
            'tanggal_sk_bendahara' => '2026-01-05',
            'sekolah_id' => $this->sekolah->id,
        ]);

        $this->kinerjaPenganggaran = KinerjaPenganggaran::create([
            'pagu_anggaran' => 45000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Figa Galu M',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'H. Agus Salim',
            'nip_kepala_sekolah' => '197001011995011001',
            'nip_bendahara' => '198501012010012002',
            'tanggal_sk_kepala_sekolah' => '2026-01-05',
            'tanggal_sk_bendahara' => '2026-01-05',
            'sekolah_id' => $this->sekolah->id,
        ]);

        $this->bosdaPenganggaran = BosdaPenganggaran::create([
            'pagu_anggaran' => 90000000,
            'tahun_anggaran' => 2026,
            'kepala_sekolah' => 'Rizky Adhitya Akbar, S.E',
            'sk_kepala_sekolah' => 'SK-KS-01/2026',
            'bendahara' => 'Figa Galu M',
            'sk_bendahara' => 'SK-BD-01/2026',
            'komite' => 'H. Agus Salim',
            'nip_kepala_sekolah' => '197001011995011001',
            'nip_bendahara' => '198501012010012002',
            'tanggal_sk_kepala_sekolah' => '2026-01-05',
            'tanggal_sk_bendahara' => '2026-01-05',
            'sekolah_id' => $this->sekolah->id,
        ]);

        $kode = KodeKegiatan::create([
            'kode' => '1.01.02.2.02.0042',
            'program' => 'Pengelolaan Pendidikan',
            'sub_program' => 'Uji Petik',
            'uraian' => 'Perjalanan Dinas Uji Petik',
            'tahun' => 2026,
        ]);

        $rekening = RekeningBelanja::create([
            'kode_rekening' => '5.1.05.05.01.0001',
            'rincian_objek' => 'Belanja Perjalanan Dinas Biasa',
            'kategori' => 'Belanja Barang dan Jasa',
            'tahun' => 2026,
        ]);

        $penerimaan = PenerimaanDana::create([
            'penganggaran_id' => $this->penganggaran->id,
            'sumber_dana' => 'Bosp Reguler Tahap 1',
            'tanggal_terima' => '2026-01-20',
            'jumlah_dana' => 125000000,
        ]);

        $this->bku = BukuKasUmum::create([
            'penganggaran_id' => $this->penganggaran->id,
            'penerimaan_dana_id' => $penerimaan->id,
            'kode_kegiatan_id' => $kode->id,
            'rekening_belanja_id' => $rekening->id,
            'id_transaksi' => 'BKU-014',
            'tanggal_transaksi' => '2026-08-04',
            'jenis_transaksi' => 'tunai',
            'uraian' => 'Belanja Perjalanan Dinas ke Batam',
            'uraian_opsional' => 'Perjalanan Dinas Uji Petik Batam',
            'total_transaksi_kotor' => 7800000,
        ]);
    }

    public function test_bendahara_can_access_all_five_variant_pages_and_crud_sppd_with_variant_isolation(): void
    {
        $this->actingAs($this->bendahara);

        foreach (['reguler', 'kinerja', 'silpa', 'kinerja-silpa', 'bosda'] as $prefix) {
            $routeName = $prefix === 'reguler' ? 'sppd-perjis.index' : "{$prefix}-sppd-perjis.index";
            $this->get(route($routeName))->assertOk();
        }

        // Create SPPD di Reguler (tanpa BKU)
        $resReg = $this->postJson(route('sppd.store'), [
            'tahun_anggaran' => 2026,
            'nomor_sppd' => '800.1.11.1/749/Disdikbud',
            'ppk_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_jabatan' => 'Kepala SMP Ibnu Hajar Comprehensive',
            'tingkat_biaya' => 'B',
            'maksud_perjalanan' => 'Mengikuti Uji Petik',
            'alat_angkutan' => 'Angkutan Udara',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'SMP Negeri 3 Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'pengikut' => [
                ['nama' => 'Figa Galu M', 'tanggal_lahir' => '10-05-1992', 'keterangan' => 'Bendahara'],
            ],
        ]);
        $resReg->assertOk()->assertJsonPath('success', true);
        $regSppdId = $resReg->json('data.id');

        $this->assertDatabaseHas('sppds', [
            'id' => $regSppdId,
            'variant' => 'reguler',
            'lama_perjalanan' => 4,
        ]);

        // Create SPPD di BOSDA
        $resBosda = $this->postJson(route('bosda-sppd.store'), [
            'tahun_anggaran' => 2026,
            'nomor_sppd' => '800/BOSDA/01',
            'ppk_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_nama' => 'Peserta BOSDA',
            'maksud_perjalanan' => 'Rapat Daerah',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'Samarinda',
            'tanggal_berangkat' => '2026-05-10',
            'tanggal_kembali' => '2026-05-11',
        ]);
        $resBosda->assertOk();
        $bosdaSppdId = $resBosda->json('data.id');

        // Isolasi varian pada search & relasi silang
        $this->getJson(route('api.sppd.search'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nomor_sppd', '800.1.11.1/749/Disdikbud');

        $this->getJson(route('bosda-api.sppd.search'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nomor_sppd', '800/BOSDA/01');

        // SPPD milik BOSDA tidak boleh dihubungkan ke Kwitansi Perjis varian Reguler
        $this->postJson(route('kwitansi-perjis.store'), [
            'tahun_anggaran' => 2026,
            'sppd_id' => $bosdaSppdId,
            'nomor_rincian' => '800/BOSDA/01',
            'terima_dari' => 'Bendahara BOSP',
            'peserta_nama' => 'Peserta Silang',
            'tempat_tujuan' => 'Samarinda',
            'tanggal_berangkat' => '2026-05-10',
            'tanggal_kembali' => '2026-05-11',
            'rincian_biaya' => [
                ['kategori' => 'uang_harian', 'uraian' => 'Harian', 'qty' => 2, 'satuan' => 'hari', 'tarif' => 100000],
            ],
        ])->assertStatus(422);

        // Update & Delete SPPD Reguler
        $this->putJson(route('sppd.update', ['id' => $regSppdId]), [
            'tahun_anggaran' => 2026,
            'nomor_sppd' => '800.1.11.1/749/Disdikbud-REV',
            'ppk_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_nama' => 'Rizky Adhitya Akbar, S.E',
            'maksud_perjalanan' => 'Mengikuti Uji Petik Revisi',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-24',
        ])->assertOk();

        $this->assertDatabaseHas('sppds', [
            'id' => $regSppdId,
            'nomor_sppd' => '800.1.11.1/749/Disdikbud-REV',
            'lama_perjalanan' => 5,
        ]);

        $this->deleteJson(route('sppd.destroy', ['id' => $regSppdId]))->assertOk();
        $this->assertDatabaseMissing('sppds', ['id' => $regSppdId]);
    }

    public function test_perjis_calculator_recomputes_server_side_and_supports_one_sppd_to_many_perjis_with_bku_warning(): void
    {
        $this->actingAs($this->bendahara);

        $sppd = Sppd::create([
            'variant' => 'reguler',
            'tahun_anggaran' => 2026,
            'sekolah_id' => $this->sekolah->id,
            'penganggaran_id' => $this->penganggaran->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_sppd' => '800.1.11.1/749/Disdikbud',
            'ppk_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_nama' => 'Rizky Adhitya Akbar, S.E',
            'pegawai_jabatan' => 'Kepala SMP Ibnu Hajar Comprehensive',
            'tingkat_biaya' => 'B',
            'maksud_perjalanan' => 'Mengikuti Uji Petik',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'SMP Negeri 3 Batam dan SMP Daarut Tauhid Batam Kepulauan Riau',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'lama_perjalanan' => 4,
            'pengikut' => [
                ['nama' => 'Figa Galu M', 'tanggal_lahir' => '10-05-1992', 'keterangan' => 'Pendamping'],
            ],
        ]);

        // Kirim angka subtotal & jumlah_biaya palsu di payload — server wajib menghitung ulang persis 7.800.000
        $res1 = $this->postJson(route('kwitansi-perjis.store'), [
            'tahun_anggaran' => 2026,
            'sppd_id' => $sppd->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_rincian' => '800.1.11.1/749/Disdikbud',
            'kode_sub_kegiatan' => '1.01.02.2.02.0042',
            'kode_rekening' => '5.1.05.05.01.0001',
            'no_bukti' => 'BKU-014',
            'terima_dari' => 'Pengguna Anggaran Dinas Pendidikan dan Kebudayaan Kota Balikpapan.',
            'peserta_nama' => 'Rizky Adhitya Akbar, S.E',
            'peserta_jabatan' => 'Kepala SMP Ibnu Hajar Comprehensive',
            'tempat_tujuan' => 'SMP Negeri 3 Batam dan SMP Daarut Tauhid Batam Kepulauan Riau',
            'tujuan_singkat' => 'Batam',
            'maksud_perjalanan' => 'mengikuti Uji Petik',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'tingkat_perjalanan' => 'B',
            'tanggal_kwitansi' => '2026-08-04',
            'subtotal' => 999,
            'jumlah_biaya' => 111,
            'rincian_biaya' => [
                ['kategori' => 'uang_harian', 'uraian' => 'Non PNS', 'qty' => 4, 'satuan' => 'hari', 'tarif' => 240180],
                ['kategori' => 'transportasi', 'uraian' => 'Balikpapan (BPN) - Batam Hang Nadim (BTH)', 'qty' => 1, 'satuan' => 'kali', 'tarif' => 2019680],
                ['kategori' => 'transportasi', 'uraian' => 'Batam Hang Nadim (BTH) - Balikpapan (BPN)', 'qty' => 1, 'satuan' => 'kali', 'tarif' => 2569600],
                ['kategori' => 'penginapan', 'uraian' => 'Biaya Penginapan', 'qty' => 3, 'satuan' => 'malam', 'tarif' => 750000],
            ],
        ]);

        $res1->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.lama_dinas', 4)
            ->assertJsonPath('data.total_uang_harian', 960720)
            ->assertJsonPath('data.total_transportasi', 4589280)
            ->assertJsonPath('data.total_penginapan', 2250000)
            ->assertJsonPath('data.jumlah_biaya', 7800000)
            ->assertJsonPath('data.terbilang', 'Tujuh Juta Delapan Ratus Ribu Rupiah')
            ->assertJsonPath('bku_comparison.status', 'match');

        // Tambahkan Kwitansi Perjis ke-2 untuk pengikut pada SPPD & BKU yang sama -> trigger non-blocking warning 'over'
        $res2 = $this->postJson(route('kwitansi-perjis.store'), [
            'tahun_anggaran' => 2026,
            'sppd_id' => $sppd->id,
            'buku_kas_umum_id' => $this->bku->id,
            'nomor_rincian' => '800.1.11.1/749/Disdikbud',
            'terima_dari' => 'Pengguna Anggaran Dinas Pendidikan',
            'peserta_nama' => 'Figa Galu M',
            'tempat_tujuan' => 'Batam',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-23',
            'rincian_biaya' => [
                ['kategori' => 'uang_harian', 'uraian' => 'Non PNS', 'qty' => 4, 'satuan' => 'hari', 'tarif' => 200000],
            ],
        ]);

        $res2->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.jumlah_biaya', 800000)
            ->assertJsonPath('bku_comparison.status', 'over');

        $this->assertNotNull($res2->json('bku_comparison.warning'));
        $this->assertSame(2, KwitansiPerjis::query()->where('sppd_id', $sppd->id)->count());
    }

    public function test_rbac_kepala_sekolah_is_read_only_and_kwitansi_role_does_not_leak_into_kwitansi_perjis(): void
    {
        // 1. Kepala Sekolah: boleh GET, ditolak 403 saat mutasi
        $this->actingAs($this->kepsek);
        $this->get(route('sppd-perjis.index'))->assertOk();
        $this->getJson(route('api.sppd.search'))->assertOk();
        $this->getJson(route('api.kwitansi-perjis.search'))->assertOk();

        $this->postJson(route('sppd.store'), [
            'tahun_anggaran' => 2026,
            'nomor_sppd' => '01/SPPD',
            'ppk_nama' => 'Kepala',
            'pegawai_nama' => 'Guru',
            'maksud_perjalanan' => 'Dinas',
            'tempat_berangkat' => 'Balikpapan',
            'tempat_tujuan' => 'Jakarta',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-21',
        ])->assertForbidden();

        $this->postJson(route('kwitansi-perjis.store'), [
            'tahun_anggaran' => 2026,
            'nomor_rincian' => '01/SPPD',
            'terima_dari' => 'Bendahara',
            'peserta_nama' => 'Guru',
            'tempat_tujuan' => 'Jakarta',
            'tanggal_berangkat' => '2026-04-20',
            'tanggal_kembali' => '2026-04-21',
            'rincian_biaya' => [
                ['kategori' => 'uang_harian', 'uraian' => 'Harian', 'qty' => 2, 'satuan' => 'hari', 'tarif' => 150000],
            ],
        ])->assertForbidden();

        // 2. Role kustom yang memiliki akses 'kwitansi' write namun 'sppd_perjis' none
        // Wajib ditolak pada seluruh route kwitansi-perjis.* (membuktikan $prefixMap tidak tertukar ke 'kwitansi')
        Role::create([
            'slug' => 'staf_kwitansi_saja',
            'name' => 'Staf Kwitansi Saja',
            'description' => 'Hanya akses kwitansi biasa tanpa SPPD & Perjis',
            'is_system' => false,
            'permissions' => [
                'modules' => [
                    'dashboard' => PermissionCatalog::LEVEL_READ,
                    'kwitansi' => PermissionCatalog::LEVEL_WRITE,
                    'sppd_perjis' => PermissionCatalog::LEVEL_NONE,
                ],
                'abilities' => [],
            ],
        ]);

        $stafKwitansi = User::factory()->create(['role' => 'staf_kwitansi_saja']);
        $this->actingAs($stafKwitansi);

        $this->getJson(route('api.kwitansi.search'))->assertOk();
        $this->getJson(route('api.kwitansi-perjis.search'))->assertForbidden();
        $this->postJson(route('kwitansi-perjis.store'), [])->assertForbidden();
    }
}
